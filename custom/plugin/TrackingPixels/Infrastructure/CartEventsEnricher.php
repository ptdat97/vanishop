<?php

declare(strict_types=1);

namespace Plugin\TrackingPixels\Infrastructure;

/** Giỏ: `begin_checkout` (dòng đã chọn). */
final class CartEventsEnricher extends EventsEnricher
{
    public function resource(): string
    {
        return 'cart';
    }

    protected function data(array $item): ?array
    {
        $event = Payloads::beginCheckoutFromCart($item);

        return $event === null ? null : ['begin_checkout' => $event];
    }
}
