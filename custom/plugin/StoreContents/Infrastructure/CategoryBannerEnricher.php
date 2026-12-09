<?php

declare(strict_types=1);

namespace Plugin\StoreContents\Infrastructure;

use Modules\Storefront\Contracts\StorefrontEnricher;

/**
 * Trang danh mục: `extensions["vani.store-contents"].banner` (banner đầu trang danh mục cho Storefront API / headless).
 */
final class CategoryBannerEnricher implements StorefrontEnricher
{
    public function __construct(private readonly ExtraContent $content) {}

    public function resource(): string
    {
        return 'category';
    }

    public function enrich(array $items, string $locale): array
    {
        return $this->content->banners('category', $items, $locale);
    }
}
