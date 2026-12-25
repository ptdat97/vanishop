<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Modules\Catalog\Contracts\Data\VariantOptionsText;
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
        return implode("\n", array_map(function (OrderLineData $line): string {
            $variant = VariantOptionsText::label($line->variantOptions);

            return "- {$line->quantity} × {$line->productName}".($variant === '' ? '' : " ({$variant})");
        }, array_filter($this->orders->lines($orderId), fn (OrderLineData $line): bool => $line->quantity > 0)));
    }
}
