<?php

declare(strict_types=1);

namespace Plugin\TrackingPixels\Infrastructure;

/** Đơn: `purchase` với `event_id` khớp sự kiện gửi từ máy chủ. */
final class OrderEventsEnricher extends EventsEnricher
{
    public function resource(): string
    {
        return 'order';
    }

    protected function data(array $item): ?array
    {
        return ['purchase' => Payloads::purchase($item)];
    }
}
