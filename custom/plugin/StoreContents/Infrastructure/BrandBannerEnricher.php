<?php

declare(strict_types=1);

namespace Plugin\StoreContents\Infrastructure;

use Modules\Storefront\Contracts\StorefrontEnricher;

/**
 * Trang thương hiệu: `extensions["vani.store-contents"].banner` (banner đầu trang thương hiệu cho Storefront API / headless).
 */
final class BrandBannerEnricher implements StorefrontEnricher
{
    public function __construct(private readonly ExtraContent $content) {}

    public function resource(): string
    {
        return 'brand';
    }

    public function enrich(array $items, string $locale): array
    {
        return $this->content->banners('brand', $items, $locale);
    }
}
