<?php

declare(strict_types=1);

namespace Modules\Promotion\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Promotion\Contracts\Data\AppliedPromotion;
use Modules\Promotion\Contracts\Data\PromotionResult;
use Modules\Promotion\Contracts\PromotionUnavailable;
use Modules\Shared\Support\StoreCurrency;

/**
 * Lượt dùng và ngân sách khuyến mãi theo đơn, ghi bằng UPDATE có điều kiện (docs/03-domains/promotion.md §5). Ngân sách chỉ
 * tính đơn cùng tiền tệ với khuyến mãi (không ghi tiền tệ = tiền tệ cửa hàng); lượt dùng tính mọi đơn.
 */
final class PromotionUsageLedger
{
    /** Trong transaction đặt hàng: hết lượt hoặc ngân sách → PromotionUnavailable, đơn rollback. */
    public function record(int $orderId, ?int $customerId, string $currencyCode, PromotionResult $result): void
    {
        foreach ($result->applied as $applied) {
            if ($applied->voucherId !== null) {
                $updated = DB::table('vouchers')->where('id', $applied->voucherId)
                    ->where(fn (Builder $query) => $query->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'))
                    ->increment('used_count');
                if ($updated === 0) {
                    throw PromotionUnavailable::voucherExhausted((string) $applied->voucherCode);
                }
            }

            $updated = DB::table('promotions')->where('id', $applied->promotionId)
                // Admin vừa đổi khuyến mãi sang tiền tệ khác sau khi báo giá.
                ->where(fn (Builder $query) => $query->whereNull('currency_code')->orWhere('currency_code', $currencyCode))
                ->where(fn (Builder $query) => $query->whereNull('usage_limit')->orWhereColumn('usage_count', '<', 'usage_limit'))
                ->where(fn (Builder $query) => $query->whereNull('budget_amount')->orWhereRaw('budget_used_amount + ? <= budget_amount', [$applied->total->amount]))
                ->update([
                    'usage_count' => DB::raw('usage_count + 1'),
                    'budget_used_amount' => DB::raw($this->budgetExpression('budget_used_amount + '.(int) $applied->total->amount, $currencyCode)),
                    'updated_at' => now(),
                ]);
            if ($updated === 0) {
                throw PromotionUnavailable::limitReached($applied->name);
            }
            if ($customerId !== null) {
                $this->countCustomerUsage($applied, $customerId);
            }

            DB::table('promotion_usages')->insert([
                'promotion_id' => $applied->promotionId, 'voucher_id' => $applied->voucherId, 'order_id' => $orderId, 'customer_id' => $customerId,
                'discount_amount' => $applied->total->amount, 'currency_code' => $currencyCode, 'status' => 'applied', 'created_at' => now(), 'updated_at' => now(),
                'recheck_config' => $applied->recheckConfig === null ? null : json_encode($applied->recheckConfig, JSON_THROW_ON_ERROR),
            ]);
        }
    }

    /** Gộp hồ sơ khách (L75): voucher riêng và lượt đã dùng chuyển sang hồ sơ được giữ. */
    public function mergeCustomer(int $sourceId, int $targetId): void
    {
        DB::transaction(function () use ($sourceId, $targetId): void {
            DB::table('vouchers')->where('customer_id', $sourceId)->update(['customer_id' => $targetId]);

            $now = now();
            $rows = DB::table('promotion_customer_usages')->where('customer_id', $sourceId)->get();
            foreach ($rows as $row) {
                DB::table('promotion_customer_usages')->insertOrIgnore([
                    'promotion_id' => $row->promotion_id,
                    'customer_id' => $targetId,
                    'used_count' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('promotion_customer_usages')
                    ->where('promotion_id', $row->promotion_id)
                    ->where('customer_id', $targetId)
                    ->increment('used_count', (int) $row->used_count, ['updated_at' => $now]);
            }
            DB::table('promotion_customer_usages')->where('customer_id', $sourceId)->delete();

            DB::table('promotion_usages')->where('customer_id', $sourceId)->update(['customer_id' => $targetId]);
        });
    }

    /** Huỷ đơn: trả lượt và ngân sách. Gọi lại không trả thêm (lượt đã `reverted`). */
    public function revert(int $orderId): void
    {
        DB::transaction(function () use ($orderId): void {
            $usages = DB::table('promotion_usages')->where('order_id', $orderId)->where('status', 'applied')->orderBy('id')->lockForUpdate()->get();
            foreach ($usages as $usage) {
                DB::table('promotion_usages')->where('id', $usage->id)->update(['status' => 'reverted', 'updated_at' => now()]);
                // Mã trước, khuyến mãi sau — cùng thứ tự với record(): huỷ đơn cùng lúc khách khác đặt bằng mã đó không deadlock.
                if ($usage->voucher_id !== null) {
                    DB::table('vouchers')->where('id', $usage->voucher_id)->where('used_count', '>', 0)->decrement('used_count');
                }
                DB::table('promotions')->where('id', $usage->promotion_id)->update([
                    'usage_count' => DB::raw('CASE WHEN usage_count > 0 THEN usage_count - 1 ELSE 0 END'),
                    'budget_used_amount' => DB::raw($this->budgetExpression($this->released((int) $usage->discount_amount), $usage->currency_code)),
                    'updated_at' => now(),
                ]);
                if ($usage->customer_id !== null) {
                    DB::table('promotion_customer_usages')->where('promotion_id', $usage->promotion_id)->where('customer_id', $usage->customer_id)
                        ->where('used_count', '>', 0)->decrement('used_count', 1, ['updated_at' => now()]);
                }
            }
        });
    }

    /**
     * Huỷ một phần: đưa số giảm đã ghi và ngân sách về phần còn lại trên đơn.
     *
     * @param  array<int, int>  $currentDiscounts  promotion id => giảm giá còn lại
     */
    public function adjust(int $orderId, array $currentDiscounts): void
    {
        $usages = DB::table('promotion_usages')->where('order_id', $orderId)->where('status', 'applied')->whereIn('promotion_id', array_keys($currentDiscounts))->orderBy('id')->lockForUpdate()->get();
        foreach ($usages as $usage) {
            $released = (int) $usage->discount_amount - max(0, (int) $currentDiscounts[$usage->promotion_id]);
            if ($released <= 0) {
                continue;
            }
            DB::table('promotion_usages')->where('id', $usage->id)->update(['discount_amount' => (int) $usage->discount_amount - $released, 'updated_at' => now()]);
            DB::table('promotions')->where('id', $usage->promotion_id)->update([
                'budget_used_amount' => DB::raw($this->budgetExpression($this->released($released), $usage->currency_code)),
                'updated_at' => now(),
            ]);
        }
    }

    /** Khuyến mãi vừa đổi tiền tệ: ngân sách đã dùng tính lại từ các đơn bằng tiền tệ mới. */
    public function recountBudget(int $promotionId): void
    {
        $currency = DB::table('promotions')->where('id', $promotionId)->value('currency_code') ?? StoreCurrency::code();
        DB::table('promotions')->where('id', $promotionId)->update([
            'budget_used_amount' => (int) DB::table('promotion_usages')->where('promotion_id', $promotionId)
                ->where('status', 'applied')->where('currency_code', $currency)->sum('discount_amount'),
        ]);
    }

    /** Giá trị mới của ngân sách đã dùng, giữ nguyên khi đơn khác tiền tệ với khuyến mãi. */
    private function budgetExpression(string $value, string $currencyCode): string
    {
        $quote = fn (string $code): string => DB::connection()->getPdo()->quote($code);

        return "CASE WHEN COALESCE(currency_code, {$quote(StoreCurrency::code())}) = {$quote($currencyCode)} THEN {$value} ELSE budget_used_amount END";
    }

    private function released(int $amount): string
    {
        return "(CASE WHEN budget_used_amount > {$amount} THEN budget_used_amount - {$amount} ELSE 0 END)";
    }

    /**
     * Đếm lượt của khách bằng UPDATE có điều kiện (trong transaction đặt hàng); hết lượt → PromotionUnavailable.
     * Đếm cả khuyến mãi không giới hạn mỗi khách, để đặt giới hạn về sau vẫn tính đúng lượt đã dùng.
     */
    private function countCustomerUsage(AppliedPromotion $applied, int $customerId): void
    {
        $limit = DB::table('promotions')->where('id', $applied->promotionId)->value('usage_limit_per_customer');
        DB::table('promotion_customer_usages')->insertOrIgnore([
            'promotion_id' => $applied->promotionId, 'customer_id' => $customerId, 'used_count' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $updated = DB::table('promotion_customer_usages')->where('promotion_id', $applied->promotionId)->where('customer_id', $customerId)
            ->when($limit !== null, fn (Builder $query) => $query->where('used_count', '<', (int) $limit))
            ->increment('used_count', 1, ['updated_at' => now()]);
        if ($updated === 0) {
            throw PromotionUnavailable::customerLimitReached($applied->name);
        }
    }
}
