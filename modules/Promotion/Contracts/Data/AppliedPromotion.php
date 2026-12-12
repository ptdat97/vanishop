<?php

declare(strict_types=1);

namespace Modules\Promotion\Contracts\Data;

use Modules\Shared\Domain\Money\Money;

/**
 * @phpstan-type RecheckConfig array{action_type: string, action_config: array<string, mixed>, rules: list<array{type: string, config: array<string, mixed>}>, max_discount_bp?: int}
 */
final readonly class AppliedPromotion
{
    /**
     * @param  array<int, Money>  $lineDiscounts  khoá dòng => số tiền giảm (>= 0)
     * @param  RecheckConfig|null  $recheckConfig  action, rule và trần giảm (`max_discount_bp`) lúc tính, lưu theo đơn để `recheck`; null với ưu đãi phí giao
     */
    public function __construct(
        public int $promotionId,
        public ?int $voucherId,
        public ?string $voucherCode,
        public string $name,
        public array $lineDiscounts,
        public Money $total,
        public ?array $recheckConfig = null,
        public ?Money $shippingDiscount = null,
        /** Số khuyến mãi đề xuất trước khi kẹp theo trần giảm của cửa hàng; null = không bị kẹp (0.5.198, decision trace). */
        public ?Money $requested = null,
        /** @var list<array{promotion_id: int, name: string, amount: int}> khuyến mãi bị mã độc quyền này thay thế (0.5.191, trace 0.5.198) */
        public array $displaced = [],
        /** @var array<int, Money> khoá dòng => số đề xuất trước khi kẹp (chỉ khi bị kẹp, 0.5.199) — dòng đơn lưu để tính lại khi huỷ một phần */
        public array $requestedLineDiscounts = [],
    ) {}

    /**
     * @param  list<array{promotion_id: int, name: string, amount: int}>  $displaced
     */
    public function withDisplaced(array $displaced): self
    {
        return new self($this->promotionId, $this->voucherId, $this->voucherCode, $this->name, $this->lineDiscounts, $this->total,
            $this->recheckConfig, $this->shippingDiscount, $this->requested, $displaced, $this->requestedLineDiscounts);
    }
}
