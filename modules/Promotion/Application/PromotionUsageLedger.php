<?php

declare(strict_types=1);

namespace Modules\Promotion\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Promotion\Contracts\Data\AppliedPromotion;
use Modules\Promotion\Contracts\Data\PromotionResult;
use Modules\Promotion\Contracts\PromotionUnavailable;

/**
 * Lượt dùng và ngân sách khuyến mãi theo đơn, ghi bằng UPDATE có điều kiện (docs/03-domains/promotion.md §5).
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
                ->where(fn (Builder $query) => $query->whereNull('usage_limit')->orWhereColumn('usage_count', '<', 'usage_limit'))
                ->where(fn (Builder $query) => $query->whereNull('budget_amount')->orWhereRaw('budget_used_amount + ? <= budget_amount', [$applied->total->amount]))
                ->update([
                    'usage_count' => DB::raw('usage_count + 1'),
                    'budget_used_amount' => DB::raw('budget_used_amount + '.(int) $applied->total->amount),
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

    /** Huỷ đơn: trả lượt và ngân sách. Gọi lại không trả thêm (lượt đã `reverted`). */
    public function revert(int $orderId): void
    {
        DB::transaction(function () use ($orderId): void {
            $usages = DB::table('promotion_usages')->where('order_id', $orderId)->where('status', 'applied')->lockForUpdate()->get();
            foreach ($usages as $usage) {
                DB::table('promotion_usages')->where('id', $usage->id)->update(['status' => 'reverted', 'updated_at' => now()]);
                DB::table('promotions')->where('id', $usage->promotion_id)->update([
                    'usage_count' => DB::raw('CASE WHEN usage_count > 0 THEN usage_count - 1 ELSE 0 END'),
                    'budget_used_amount' => DB::raw('CASE WHEN budget_used_amount > '.(int) $usage->discount_amount.' THEN budget_used_amount - '.(int) $usage->discount_amount.' ELSE 0 END'),
                    'updated_at' => now(),
                ]);
                if ($usage->voucher_id !== null) {
                    DB::table('vouchers')->where('id', $usage->voucher_id)->where('used_count', '>', 0)->decrement('used_count');
                }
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
        $usages = DB::table('promotion_usages')->where('order_id', $orderId)->where('status', 'applied')->whereIn('promotion_id', array_keys($currentDiscounts))->lockForUpdate()->get();
        foreach ($usages as $usage) {
            $released = (int) $usage->discount_amount - max(0, (int) $currentDiscounts[$usage->promotion_id]);
            if ($released <= 0) {
                continue;
            }
            DB::table('promotion_usages')->where('id', $usage->id)->update(['discount_amount' => (int) $usage->discount_amount - $released, 'updated_at' => now()]);
            DB::table('promotions')->where('id', $usage->promotion_id)->update([
                'budget_used_amount' => DB::raw('CASE WHEN budget_used_amount > '.$released.' THEN budget_used_amount - '.$released.' ELSE 0 END'),
                'updated_at' => now(),
            ]);
        }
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
