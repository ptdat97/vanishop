<?php

declare(strict_types=1);

namespace Plugin\Cms\Infrastructure;

use Modules\Storefront\Contracts\StorefrontEnricher;

/**
 * Vỏ cửa hàng `GET /store`: `extensions["vani.cms"].header_links` / `.footer_links` — link các trang đánh dấu "hiện ở đầu
 * trang" / "hiện ở chân trang" cho Storefront API / headless. Không có trang nào → không có khoá. Blade hiện cùng dữ
 * liệu qua slot `header.nav` và `footer.columns`.
 */
final class NavigationEnricher implements StorefrontEnricher
{
    public function __construct(private readonly Navigation $navigation) {}

    public function resource(): string
    {
        return 'store';
    }

    public function enrich(array $items, string $locale): array
    {
        $links = $this->navigation->links($locale);
        if ($links['header'] === [] && $links['footer'] === []) {
            return [];
        }

        return array_fill_keys(
            array_map(fn (array $item): string => (string) $item['id'], $items),
            ['header_links' => $links['header'], 'footer_links' => $links['footer']],
        );
    }
}
