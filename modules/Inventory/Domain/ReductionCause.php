<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain;

/**
 * Vì sao tồn giảm mà không phải do bán, chuyển kho hay nguồn ngoài đồng bộ (`stock_movements.cause`) — để tổng hợp hao hụt.
 */
enum ReductionCause: string
{
    case Damaged = 'damaged';
    case Lost = 'lost';
    /** Hàng mẫu, quà tặng, chụp ảnh. */
    case Sample = 'sample';
    case Other = 'other';
    /** Đếm lại hoặc sửa số tồn ra ít hơn số đang ghi. Hệ thống tự ghi, nhân viên không chọn. */
    case Count = 'count';

    /**
     * @return list<string> loại nhân viên chọn khi trừ tồn
     */
    public static function selectable(): array
    {
        return array_values(array_diff(array_column(self::cases(), 'value'), [self::Count->value]));
    }
}
