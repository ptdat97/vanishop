<?php

declare(strict_types=1);

namespace Plugin\EInvoice\Domain;

/**
 * pending (chờ phát hành / chờ nhập số) → issuing (đang gửi nhà cung cấp) → issued | failed (lỗi dữ liệu hoặc hết lượt thử).
 * cancelled: đơn huỷ trước khi xuất, hoặc nhân viên huỷ hoá đơn đã xuất. replaced: đã có hoá đơn thay thế phát hành.
 */
enum InvoiceStatus: string
{
    case Pending = 'pending';
    case Issuing = 'issuing';
    case Issued = 'issued';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Replaced = 'replaced';

    /** Còn chờ phát hành: sửa người mua, thử lại, nhập số tay được. */
    public function open(): bool
    {
        return $this === self::Pending || $this === self::Failed;
    }
}
