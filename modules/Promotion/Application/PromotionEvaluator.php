<?php

declare(strict_types=1);

namespace Modules\Promotion\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Promotion\Contracts\CartContentRule;
use Modules\Promotion\Contracts\ContextualPromotionAction;
use Modules\Promotion\Contracts\Data\AppliedPromotion;
use Modules\Promotion\Contracts\Data\Eligibility;
use Modules\Promotion\Contracts\Data\Ineligibility;
use Modules\Promotion\Contracts\Data\PromotionContext;
use Modules\Promotion\Contracts\Data\PromotionHint;
use Modules\Promotion\Contracts\Data\PromotionLine;
use Modules\Promotion\Contracts\Data\PromotionResult;
use Modules\Promotion\Contracts\Data\VoucherRejection;
use Modules\Promotion\Contracts\ExplainsIneligibility;
use Modules\Promotion\Contracts\OrderPromotionAction;
use Modules\Promotion\Contracts\PromotionAction;
use Modules\Promotion\Contracts\PromotionEngine;
use Modules\Promotion\Contracts\PromotionUnavailable;
use Modules\Promotion\Contracts\ShippingPromotionAction;
use Modules\Promotion\Domain\DiscountMath;
use Modules\Promotion\Domain\Stacking;
use Modules\Promotion\Persistence\Models\Promotion;
use Modules\Promotion\Persistence\Models\PromotionRuleRecord;
use Modules\Promotion\Persistence\Models\Voucher;
use Modules\Shared\Context\ReadOnlyRequest;
use Modules\Shared\Domain\Money\Money;

/**
 * Flow: docs/03-domains/promotion.md §4. Đánh giá chỉ đọc; ghi nhận dùng UPDATE có điều kiện (§5).
 *
 * @phpstan-import-type RecheckConfig from AppliedPromotion
 */
final class PromotionEvaluator implements PromotionEngine
{
    /** Trần 100% giá dòng — không giới hạn ngoài tổng không âm (mặc định trung lập của Core, ADR-029). */
    public const int NO_CAP_BP = 10_000;

    /** Khoá nhớ trong `ReadOnlyRequest`. */
    private const string MEMO = 'promotion:';

    public function __construct(
        private readonly PromotionRegistry $registry,
        private readonly int $maxDiscountBasisPoints,
        private readonly ReadOnlyRequest $readOnly,
    ) {}

    public function evaluate(PromotionContext $context): PromotionResult
    {
        // Không có filter trên kết quả: khuyến mãi mở rộng qua PromotionRule/PromotionAction (gồm ContextualPromotionAction)
        // để mức giảm luôn đi qua trần giá sàn và ngân sách của Core.
        return $this->evaluateRules($context);
    }

    private function evaluateRules(PromotionContext $context): PromotionResult
    {
        $merchandise = $context->merchandisePromotions;
        $shipping = $context->shipping;
        $actions = $this->registry->actions();
        if ($shipping !== null && ! array_any($actions, fn (PromotionAction $action): bool => $action instanceof ShippingPromotionAction)) {
            return $merchandise ?? new PromotionResult([], []);
        }

        if ($context->lines === []) {
            return new PromotionResult([], array_map(fn (string $code) => new VoucherRejection($code, 'not_applicable'), $context->voucherCodes));
        }

        $usageCustomerId = $context->customerId ?? ($context->attributes['promotion_usage_customer_id'] ?? null);
        $customerUsed = $this->customerUsage(is_int($usageCustomerId) ? $usageCustomerId : null);
        [$voucherByPromotion, $rejected] = $this->vouchers($context, $customerUsed);

        /** @var Collection<int, Promotion> $candidates */
        $candidates = $this->activePromotions(array_keys($voucherByPromotion))
            ->filter(fn (Promotion $promotion): bool => $promotion->isRunningAt($context->now) && ! $this->exhausted($promotion)
                && ! $this->customerExhausted($promotion, $customerUsed));

        [$subtotals, $references, $discounted] = $this->lineAmounts($context);

        // Khuyến mãi tiền hàng đã chốt ở bước trước giữ nguyên. "Không dùng chung" chỉ chặn trong cùng loại (0.5.194): ưu đãi
        // tiền hàng độc quyền không chặn ưu đãi phí giao và ngược lại — `$appliedHere` là phần áp trong bước này.
        $applied = $merchandise->applied ?? [];
        $appliedHere = 0;

        $shippingRemaining = $shipping?->fee;
        /** @var array<int, array{type: string, config: array<string, mixed>, candidates: Eligibility, context?: PromotionContext}> $failures */
        $failures = [];
        /** @var list<array{promotion_id: int, name: string, reason: string, requested_amount: int}> $skipped */
        $skipped = [];
        /** @var array<int, Promotion> $blocked khuyến mãi bị chặn vì không dùng chung được với khuyến mãi đã áp */
        $blocked = [];
        $stopped = false;
        foreach ($candidates as $promotion) {
            $action = $actions[$promotion->action_type] ?? null;
            if ($action === null || ($action instanceof ShippingPromotionAction) !== ($shipping !== null)) {
                continue;
            }
            if ($stopped || ($promotion->stacking === Stacking::Exclusive && $appliedHere > 0)) {
                $blocked[$promotion->id] = $promotion;

                continue;
            }

            $config = $this->configuration($promotion);
            $failure = null;
            $eligibility = $this->eligibility($promotion->id, $config['rules'], $this->withPrior($context, $discounted), failure: $failure);
            if ($failure !== null) {
                $failures[$promotion->id] = $failure;
            }
            if ($eligibility === null || $eligibility->isEmpty()) {
                continue;
            }

            $shippingDiscount = null;
            $lineDiscounts = [];
            $proposedTotal = 0;
            $proposedLines = [];
            if ($action instanceof ShippingPromotionAction && $shippingRemaining !== null) {
                $proposal = $action->applyToShipping($context, $shippingRemaining, $config['action_config']);
                $shippingDiscount = $proposal->currency->equals($shippingRemaining->currency)
                    ? Money::of(max(0, min($proposal->amount, $shippingRemaining->amount)), $context->currencyCode)
                    : Money::zero($context->currencyCode);
            } else {
                $lineDiscounts = $this->lineDiscounts($action, $eligibility, $context, $config['action_config'], $subtotals, $references, $discounted, $proposedTotal, $proposedLines);
            }
            $total = $shippingDiscount ?? Money::of(array_sum(array_map(fn (Money $money): int => $money->amount, $lineDiscounts)), $context->currencyCode);

            $overBudget = $promotion->budget_amount !== null && $promotion->budget_used_amount + $total->amount > $promotion->budget_amount;
            if ($total->isZero() || $overBudget) {
                // Decision trace (0.5.199): khuyến mãi tự động đủ điều kiện mà không áp thì ghi lý do (mã → rejectedVouchers).
                $skipReason = match (true) {
                    isset($voucherByPromotion[$promotion->id]) => null,
                    $overBudget && $total->isPositive() => PromotionResult::SKIPPED_BUDGET_EXHAUSTED,
                    $shippingDiscount === null && $proposedTotal > 0 => PromotionResult::SKIPPED_DISCOUNT_CAP,
                    default => null,
                };
                if ($skipReason !== null) {
                    $skipped[] = ['promotion_id' => $promotion->id, 'name' => $promotion->name, 'reason' => $skipReason, 'requested_amount' => max($proposedTotal, $total->amount)];
                }

                continue;
            }

            foreach ($lineDiscounts as $key => $discount) {
                $discounted[$key] = $discounted[$key]->add($discount);
            }
            if ($shippingDiscount !== null) {
                $shippingRemaining = $shippingRemaining->subtract($shippingDiscount);
            }

            $voucher = $voucherByPromotion[$promotion->id] ?? null;
            $applied[] = new AppliedPromotion(
                $promotion->id, $voucher?->id, $voucher?->code, $promotion->name, $lineDiscounts, $total,
                $action instanceof ContextualPromotionAction || $action instanceof OrderPromotionAction ? $config : null,
                $shippingDiscount,
                $shippingDiscount === null && $proposedTotal > $total->amount ? Money::of($proposedTotal, $context->currencyCode) : null,
                requestedLineDiscounts: $shippingDiscount === null && $proposedTotal > $total->amount ? $proposedLines : [],
            );
            $appliedHere++;

            if ($promotion->stacking === Stacking::Exclusive) {
                $stopped = true;
            }
        }

        // Mã "không dùng chung" khách nhập bị chặn bởi khuyến mãi đã áp: giảm nhiều hơn tổng đang áp thì thay thế (có lợi
        // cho khách, 0.5.191). Chỉ ở bước tiền hàng — bước phí giao không thay được ưu đãi tiền hàng đã chốt.
        if ($shipping === null) {
            $best = $this->bestExclusiveVoucher($blocked, $voucherByPromotion, $actions, $context, $subtotals, $references, $applied, $failures);
            if ($best !== null) {
                foreach ($applied as $displaced) {
                    $blocked[$displaced->promotionId] = $candidates->firstWhere('id', $displaced->promotionId);
                }
                unset($blocked[$best->promotionId]);
                $applied = [$best->withDisplaced(array_map(
                    fn (AppliedPromotion $displaced): array => ['promotion_id' => $displaced->promotionId, 'name' => $displaced->name, 'amount' => $displaced->total->amount],
                    $applied,
                ))];
            }
        }

        $appliedVoucherIds = array_filter(array_map(fn (AppliedPromotion $promotion): ?int => $promotion->voucherId, $applied));
        foreach ($voucherByPromotion as $voucher) {
            if (! in_array($voucher->id, $appliedVoucherIds, true)) {
                $failure = $failures[$voucher->promotion_id] ?? null;
                $action = $actions[$voucher->promotion->action_type ?? ''] ?? null;
                if ($context->deferShippingVouchers && $action instanceof ShippingPromotionAction && $failure === null) {
                    continue;
                }

                if (isset($blocked[$voucher->promotion_id]) && $failure === null) {
                    $rejected[] = new VoucherRejection($voucher->code, 'not_combinable');

                    continue;
                }
                $explained = $failure === null ? null : $this->explain($context, $failure);
                $rejected[] = new VoucherRejection($voucher->code, 'not_applicable', $explained?->message, $explained?->shortfall);
            }
        }

        if ($merchandise !== null) {
            $merchandiseRejections = array_column($merchandise->rejectedVouchers, null, 'code');
            $rejected = array_map(
                fn (VoucherRejection $rejection): VoucherRejection => $rejection->hint === null
                    ? ($merchandiseRejections[$rejection->code] ?? $rejection)
                    : $rejection,
                $rejected,
            );
        }

        return new PromotionResult($applied, $rejected, [...($merchandise->hints ?? []), ...$this->hints($candidates, $failures, $applied, $context, $shipping !== null)],
            [...($merchandise->skipped ?? []), ...$skipped]);
    }

    public function recordUsage(int $orderId, ?int $customerId, string $currencyCode, PromotionResult $result): void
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

    public function revertUsage(int $orderId): void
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

    public function recheck(PromotionContext $context, array $promotionIds, ?int $orderId = null): array
    {
        $configs = $orderId === null ? [] : DB::table('promotion_usages')->where('order_id', $orderId)
            ->whereIn('promotion_id', $promotionIds)->whereNotNull('recheck_config')->pluck('recheck_config', 'promotion_id')
            ->map(fn (string $config): array => json_decode($config, true, flags: JSON_THROW_ON_ERROR))->all();
        $missing = array_diff($promotionIds, array_keys($configs));
        if ($missing !== []) {
            foreach (Promotion::query()->with('rules')->whereKey($missing)->get() as $promotion) {
                $configs[$promotion->id] = $this->configuration($promotion);
            }
        }
        [$subtotals, $references, $discounted] = $this->lineAmounts($context);

        $result = [];
        foreach ($promotionIds as $promotionId) {
            $config = $configs[$promotionId] ?? null;
            $action = $config === null ? null : $this->registry->action($config['action_type']);
            $eligibility = $config === null ? null : $this->eligibility($promotionId, $config['rules'], $this->withPrior($context, $discounted), cartContentOnly: true);
            if ($config === null || $action === null || $action instanceof ShippingPromotionAction || $eligibility === null) {
                continue; // không kiểm tra lại được → nơi gọi giữ nguyên
            }
            if ($eligibility->isEmpty() || $context->lines === []) {
                $result[$promotionId] = [];

                continue;
            }

            $lineDiscounts = $this->lineDiscounts($action, $eligibility, $context, $config['action_config'], $subtotals, $references, $discounted);
            foreach ($lineDiscounts as $key => $discount) {
                $discounted[$key] = $discounted[$key]->add($discount);
            }
            $result[$promotionId] = $lineDiscounts;
        }

        return $result;
    }

    public function adjustUsage(int $orderId, array $currentDiscounts): void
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
     * @param  array<int, int>  $customerUsed
     * @return array{0: array<int, Voucher>, 1: list<VoucherRejection>}
     */
    private function vouchers(PromotionContext $context, array $customerUsed): array
    {
        $codes = array_values(array_unique(array_filter(array_map(Voucher::normalize(...), $context->voucherCodes))));
        if ($codes === []) {
            return [[], []];
        }

        // Ví mã ở trang giỏ tính thử từng mã: trong request chỉ đọc, tra voucher của cả danh sách sắp tính thử một lần (§6b L93).
        $lookahead = $this->readOnly->active() ? array_filter(array_map(Voucher::normalize(...), array_filter((array) ($context->attributes[PromotionContext::VOUCHER_LOOKAHEAD] ?? []), 'is_string'))) : [];
        $found = $this->readOnly->rememberMany(self::MEMO.'voucher:', array_values(array_unique([...$codes, ...$lookahead])),
            fn (array $missing): array => Voucher::query()->with('promotion')->whereIn('code', $missing)->get()->keyBy('code')->all());
        $vouchers = collect(array_filter(array_intersect_key($found, array_flip($codes))));
        $actions = $this->registry->actions();
        $byPromotion = [];
        $rejected = [];
        /** @var array<string, true> $types loại mã đã giữ chỗ — mỗi đơn tối đa một mã mỗi loại (0.5.194) */
        $types = [];

        foreach ($codes as $code) {
            $voucher = $vouchers->get($code);
            $promotion = $voucher?->promotion;

            $reason = match (true) {
                $voucher === null, $promotion === null => 'not_found',
                $voucher->status !== 'active', ! $promotion->isRunningAt($context->now) => 'not_active',
                $voucher->expires_at !== null && $voucher->expires_at->getTimestamp() <= $context->now => 'expired',
                $voucher->customer_id !== null && $voucher->customer_id !== $context->customerId => 'not_owner',
                ($voucher->usage_limit !== null && $voucher->used_count >= $voucher->usage_limit) || $this->exhausted($promotion) => 'exhausted',
                $this->customerExhausted($promotion, $customerUsed) => 'customer_limit',
                isset($byPromotion[$promotion->id]) => 'not_applicable', // một voucher cho mỗi khuyến mãi
                isset($types[self::voucherType($actions[$promotion->action_type] ?? null)]) => VoucherRejection::DUPLICATE_TYPE,
                default => null,
            };

            if ($reason === null) {
                $byPromotion[$promotion->id] = $voucher;
                $types[self::voucherType($actions[$promotion->action_type] ?? null)] = true;
            } else {
                $rejected[] = new VoucherRejection($code, $reason);
            }
        }

        return [$byPromotion, $rejected];
    }

    /**
     * Loại mã theo action của khuyến mãi (0.5.194): giảm phí giao hoặc giảm tiền hàng (mọi action còn lại, kể cả chưa đăng ký).
     */
    private static function voucherType(?PromotionAction $action): string
    {
        return $action instanceof ShippingPromotionAction ? VoucherRejection::TYPE_SHIPPING : VoucherRejection::TYPE_PRODUCT;
    }

    private function exhausted(Promotion $promotion): bool
    {
        return ($promotion->usage_limit !== null && $promotion->usage_count >= $promotion->usage_limit)
            || ($promotion->budget_amount !== null && $promotion->budget_used_amount >= $promotion->budget_amount);
    }

    /**
     * Lượt khách đã dùng theo khuyến mãi (đơn chưa huỷ). Khách chưa xác định (vãng lai ở giỏ) → rỗng: lượt mỗi khách được
     * chặn lúc đặt đơn, khi Checkout đã giải khách theo SĐT.
     *
     * @return array<int, int> promotion id => lượt
     */
    private function customerUsage(?int $customerId): array
    {
        return $customerId === null ? [] : $this->readOnly->remember(self::MEMO.'usage:'.$customerId, fn (): array => DB::table('promotion_customer_usages')->where('customer_id', $customerId)->where('used_count', '>', 0)
            ->pluck('used_count', 'promotion_id')->map(fn (mixed $count): int => (int) $count)->all());
    }

    /**
     * Khuyến mãi đang bật không cần mã, cùng khuyến mãi của voucher hợp lệ — ưu tiên cao trước. Trong request chỉ đọc (trang
     * giỏ tính tổng cho tiền hàng, phí giao và từng mã của ví) nạp mọi khuyến mãi đang bật một lần rồi lọc (§6b L93).
     *
     * @param  list<int>  $voucherPromotionIds
     * @return Collection<int, Promotion>
     */
    private function activePromotions(array $voucherPromotionIds): Collection
    {
        if (! $this->readOnly->active()) {
            return Promotion::query()->with('rules')->where('status', 'active')
                ->where(fn (Builder $query) => $query->where('requires_voucher', false)->orWhereIn('id', $voucherPromotionIds))
                ->orderByDesc('priority')->orderBy('id')->get();
        }

        $withVoucher = array_fill_keys($voucherPromotionIds, true);

        return $this->readOnly->remember(self::MEMO.'active', fn (): Collection => Promotion::query()->with('rules')->where('status', 'active')
            ->orderByDesc('priority')->orderBy('id')->get())
            ->filter(fn (Promotion $promotion): bool => ! $promotion->requires_voucher || isset($withVoucher[$promotion->id]))->values();
    }

    /**
     * @param  array<int, int>  $customerUsed
     */
    private function customerExhausted(Promotion $promotion, array $customerUsed): bool
    {
        return $promotion->usage_limit_per_customer !== null
            && ($customerUsed[$promotion->id] ?? 0) >= $promotion->usage_limit_per_customer;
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

    /**
     * Khuyến mãi tự động (không cần mã) chưa áp vì rule giải thích được số tiền còn thiếu → gợi ý cho khách (0.5.193).
     *
     * @param  Collection<int, Promotion>  $candidates
     * @param  array<int, array{type: string, config: array<string, mixed>, candidates: Eligibility, context?: PromotionContext}>  $failures
     * @param  list<AppliedPromotion>  $applied
     * @return list<PromotionHint>
     */
    private function hints(Collection $candidates, array $failures, array $applied, PromotionContext $context, bool $shipping): array
    {
        $appliedIds = array_fill_keys(array_map(fn (AppliedPromotion $promotion): int => $promotion->promotionId, $applied), true);
        $hints = [];
        foreach ($failures as $promotionId => $failure) {
            $promotion = $candidates->firstWhere('id', $promotionId);
            if ($promotion === null || $promotion->requires_voucher || isset($appliedIds[$promotionId])) {
                continue;
            }
            $explained = $this->explain($context, $failure);
            if ($explained?->shortfall !== null && $explained->shortfall->isPositive()) {
                $hints[] = new PromotionHint($promotionId, $promotion->name, $shipping ? PromotionHint::TARGET_SHIPPING : PromotionHint::TARGET_MERCHANDISE, $explained->shortfall, $explained->message);
            }
        }

        return $hints;
    }

    /**
     * Ngữ cảnh cho rule của một khuyến mãi: phần đã giảm trước nó = giảm có sẵn trong ngữ cảnh (bước phí giao: giảm tiền hàng)
     * + giảm của các khuyến mãi đã áp trong lượt này (0.5.192).
     *
     * @param  array<int, Money>  $discounted
     */
    private function withPrior(PromotionContext $context, array $discounted): PromotionContext
    {
        $prior = [];
        foreach ($context->lines as $line) {
            $prior[$line->key] = $context->priorDiscount($line->key)->add($discounted[$line->key] ?? Money::zero($context->currencyCode));
        }

        return $context->withPriorDiscounts($prior);
    }

    /**
     * Mã "không dùng chung" (cần nhập mã) bị chặn, tính riêng một mình: mã giảm nhiều nhất và nhiều hơn tổng đang áp.
     *
     * @param  array<int, Promotion>  $blocked
     * @param  array<int, Voucher>  $voucherByPromotion
     * @param  array<string, PromotionAction>  $actions
     * @param  array<int, Money>  $subtotals
     * @param  array<int, Money>  $references
     * @param  list<AppliedPromotion>  $applied
     * @param  array<int, array{type: string, config: array<string, mixed>, candidates: Eligibility, context?: PromotionContext}>  $failures
     */
    private function bestExclusiveVoucher(array $blocked, array $voucherByPromotion, array $actions, PromotionContext $context, array $subtotals, array $references, array $applied, array &$failures): ?AppliedPromotion
    {
        $best = null;
        $toBeat = array_sum(array_map(fn (AppliedPromotion $promotion): int => $promotion->total->amount, $applied));
        $none = array_map(fn (Money $money): Money => Money::zero($context->currencyCode), $subtotals);
        foreach ($blocked as $promotion) {
            $voucher = $voucherByPromotion[$promotion->id] ?? null;
            $action = $actions[$promotion->action_type] ?? null;
            if ($voucher === null || $action === null || $promotion->stacking !== Stacking::Exclusive) {
                continue;
            }
            $config = $this->configuration($promotion);
            $failure = null;
            $eligibility = $this->eligibility($promotion->id, $config['rules'], $this->withPrior($context, $none), failure: $failure);
            if ($failure !== null) {
                $failures[$promotion->id] = $failure;
            }
            if ($eligibility === null || $eligibility->isEmpty()) {
                continue;
            }
            $proposedTotal = 0;
            $proposedLines = [];
            $lineDiscounts = $this->lineDiscounts($action, $eligibility, $context, $config['action_config'], $subtotals, $references, $none, $proposedTotal, $proposedLines);
            $total = array_sum(array_map(fn (Money $money): int => $money->amount, $lineDiscounts));
            if ($total <= max($toBeat, $best?->total->amount ?? 0)
                || ($promotion->budget_amount !== null && $promotion->budget_used_amount + $total > $promotion->budget_amount)) {
                continue;
            }
            $best = new AppliedPromotion(
                $promotion->id, $voucher->id, $voucher->code, $promotion->name, $lineDiscounts, Money::of($total, $context->currencyCode),
                $action instanceof ContextualPromotionAction || $action instanceof OrderPromotionAction ? $config : null,
                requested: $proposedTotal > $total ? Money::of($proposedTotal, $context->currencyCode) : null,
                requestedLineDiscounts: $proposedTotal > $total ? $proposedLines : [],
            );
        }

        return $best;
    }

    /**
     * Thành tiền theo giá bán, theo giá gốc (mốc trần giảm) và phần đã giảm (bắt đầu 0) của từng dòng.
     *
     * @return array{0: array<int, Money>, 1: array<int, Money>, 2: array<int, Money>}
     */
    private function lineAmounts(PromotionContext $context): array
    {
        $subtotals = [];
        $references = [];
        $discounted = [];
        foreach ($context->lines as $line) {
            $subtotals[$line->key] = $line->subtotal;
            $references[$line->key] = $line->referenceSubtotal();
            $discounted[$line->key] = Money::zero($context->currencyCode);
        }

        return [$subtotals, $references, $discounted];
    }

    /**
     * @param  array{type: string, config: array<string, mixed>, candidates: Eligibility, context?: PromotionContext}  $failure
     */
    private function explain(PromotionContext $context, array $failure): ?Ineligibility
    {
        $rule = $this->registry->rule($failure['type']);

        return $rule instanceof ExplainsIneligibility ? $rule->explain($failure['context'] ?? $context, $failure['config'], $failure['candidates']) : null;
    }

    /**
     * @param  array<int, Money>  $remaining
     * @param  array<string, mixed>  $config
     * @return array<int, Money>
     */
    private function propose(PromotionAction $action, PromotionContext $context, array $remaining, array $config): array
    {
        return $action instanceof ContextualPromotionAction
            ? $action->applyInContext($context, $remaining, $config)
            : $action->apply($remaining, $config, $context->currencyCode);
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<int, Money>  $subtotals
     * @param  array<int, Money>  $references
     * @param  array<int, Money>  $discounted
     * @param  int  $proposedTotal  (ra) tổng action đề xuất trước khi kẹp theo trần giảm — cho decision trace
     * @param  array<int, Money>  $proposedLines  (ra) đề xuất theo dòng trước khi kẹp
     * @return array<int, Money>
     */
    private function lineDiscounts(PromotionAction $action, Eligibility $eligibility, PromotionContext $context, array $config, array $subtotals, array $references, array $discounted, int &$proposedTotal = 0, array &$proposedLines = []): array
    {
        $remaining = [];
        $keys = $action instanceof OrderPromotionAction ? array_keys($subtotals) : $eligibility->keys;
        foreach ($keys as $key) {
            $remaining[$key] = $subtotals[$key]->subtract($discounted[$key]);
        }

        $proposed = array_intersect_key($this->propose($action, $context, $remaining, $config), $remaining);
        $proposedTotal = array_sum(array_map(fn (Money $amount): int => $amount->amount, $proposed));
        $proposedLines = array_filter($proposed, fn (Money $amount): bool => $amount->isPositive());
        $discounts = DiscountMath::capToFloor($proposed, $subtotals, $discounted, $this->maxDiscountBasisPoints, $references);

        if ($action instanceof OrderPromotionAction) {
            $unallocated = array_sum(array_map(fn (Money $amount): int => $amount->amount, $proposed))
                - array_sum(array_map(fn (Money $amount): int => $amount->amount, $discounts));
            if ($unallocated > 0) {
                $room = DiscountMath::capToFloor($remaining, $subtotals, $discounted, $this->maxDiscountBasisPoints, $references);
                foreach ($discounts as $key => $discount) {
                    $room[$key] = $room[$key]->subtract($discount);
                }
                foreach (DiscountMath::amountOff($room, Money::of($unallocated, $context->currencyCode)) as $key => $extra) {
                    $discounts[$key] = ($discounts[$key] ?? Money::zero($context->currencyCode))->add($extra);
                }
            }
        }

        return array_filter($discounts, fn (Money $discount): bool => $discount->isPositive());
    }

    /** @return RecheckConfig */
    private function configuration(Promotion $promotion): array
    {
        return [
            'action_type' => $promotion->action_type,
            'action_config' => $promotion->action_config,
            'rules' => $promotion->rules->map(fn (PromotionRuleRecord $rule): array => ['type' => $rule->rule_type, 'config' => $rule->config])->values()->all(),
        ];
    }

    /**
     * Mọi dòng của giỏ, lọc qua mọi rule (hoặc chỉ `CartContentRule` khi kiểm tra lại). Rule làm tập rỗng được ghi vào
     * `$failure` (để giải thích cho khách).
     *
     * @param  list<array{type: string, config: array<string, mixed>}>  $rules
     *
     * @param-out array{type: string, config: array<string, mixed>, candidates: Eligibility, context?: PromotionContext}|null  $failure
     */
    private function eligibility(int $promotionId, array $rules, PromotionContext $context, bool $cartContentOnly = false, ?array &$failure = null): ?Eligibility
    {
        $failure = null;
        $eligibility = new Eligibility(array_map(fn (PromotionLine $line): int => $line->key, $context->lines));

        foreach ($rules as $record) {
            $rule = $this->registry->rule($record['type']);
            if ($cartContentOnly && $rule !== null && ! $rule instanceof CartContentRule) {
                continue;
            }
            if ($rule === null) {
                Log::warning('Khuyến mãi dùng rule chưa đăng ký (plugin tắt?) — bỏ qua.', ['promotion_id' => $promotionId, 'rule_type' => $record['type']]);

                return null;
            }
            $candidates = $eligibility;
            $eligibility = $eligibility->intersect($rule->evaluate($context, $record['config'], $eligibility));
            if ($eligibility->isEmpty()) {
                $failure = ['type' => $record['type'], 'config' => $record['config'], 'candidates' => $candidates, 'context' => $context];

                return $eligibility;
            }
        }

        return $eligibility;
    }
}
