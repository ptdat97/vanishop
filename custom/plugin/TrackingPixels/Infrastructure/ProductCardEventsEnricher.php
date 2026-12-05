<?php

declare(strict_types=1);

namespace Plugin\TrackingPixels\Infrastructure;

/** Thẻ sản phẩm: `item` cho `view_item_list`. */
final class ProductCardEventsEnricher extends EventsEnricher
{
    public function resource(): string
    {
        return 'product_card';
    }

    protected function data(array $item): ?array
    {
        return ['item' => Payloads::cardItem($item)];
    }
}
