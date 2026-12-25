<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application;

use Illuminate\Support\Facades\DB;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Identity\Contracts\AuditLogger;

/**
 * Phí hãng thực tế theo vận đơn (`shipments.actual_carrier_fee`, L42): ghi lần đầu từ bảng kê, điều chỉnh khi hãng báo
 * lại hoặc nhân viên sửa tay. Điều chỉnh luôn ghi nhật ký (cũ → mới, lý do).
 */
final readonly class CarrierFees
{
    public function __construct(private AuditLogger $audit) {}

    /** Ghi phí cho kiện chưa có phí. false = kiện đã có phí (giữ nguyên). */
    public function record(int $shipmentId, int $fee): bool
    {
        return Shipment::query()->whereKey($shipmentId)->whereNull('actual_carrier_fee')->update(['actual_carrier_fee' => $fee]) > 0;
    }

    /**
     * Đặt phí (ghi đè). false = phí không đổi.
     *
     * @param  string  $source  `staff` (sửa tay) | `cod_statement` (bảng kê)
     */
    public function adjust(int $shipmentId, int $fee, string $reason, string $source = 'staff'): bool
    {
        return DB::transaction(function () use ($shipmentId, $fee, $reason, $source): bool {
            $shipment = Shipment::query()->whereKey($shipmentId)->lockForUpdate()->firstOrFail();
            $previous = $shipment->actual_carrier_fee;
            if ($previous === $fee) {
                return false;
            }
            $shipment->update(['actual_carrier_fee' => $fee]);
            $this->audit->record('fulfillment.carrier_fee_adjusted', 'shipment', $shipment->id, ['from' => $previous, 'to' => $fee, 'reason' => $reason, 'source' => $source]);

            return true;
        }, attempts: 3);
    }
}
