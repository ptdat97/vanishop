<?php

declare(strict_types=1);

namespace Plugin\TrackingPixels\Infrastructure;

use Modules\Storefront\Contracts\StorefrontEnricher;

/**
 * Dữ liệu sự kiện đo lường (dạng GA4) gắn vào tài nguyên storefront dưới `extensions.vani.tracking-pixels` (G41): slot
 * Blade và storefront ngoài dùng chung (Blade `events.blade.php`, storefront ngoài đẩy vào `window.vaniTrackingQueue`
 * của `tracking.js`). Chưa cấu hình mã nào → không gắn gì.
 */
abstract class EventsEnricher implements StorefrontEnricher
{
    public function __construct(private readonly TrackingSettings $tracking) {}

    public function enrich(array $items, string $locale): array
    {
        if (! $this->tracking->anyConfigured()) {
            return [];
        }

        $result = [];
        foreach ($items as $item) {
            $data = $this->data($item);
            if ($data !== null) {
                $result[$item['id']] = $data;
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    abstract protected function data(array $item): ?array;
}
