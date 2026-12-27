<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure;

use Modules\Storefront\Contracts\StorefrontEnricher;

/** Trang sản phẩm: cùng dữ liệu nhãn "Bán chạy" với thẻ sản phẩm ({@see BestsellerBadgeEnricher}). */
final class BestsellerProductEnricher implements StorefrontEnricher
{
    public function __construct(private readonly BestsellerBadgeEnricher $badge) {}

    public function resource(): string
    {
        return 'product';
    }

    public function enrich(array $items, string $locale): array
    {
        return $this->badge->enrich($items, $locale);
    }
}
