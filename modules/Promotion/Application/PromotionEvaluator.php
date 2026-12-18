<?php

declare(strict_types=1);

namespace Modules\Promotion\Application;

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
use Modules\Promotion\Contracts\PromotionRule;
use Modules\Promotion\Contracts\ShippingPromotionAction;
use Modules\Promotion\Domain\DiscountMath;
use Modules\Promotion\Domain\Stacking;
use Modules\Promotion\Persistence\Models\Promotion;
use Modules\Promotion\Persistence\Models\PromotionRuleRecord;
use Modules\Promotion\Persistence\Models\Voucher;
use Modules\Shared\Domain\Money\Money;

/**
 * Flow: docs/03-domains/promotion.md §4. Tính mức giảm; chọn khuyến mãi và mã ở
 * `PromotionCandidates`, ghi lượt dùng ở `PromotionUsageLedger`.
 *
 * @phpstan-import-type RecheckConfig from AppliedPromotion
 */
final class PromotionEvaluator implements PromotionEngine
{
    public function __construct(
        private readonly PromotionRegistry $registry,
        private readonly int $maxDiscountBasisPoints,
        private readonly PromotionCandidates $candidates,
        private readonly PromotionUsageLedger $usage,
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

        [$candidates, $voucherByPromotion, $rejected] = $this->candidates->resolve($context, $actions);
        // Tra rule một lần cho cả lượt: mỗi lần tra dựng lại mọi rule đã đăng ký.
        $rules = $candidates->isEmpty() ? [] : $this->registry->rules();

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
            $eligibility = $this->eligibility($promotion->id, $config['rules'], $rules, $this->withPrior($context, $discounted), failure: $failure);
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
                $lineDiscounts = $this->lineDiscounts($action, $eligibility, $context, $config['action_config'], $subtotals, $references, $discounted, $this->maxDiscountBasisPoints, $proposedTotal, $proposedLines);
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
                // Khách bớt hàng sau này: `recheck` tính theo khuyến mãi và trần giảm lúc đặt, không theo bản Admin đã sửa. Phí giao không kiểm tra lại.
                $shippingDiscount === null ? $config : null,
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
            $best = $this->bestExclusiveVoucher($blocked, $voucherByPromotion, $actions, $rules, $context, $subtotals, $references, $applied, $failures);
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
                $explained = $failure === null ? null : $this->explain($context, $failure, $rules);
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

        return new PromotionResult($applied, $rejected, [...($merchandise->hints ?? []), ...$this->hints($candidates, $failures, $applied, $rules, $context, $shipping !== null)],
            [...($merchandise->skipped ?? []), ...$skipped]);
    }

    public function recordUsage(int $orderId, ?int $customerId, string $currencyCode, PromotionResult $result): void
    {
        $this->usage->record($orderId, $customerId, $currencyCode, $result);
    }

    public function revertUsage(int $orderId): void
    {
        $this->usage->revert($orderId);
    }

    public function adjustUsage(int $orderId, array $currentDiscounts): void
    {
        $this->usage->adjust($orderId, $currentDiscounts);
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
        $actions = $this->registry->actions();
        $rules = $this->registry->rules();

        $result = [];
        foreach ($promotionIds as $promotionId) {
            $config = $configs[$promotionId] ?? null;
            $action = $config === null ? null : $actions[$config['action_type']] ?? null;
            $eligibility = $config === null ? null : $this->eligibility($promotionId, $config['rules'], $rules, $this->withPrior($context, $discounted), cartContentOnly: true);
            if ($config === null || $action === null || $action instanceof ShippingPromotionAction || $eligibility === null) {
                continue; // không kiểm tra lại được → nơi gọi giữ nguyên
            }
            if ($eligibility->isEmpty() || $context->lines === []) {
                $result[$promotionId] = [];

                continue;
            }

            $lineDiscounts = $this->lineDiscounts($action, $eligibility, $context, $config['action_config'], $subtotals, $references, $discounted, $config['max_discount_bp'] ?? $this->maxDiscountBasisPoints);
            foreach ($lineDiscounts as $key => $discount) {
                $discounted[$key] = $discounted[$key]->add($discount);
            }
            $result[$promotionId] = $lineDiscounts;
        }

        return $result;
    }

    /**
     * Khuyến mãi tự động (không cần mã) chưa áp vì rule giải thích được số tiền còn thiếu → gợi ý cho khách (0.5.193).
     *
     * @param  Collection<int, Promotion>  $candidates
     * @param  array<int, array{type: string, config: array<string, mixed>, candidates: Eligibility, context?: PromotionContext}>  $failures
     * @param  list<AppliedPromotion>  $applied
     * @param  array<string, PromotionRule>  $rules
     * @return list<PromotionHint>
     */
    private function hints(Collection $candidates, array $failures, array $applied, array $rules, PromotionContext $context, bool $shipping): array
    {
        $appliedIds = array_fill_keys(array_map(fn (AppliedPromotion $promotion): int => $promotion->promotionId, $applied), true);
        $hints = [];
        foreach ($failures as $promotionId => $failure) {
            $promotion = $candidates->firstWhere('id', $promotionId);
            if ($promotion === null || $promotion->requires_voucher || isset($appliedIds[$promotionId])) {
                continue;
            }
            $explained = $this->explain($context, $failure, $rules);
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
     * @param  array<string, PromotionRule>  $rules
     * @param  array<int, Money>  $subtotals
     * @param  array<int, Money>  $references
     * @param  list<AppliedPromotion>  $applied
     * @param  array<int, array{type: string, config: array<string, mixed>, candidates: Eligibility, context?: PromotionContext}>  $failures
     */
    private function bestExclusiveVoucher(array $blocked, array $voucherByPromotion, array $actions, array $rules, PromotionContext $context, array $subtotals, array $references, array $applied, array &$failures): ?AppliedPromotion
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
            $eligibility = $this->eligibility($promotion->id, $config['rules'], $rules, $this->withPrior($context, $none), failure: $failure);
            if ($failure !== null) {
                $failures[$promotion->id] = $failure;
            }
            if ($eligibility === null || $eligibility->isEmpty()) {
                continue;
            }
            $proposedTotal = 0;
            $proposedLines = [];
            $lineDiscounts = $this->lineDiscounts($action, $eligibility, $context, $config['action_config'], $subtotals, $references, $none, $this->maxDiscountBasisPoints, $proposedTotal, $proposedLines);
            $total = array_sum(array_map(fn (Money $money): int => $money->amount, $lineDiscounts));
            if ($total <= max($toBeat, $best?->total->amount ?? 0)
                || ($promotion->budget_amount !== null && $promotion->budget_used_amount + $total > $promotion->budget_amount)) {
                continue;
            }
            $best = new AppliedPromotion(
                $promotion->id, $voucher->id, $voucher->code, $promotion->name, $lineDiscounts, Money::of($total, $context->currencyCode),
                $config,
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
     * @param  array<string, PromotionRule>  $rules
     */
    private function explain(PromotionContext $context, array $failure, array $rules): ?Ineligibility
    {
        $rule = $rules[$failure['type']] ?? null;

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
     * @param  int  $maxDiscountBasisPoints  trần giảm: mức hiện tại khi đánh giá giỏ, mức lúc đặt khi `recheck`
     * @param  int  $proposedTotal  (ra) tổng action đề xuất trước khi kẹp theo trần giảm — cho decision trace
     * @param  array<int, Money>  $proposedLines  (ra) đề xuất theo dòng trước khi kẹp
     * @return array<int, Money>
     */
    private function lineDiscounts(PromotionAction $action, Eligibility $eligibility, PromotionContext $context, array $config, array $subtotals, array $references, array $discounted, int $maxDiscountBasisPoints, int &$proposedTotal = 0, array &$proposedLines = []): array
    {
        $remaining = [];
        $keys = $action instanceof OrderPromotionAction ? array_keys($subtotals) : $eligibility->keys;
        foreach ($keys as $key) {
            $remaining[$key] = $subtotals[$key]->subtract($discounted[$key]);
        }

        $proposed = array_intersect_key($this->propose($action, $context, $remaining, $config), $remaining);
        $proposedTotal = array_sum(array_map(fn (Money $amount): int => $amount->amount, $proposed));
        $proposedLines = array_filter($proposed, fn (Money $amount): bool => $amount->isPositive());
        $discounts = DiscountMath::capToFloor($proposed, $subtotals, $discounted, $maxDiscountBasisPoints, $references);

        if ($action instanceof OrderPromotionAction) {
            $unallocated = array_sum(array_map(fn (Money $amount): int => $amount->amount, $proposed))
                - array_sum(array_map(fn (Money $amount): int => $amount->amount, $discounts));
            if ($unallocated > 0) {
                $room = DiscountMath::capToFloor($remaining, $subtotals, $discounted, $maxDiscountBasisPoints, $references);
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
            'max_discount_bp' => $this->maxDiscountBasisPoints,
        ];
    }

    /**
     * Mọi dòng của giỏ, lọc qua mọi rule (hoặc chỉ `CartContentRule` khi kiểm tra lại). Rule làm tập rỗng được ghi vào
     * `$failure` (để giải thích cho khách).
     *
     * @param  list<array{type: string, config: array<string, mixed>}>  $records  rule đã lưu của khuyến mãi
     * @param  array<string, PromotionRule>  $rules  rule đang đăng ký, theo type
     * @param  array<string, mixed>|null  $failure
     *
     * @param-out array{type: string, config: array<string, mixed>, candidates: Eligibility, context?: PromotionContext}|null  $failure
     */
    private function eligibility(int $promotionId, array $records, array $rules, PromotionContext $context, bool $cartContentOnly = false, ?array &$failure = null): ?Eligibility
    {
        $failure = null;
        $eligibility = new Eligibility(array_map(fn (PromotionLine $line): int => $line->key, $context->lines));

        foreach ($records as $record) {
            $rule = $rules[$record['type']] ?? null;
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
