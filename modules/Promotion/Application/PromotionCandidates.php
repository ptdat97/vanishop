<?php

declare(strict_types=1);

namespace Modules\Promotion\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Promotion\Contracts\Data\PromotionContext;
use Modules\Promotion\Contracts\Data\VoucherRejection;
use Modules\Promotion\Contracts\PromotionAction;
use Modules\Promotion\Contracts\ShippingPromotionAction;
use Modules\Promotion\Persistence\Models\Promotion;
use Modules\Promotion\Persistence\Models\Voucher;
use Modules\Shared\Context\ReadOnlyRequest;

/**
 * Khuyến mãi được xét cho một lượt đánh giá: khuyến mãi tự động đang chạy và khuyến mãi của mã dùng được, còn lượt và
 * ngân sách. Chỉ đọc; trong request chỉ đọc dữ liệu được nhớ giữa các lượt (trang giỏ tính thử từng mã của ví).
 */
final class PromotionCandidates
{
    /** Khoá nhớ trong `ReadOnlyRequest`. */
    private const string MEMO = 'promotion:';

    public function __construct(private readonly ReadOnlyRequest $readOnly) {}

    /**
     * @param  array<string, PromotionAction>  $actions
     * @return array{0: Collection<int, Promotion>, 1: array<int, Voucher>, 2: list<VoucherRejection>} khuyến mãi theo thứ
     *                                                                                                 tự xét, voucher theo khuyến mãi, mã bị từ chối
     */
    public function resolve(PromotionContext $context, array $actions): array
    {
        $usageCustomerId = $context->customerId ?? ($context->attributes['promotion_usage_customer_id'] ?? null);
        $customerUsed = $this->customerUsage(is_int($usageCustomerId) ? $usageCustomerId : null);
        $codes = array_values(array_unique(array_filter(array_map(Voucher::normalize(...), $context->voucherCodes))));
        $vouchers = $this->vouchers($context, $codes);
        [$voucherByPromotion, $rejected] = $this->accept($context, $codes, $vouchers, $actions, $customerUsed);

        $automatic = $this->automatic($context->now);
        // Nạp rule cho mọi khuyến mãi vừa đọc trong một truy vấn, kể cả mã ví sẽ tính thử ở lượt sau.
        (new EloquentCollection([...$automatic, ...array_filter(array_map(fn (Voucher $voucher): ?Promotion => $voucher->promotion, array_values($vouchers)))]))->loadMissing('rules');

        $candidates = $automatic->toBase();
        if ($voucherByPromotion !== []) {
            $candidates = $candidates->concat(array_map(fn (Voucher $voucher): Promotion => $voucher->promotion, array_values($voucherByPromotion)))
                ->keyBy(fn (Promotion $promotion): int => $promotion->id)
                ->sortBy(fn (Promotion $promotion): array => [-$promotion->priority, $promotion->id]);
        }
        $candidates = $candidates->filter(fn (Promotion $promotion): bool => $promotion->isRunningAt($context->now)
            && $promotion->appliesToCurrency($context->currencyCode) && ! $this->exhausted($promotion)
            && ! $this->customerExhausted($promotion, $customerUsed))->values();

        return [$candidates, $voucherByPromotion, $rejected];
    }

    /**
     * Khuyến mãi không cần mã, trong khoảng bắt đầu–kết thúc tại `$now` (lịch lặp theo tuần do `isRunningAt` xét). Lọc ở SQL:
     * khuyến mãi đã kết thúc vẫn `active`, không lọc thì mỗi lượt đánh giá đọc toàn bộ lịch sử khuyến mãi.
     *
     * @return EloquentCollection<int, Promotion>
     */
    private function automatic(int $now): EloquentCollection
    {
        $at = now()->setTimestamp($now);

        return $this->readOnly->remember(self::MEMO.'automatic:'.$now, fn (): EloquentCollection => Promotion::query()
            ->where('status', 'active')->where('requires_voucher', false)
            ->where(fn (Builder $query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', $at))
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $at))
            ->orderByDesc('priority')->orderBy('id')->get());
    }

    /**
     * Voucher theo mã đã chuẩn hoá, kèm khuyến mãi; gồm cả mã ví sắp tính thử khi ở request chỉ đọc.
     *
     * @param  list<string>  $codes
     * @return array<string, Voucher>
     */
    private function vouchers(PromotionContext $context, array $codes): array
    {
        if ($codes === []) {
            return [];
        }

        // Ví mã ở trang giỏ tính thử từng mã: trong request chỉ đọc, tra voucher của cả danh sách sắp tính thử một lần (§6b L93).
        $lookahead = $this->readOnly->active() ? array_filter(array_map(Voucher::normalize(...), array_filter((array) ($context->attributes[PromotionContext::VOUCHER_LOOKAHEAD] ?? []), 'is_string'))) : [];

        return array_filter($this->readOnly->rememberMany(self::MEMO.'voucher:', array_values(array_unique([...$codes, ...$lookahead])),
            fn (array $missing): array => Voucher::query()->with('promotion')->whereIn('code', $missing)->get()->keyBy('code')->all()));
    }

    /**
     * Mã dùng được theo khuyến mãi, và lý do của từng mã bị từ chối.
     *
     * @param  list<string>  $codes
     * @param  array<string, Voucher>  $vouchers
     * @param  array<string, PromotionAction>  $actions
     * @param  array<int, int>  $customerUsed
     * @return array{0: array<int, Voucher>, 1: list<VoucherRejection>}
     */
    private function accept(PromotionContext $context, array $codes, array $vouchers, array $actions, array $customerUsed): array
    {
        $byPromotion = [];
        $rejected = [];
        /** @var array<string, true> $types loại mã đã giữ chỗ — mỗi đơn tối đa một mã mỗi loại (0.5.194) */
        $types = [];

        foreach ($codes as $code) {
            $voucher = $vouchers[$code] ?? null;
            $promotion = $voucher?->promotion;

            $reason = match (true) {
                $voucher === null, $promotion === null => 'not_found',
                $voucher->status !== 'active', ! $promotion->isRunningAt($context->now) => 'not_active',
                $voucher->expires_at !== null && $voucher->expires_at->getTimestamp() <= $context->now => 'expired',
                $voucher->customer_id !== null && $voucher->customer_id !== $context->customerId => 'not_owner',
                ! $promotion->appliesToCurrency($context->currencyCode) => VoucherRejection::CURRENCY_MISMATCH,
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
     * @param  array<int, int>  $customerUsed
     */
    private function customerExhausted(Promotion $promotion, array $customerUsed): bool
    {
        return $promotion->usage_limit_per_customer !== null
            && ($customerUsed[$promotion->id] ?? 0) >= $promotion->usage_limit_per_customer;
    }
}
