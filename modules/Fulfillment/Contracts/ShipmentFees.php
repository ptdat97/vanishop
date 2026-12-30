<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Service contract: ghi phí hãng thực tế theo vận đơn (`shipments.actual_carrier_fee`), cho plugin đối soát với hãng.
 */
#[PluginApi(PluginApi::EXPERIMENTAL)]
interface ShipmentFees
{
    /** Ghi phí cho kiện chưa có phí. false = kiện đã có phí (giữ nguyên). */
    public function record(int $shipmentId, int $fee): bool;

    /**
     * Đặt phí, ghi đè số cũ; ghi nhật ký cũ → mới kèm lý do. false = phí không đổi.
     *
     * @param  string  $source  `staff` (sửa tay) hoặc id plugin
     */
    public function adjust(int $shipmentId, int $fee, string $reason, string $source): bool;
}
