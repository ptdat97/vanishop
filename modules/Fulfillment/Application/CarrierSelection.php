<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application;

use Modules\Ordering\Contracts\OrderReader;

/**
 * Chọn hãng cho vận đơn mới (docs/09-order/fulfillment.md §3): nhân viên chọn → hãng của phương thức giao khách chọn →
 * hãng mặc định của cửa hàng.
 */
final class CarrierSelection
{
    public function __construct(
        private readonly CarrierRegistry $registry,
        private readonly OrderReader $orders,
        private readonly FulfillmentSettings $fulfillmentSettings,
    ) {}

    /**
     * @return array{0: string, 1: ?string} [carrier, dịch vụ]
     */
    public function choose(int $orderId, ?string $requested): array
    {
        if ($requested !== null) {
            return [$requested, null];
        }

        $method = $this->orders->find($orderId)->shippingMethod ?? [];
        $source = (string) ($method['source'] ?? '');
        if ($source !== '' && $this->registry->acceptsNewShipments($source)) {
            return [$source, isset($method['code']) ? (string) $method['code'] : null];
        }

        // Phí giao không gắn hãng (phí cố định), carrier đã tắt hoặc đang ngừng (draining) → carrier mặc định.
        return [$this->fulfillmentSettings->defaultCarrier(), null];
    }
}
