<?php

declare(strict_types=1);

namespace Modules\Promotion\Contracts;

use Modules\Promotion\Contracts\Data\VoucherPromotion;
use Modules\Shared\Contracts\PluginApi;

/**
 * Service contract chỉ đọc (0.5.200): khuyến mãi **cần mã** để nhân viên chọn khi cấu hình ở plugin — phát mã tự động,
 * gắn mã vào bài viết, đổi điểm lấy mã. Gồm cả khuyến mãi do plugin quản lý (`managedBy`). Phát mã qua {@see Vouchers}.
 */
#[PluginApi]
interface VoucherPromotions
{
    /**
     * Khuyến mãi cần mã đang bật và chưa kết thúc tại `$now` (gồm cả chưa bắt đầu, ngoài khung giờ lặp), mới nhất trước.
     *
     * @return list<VoucherPromotion>
     */
    public function available(int $now): array;

    /**
     * Theo id, mọi trạng thái — để plugin kiểm tra khuyến mãi đã chọn còn dùng được không. Không tồn tại hoặc không cần
     * mã → null.
     */
    public function find(int $promotionId, int $now): ?VoucherPromotion;
}
