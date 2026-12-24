<?php

declare(strict_types=1);

namespace Modules\Pricing\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;

/**
 * `customerId` (0.3.35): khách đang mua — PriceResolver tự tra nhóm khách (CustomerGroupDirectory) để áp giá thành
 * viên khi `customerGroupId` chưa được đặt. Trang công khai cache được không truyền khách (giá chung).
 *
 * `currencyCode` (ADR-061): chỉ lấy giá ở tiền tệ này, SKU chưa có giá thì vắng trong kết quả — không quy đổi, không lấy giá
 * tiền tệ khác. null = tiền tệ của thị trường khách đang xem (ngoài storefront: tiền tệ của
 * cửa hàng); PriceResolver điền trước khi gọi strategy nên strategy luôn nhận mã cụ thể.
 */
#[PluginApi]
final readonly class PricingContext
{
    public function __construct(
        public int $now,
        public ?int $customerGroupId = null,
        public ?int $customerId = null,
        public ?string $currencyCode = null,
    ) {}
}
