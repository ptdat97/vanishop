<?php

declare(strict_types=1);

namespace Modules\Promotion\Contracts\Data;

use Modules\Promotion\Contracts\ExplainsIneligibility;
use Modules\Promotion\Contracts\ShippingPromotionAction;
use Modules\Shared\Contracts\PluginApi;
use Modules\Shared\Domain\Money\Money;

/**
 * Mã voucher không áp được. reason: not_found | expired | exhausted | not_active | not_applicable | customer_limit (khách đã
 * dùng hết lượt của mình, 0.5.109) | not_owner (mã gán cho khách khác hoặc cần đăng nhập, 0.5.109) | not_combinable (đủ điều
 * kiện nhưng không dùng chung được với khuyến mãi đang áp, và không giảm nhiều hơn chúng — 0.5.191) | duplicate_type (đơn đã
 * có mã cùng loại — mỗi đơn tối đa một mã giảm giá sản phẩm và một mã giảm phí giao; mã đứng trước giữ chỗ, 0.5.194) | currency_mismatch
 * (khuyến mãi chỉ áp cho đơn bằng tiền tệ khác, ADR-061).
 * `hint`/`shortfall` (0.5.109): rule chưa đạt giải thích được ({@see ExplainsIneligibility}).
 */
#[PluginApi]
final readonly class VoucherRejection
{
    /** Loại mã (0.5.194): giảm tiền hàng — action không phải {@see ShippingPromotionAction}. */
    public const string TYPE_PRODUCT = 'product_discount';

    /** Loại mã (0.5.194): giảm phí giao — action là {@see ShippingPromotionAction}. */
    public const string TYPE_SHIPPING = 'shipping_discount';

    /** Đơn đã có mã cùng loại (0.5.194). */
    public const string DUPLICATE_TYPE = 'duplicate_type';

    /** Khuyến mãi của mã chỉ áp cho đơn bằng tiền tệ khác (ADR-061). */
    public const string CURRENCY_MISMATCH = 'currency_mismatch';

    public function __construct(
        public string $code,
        public string $reason,
        public ?string $hint = null,
        public ?Money $shortfall = null,
    ) {}
}
