<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Fulfillment\Contracts\Data\ShipmentView;
use Modules\Ordering\Contracts\Data\OrderLineData;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Returns\Contracts\Data\ReturnView;

/**
 * Biến `items` của tin về đơn: món còn trong đơn, mỗi dòng một món, vd. `- 2 × Đầm lụa (Đen / M)`, kèm ảnh món lúc đặt.
 */
final class OrderItemsText
{
    public function __construct(private readonly OrderReader $orders) {}

    public function forOrder(int $orderId): OrderItems
    {
        $lines = array_filter($this->orders->lines($orderId), fn (OrderLineData $line): bool => $line->quantity > 0);

        return $this->items($lines, array_column($lines, 'quantity', 'id'));
    }

    /** Hàng trong một kiện. */
    public function forShipment(int $orderId, ShipmentView $shipment): OrderItems
    {
        $quantities = array_column($shipment->lines, 'quantity', 'order_line_id');

        return $this->items(array_filter($this->orders->lines($orderId), fn (OrderLineData $line): bool => ($quantities[$line->id] ?? 0) > 0), $quantities);
    }

    /** Hàng khách gửi trả. */
    public function forReturn(int $orderId, ReturnView $return): OrderItems
    {
        $images = array_column($this->orders->lines($orderId), 'imageUrl', 'id');

        return OrderItems::of(array_map(fn (array $line): array => [
            'text' => "{$line['quantity']} × {$line['name']} ({$line['sku']})",
            'image' => $images[$line['order_line_id']] ?? null,
        ], $return->lines));
    }

    /**
     * @param  array<int, OrderLineData>  $lines
     * @param  array<int, int>  $quantities  dòng đơn => số lượng
     */
    private function items(array $lines, array $quantities): OrderItems
    {
        return OrderItems::of(array_values(array_map(function (OrderLineData $line) use ($quantities): array {
            $variant = VariantOptionsText::label($line->variantOptions);

            return ['text' => "{$quantities[$line->id]} × {$line->productName}".($variant === '' ? '' : " ({$variant})"), 'image' => $line->imageUrl];
        }, $lines)));
    }
}
