<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Fulfillment\Contracts\Data\ShipmentView;
use Modules\Ordering\Contracts\Data\OrderLineData;
use Modules\Ordering\Contracts\OrderReader;

/**
 * Biến `items` của tin về đơn: món còn trong đơn, mỗi dòng một món, vd. `- 2 × Đầm lụa (Đen / M)`.
 */
final class OrderItemsText
{
    public function __construct(private readonly OrderReader $orders) {}

    public function forOrder(int $orderId): string
    {
        $lines = array_filter($this->orders->lines($orderId), fn (OrderLineData $line): bool => $line->quantity > 0);

        return $this->text($lines, array_column($lines, 'quantity', 'id'));
    }

    /** Hàng trong một kiện. */
    public function forShipment(int $orderId, ShipmentView $shipment): string
    {
        $quantities = array_column($shipment->lines, 'quantity', 'order_line_id');

        return $this->text(array_filter($this->orders->lines($orderId), fn (OrderLineData $line): bool => ($quantities[$line->id] ?? 0) > 0), $quantities);
    }

    /**
     * @param  array<int, OrderLineData>  $lines
     * @param  array<int, int>  $quantities  dòng đơn => số lượng
     */
    private function text(array $lines, array $quantities): string
    {
        return implode("\n", array_map(function (OrderLineData $line) use ($quantities): string {
            $variant = VariantOptionsText::label($line->variantOptions);

            return "- {$quantities[$line->id]} × {$line->productName}".($variant === '' ? '' : " ({$variant})");
        }, $lines));
    }
}
