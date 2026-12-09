<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

use Modules\Catalog\Events\ProductViewed;

/**
 * Service contract (0.5.183, §3.5-2): nhận beacon lượt xem trang sản phẩm. Core chỉ lọc trùng và kiểm tra mẫu đang bán rồi
 * phát {@see ProductViewed}; đếm, lưu, thống kê là việc của plugin (vd. `vani.product-views`).
 */
interface ProductViewRecorder
{
    /**
     * Cùng `$viewer` (định danh phiên ẩn danh, không lưu xuống DB) + cùng mẫu trong 30 phút chỉ tính một; mẫu không
     * hiển thị bị bỏ. Phát ProductViewed khi được tính.
     */
    public function record(int $productId, string $viewer, ?int $customerId): bool;
}
