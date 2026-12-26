<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Domain;

/**
 * Tiền thu hộ (COD) theo vận đơn: toàn bộ số còn phải thu khi giao của đơn thu ở vận đơn đầu tiên, các vận đơn tách kho
 * còn lại 0đ (shipper không thu trùng); đơn đã trả đủ → mọi vận đơn 0đ.
 */
final class ShipmentCod
{
    /**
     * @param  int  $assigned  đã ghi ở các vận đơn chưa huỷ khác của đơn (tạo thêm vận đơn cho phần còn thiếu)
     * @return list<int>
     */
    public static function amounts(int $shipmentCount, int $dueOnDelivery, int $assigned = 0): array
    {
        $amounts = array_fill(0, max(0, $shipmentCount), 0);
        if ($amounts !== []) {
            $amounts[0] = max(0, $dueOnDelivery - $assigned);
        }

        return $amounts;
    }
}
