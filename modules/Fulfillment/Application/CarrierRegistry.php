<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application;

use Modules\Extension\Contracts\Extensions;
use Modules\Fulfillment\Contracts\ShippingCarrier;
use Modules\Fulfillment\Contracts\SourcingStrategy;
use Modules\Tenancy\Contracts\Settings;

/**
 * Carrier và SourcingStrategy có hiệu lực trong phạm vi hiện tại (plugin tắt thì không có mặt).
 */
final class CarrierRegistry
{
    public const string CARRIERS_TAG = ShippingCarrier::CARRIERS_TAG;

    public function __construct(
        private readonly Extensions $extensions,
        private readonly Settings $settings,
    ) {}

    public function carrier(string $code): ?ShippingCarrier
    {
        return $this->carriers()[$code] ?? null;
    }

    /**
     * Hãng nhận vận đơn MỚI: có và plugin sở hữu không đang ngừng (draining) — vận đơn đang giao vẫn dùng carrier().
     */
    public function acceptsNewShipments(string $code): bool
    {
        $carrier = $this->carrier($code);

        return $carrier !== null && $this->extensions->acceptsNewTransactions($carrier);
    }

    /**
     * Có hãng kết nối API tự đặt vận đơn (`autoBooking`) — bật thao tác "Đẩy lên hãng", menu "Giao hàng".
     */
    public function hasAutoBooking(): bool
    {
        return array_filter($this->carriers(), fn (ShippingCarrier $carrier): bool => $carrier->capabilities()->autoBooking) !== [];
    }

    /**
     * @return array<string, ShippingCarrier>
     */
    public function carriers(): array
    {
        return $this->extensions->implementations(self::CARRIERS_TAG, ShippingCarrier::class);
    }

    /**
     * Sourcing theo cấu hình `core.fulfillment.sourcing` của cửa hàng (mặc định VANI_FULFILLMENT_SOURCING).
     */
    public function sourcing(): ?SourcingStrategy
    {
        $default = (string) config('vanishop.fulfillment.sourcing', 'reserved_locations');
        $code = (string) $this->settings->get('core', 'fulfillment.sourcing', $default);
        $strategy = $this->extensions->select(SourcingStrategy::TAG, $code, $default);

        return $strategy instanceof SourcingStrategy ? $strategy : null;
    }
}
