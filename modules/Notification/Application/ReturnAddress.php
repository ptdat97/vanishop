<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Modules\Fulfillment\Contracts\ShipmentReader;
use Modules\Inventory\Contracts\Data\LocationData;
use Modules\Inventory\Contracts\LocationRegistry;

/**
 * Địa chỉ khách gửi hàng trả về: kho đã giao đơn nếu kho đó nhận hàng trả, không thì kho đầu tiên (theo ưu tiên) nhận hàng trả.
 */
final class ReturnAddress
{
    public function __construct(private readonly LocationRegistry $locations, private readonly ShipmentReader $shipments) {}

    /** Rỗng khi không kho nào vừa nhận hàng trả vừa có địa chỉ. */
    public function forOrder(int $orderId): string
    {
        $candidates = array_values(array_filter($this->locations->all(), fn (LocationData $location): bool => $location->status === 'active' && $location->acceptsReturns && trim((string) $location->address) !== ''));
        foreach ($this->shipments->forOrder($orderId) as $shipment) {
            foreach ($candidates as $location) {
                if ($shipment->status === 'delivered' && $location->id === $shipment->locationId) {
                    return trim((string) $location->address);
                }
            }
        }

        return $candidates === [] ? '' : trim((string) $candidates[0]->address);
    }
}
