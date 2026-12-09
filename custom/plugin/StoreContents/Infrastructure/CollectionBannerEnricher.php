<?php

declare(strict_types=1);

namespace Plugin\StoreContents\Infrastructure;

use Modules\Storefront\Contracts\StorefrontEnricher;

/**
 * Trang bộ sưu tập: `extensions["vani.store-contents"].banner` (banner đầu trang bộ sưu tập cho Storefront API / headless).
 */
final class CollectionBannerEnricher implements StorefrontEnricher
{
    public function __construct(private readonly ExtraContent $content) {}

    public function resource(): string
    {
        return 'collection';
    }

    public function enrich(array $items, string $locale): array
    {
        return $this->content->banners('collection', $items, $locale);
    }
}
