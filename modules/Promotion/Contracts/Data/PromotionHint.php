<?php

declare(strict_types=1);

namespace Modules\Promotion\Contracts\Data;

use Modules\Promotion\Contracts\ExplainsIneligibility;
use Modules\Shared\Contracts\PluginApi;
use Modules\Shared\Domain\Money\Money;

/**
 * Khuyến mãi tự động (không cần mã) giỏ chưa đạt nhưng giải thích được số tiền còn thiếu (0.5.193) — "Mua thêm 120.000đ
 * để được miễn phí giao". Lấy từ rule {@see ExplainsIneligibility} có `shortfall`.
 * `target`: `merchandise` (giảm tiền hàng) | `shipping` (giảm phí giao).
 */
#[PluginApi]
final readonly class PromotionHint
{
    public const string TARGET_MERCHANDISE = 'merchandise';

    public const string TARGET_SHIPPING = 'shipping';

    public function __construct(
        public int $promotionId,
        public string $name,
        public string $target,
        public Money $shortfall,
        public string $message,
    ) {}
}
