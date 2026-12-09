<?php

declare(strict_types=1);

namespace Modules\Catalog\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Shared\Contracts\PluginApi;

/**
 * Domain event công khai (0.3.79, §3.5-2): khách xem trang sản phẩm (beacon sau khi trang tải, đã lọc trùng cùng phiên
 * trong 30 phút, chỉ mẫu đang bán). `$customerId` null với khách vãng lai; không có lịch sử xem phía server. Phát ngoài
 * transaction, đồng bộ trong request beacon — listener phải nhẹ (vd. cộng bộ đếm cache). Công khai cho plugin từ 0.5.183
 * (`vani.product-views` đếm và thống kê).
 */
#[PluginApi]
final readonly class ProductViewed
{
    use Dispatchable;

    public function __construct(
        public int $productId,
        public ?int $customerId,
    ) {}
}
