<?php

declare(strict_types=1);

namespace Plugin\TrackingPixels\Infrastructure;

/** Sản phẩm: `view_item` (SKU mặc định). */
final class ProductEventsEnricher extends EventsEnricher
{
    public function resource(): string
    {
        return 'product';
    }

    protected function data(array $item): ?array
    {
        return ['view_item' => Payloads::viewItem($item)];
    }
}
