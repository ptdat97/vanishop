<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts\Data;

/**
 * Bên đang giữ hàng, cho màn Đối soát tồn kho.
 */
final readonly class HeldOwnerView
{
    public function __construct(
        /** Số đơn. */
        public string $label,
        /** Trạng thái đã dịch. */
        public string $status,
        /** Trang chi tiết; null = nhân viên không có quyền xem. */
        public ?string $url,
        /** null = không xác định được hàng còn hay đã đi, phải kiểm tay. */
        public ?HeldAction $action,
    ) {}
}
