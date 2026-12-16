<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\Seo;

use Illuminate\Support\Facades\Cache;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\CollectionPages;
use Modules\Catalog\Contracts\Data\ProductFilters;
use Modules\Catalog\Contracts\Data\ProductSearchQuery;
use Modules\Extension\Contracts\Extensions;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Contracts\SitemapProvider;

/**
 * robots.txt và sitemap.xml của native storefront (storefront §5): trang chủ, danh mục, thương hiệu, sản phẩm đang hiển
 * thị và URL plugin cung cấp (SitemapProvider). Quá PER_FILE URL (giới hạn 50 000 của giao thức sitemap) → `/sitemap.xml`
 * là sitemap index trỏ tới `/sitemap/{n}.xml` (§3.20). Cache 1 giờ. Đường dẫn Admin không được nhắc tới (bí mật, ADR-020).
 */
final class SeoDocuments
{
    /** URL mỗi file sitemap (dưới giới hạn 50 000 của giao thức). */
    public const int PER_FILE = 45_000;

    /** Trần tổng số URL (20 file) — chặn dựng sitemap vô hạn. */
    private const int MAX_URLS = self::PER_FILE * 20;

    public function __construct(
        private readonly CatalogReader $catalog,
        private readonly CollectionPages $collections,
        private readonly Extensions $extensions,
    ) {}

    public function robots(): string
    {
        $lines = ['User-agent: *'];
        foreach (['/tai-khoan', '/gio-hang', '/thanh-toan', '/don-hang', '/tra-cuu-don', '/api/'] as $path) {
            $lines[] = "Disallow: {$path}";
        }
        $lines[] = '';
        $lines[] = 'Sitemap: '.route('storefront.sitemap');

        return implode("\n", $lines)."\n";
    }

    public function sitemap(bool $defaultOnly = false): string
    {
        $files = $this->files($defaultOnly);
        if (count($files) === 1) {
            return $files[0];
        }

        $body = '';
        foreach (array_keys($files) as $index) {
            $body .= '<sitemap><loc>'.htmlspecialchars(route('storefront.sitemap.page', ['page' => $index + 1]), ENT_XML1).'</loc></sitemap>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$body.'</sitemapindex>'."\n";
    }

    public function sitemapPage(int $page, bool $defaultOnly = false): ?string
    {
        $files = $this->files($defaultOnly);

        return count($files) > 1 ? ($files[$page - 1] ?? null) : null;
    }

    /**
     * @return list<string> XML từng file sitemap
     */
    private function files(bool $defaultOnly): array
    {
        // Tươi 1 giờ; quá hạn thì vẫn trả bản cũ (tối đa thêm 1 giờ) trong lúc một request dựng lại sau khi trả response —
        // nhiều bot cùng đọc lúc hết hạn không dựng lại đồng loạt (§6b L59).
        return Cache::flexible($defaultOnly ? SitemapFilesCache::DEFAULT_LOCALE_KEY : SitemapFilesCache::FILES_KEY, [3600, 7200], fn (): array => $this->build($defaultOnly), ['seconds' => 120]);
    }

    /**
     * Sitemap đa ngôn ngữ (ADR-038 §6): mỗi bản đã dịch là một `<url>`, kèm `xhtml:link` tới mọi bản đã dịch và
     * `x-default` (ngôn ngữ mặc định). Bản chưa dịch không vào sitemap. URL của plugin (`SitemapProvider`) giữ nguyên.
     *
     * @return list<string>
     */
    private function build(bool $defaultOnly): array
    {
        $default = StoreLocale::default();
        $locales = $defaultOnly ? [$default] : StoreLocale::supported();
        /** @var list<array<string, string>> $groups mỗi phần tử: mã ngôn ngữ => URL của cùng nội dung (chỉ bản đã dịch) */
        $groups = [];
        $all = fn (string $route, mixed $parameters = []): array => array_combine($locales, array_map(fn (string $locale): string => LocalizedUrls::route($route, $parameters, $locale), $locales));

        $groups[] = $all('storefront.home');
        $groups[] = $all('storefront.collections');
        $groups[] = $all('storefront.brands');
        $walk = function (array $nodes) use (&$walk, &$groups, $locales): void {
            foreach ($nodes as $node) {
                $groups[] = array_intersect_key(PageAlternates::forSlugs('storefront.category', $node['slugs']), array_flip(array_intersect($locales, $node['locales'])));
                $walk($node['children'] ?? []);
            }
        };
        $walk($this->catalog->categoryTree($default));
        foreach ($this->collections->sitemapSlugs(max(0, self::MAX_URLS - count($groups))) as $collection) {
            $groups[] = array_intersect_key(PageAlternates::forSlugs('storefront.collection', $collection['slugs']), array_flip(array_intersect($locales, $collection['locales'])));
        }
        foreach ($this->catalog->brands() as $brand) {
            $groups[] = $all('storefront.brand', $brand['slug']);
        }

        $now = now()->getTimestamp();
        $products = [];
        foreach ($locales as $locale) {
            for ($page = 1; count($products) < self::MAX_URLS; $page++) {
                $items = $this->catalog->searchProducts(new ProductFilters(now: $now, page: $page, perPage: ProductSearchQuery::MAX_PER_PAGE), $locale)['items'];
                foreach ($items as $item) {
                    if (in_array($locale, (array) ($item['locales'] ?? [$default]), true)) {
                        $products[$item['id']][$locale] = LocalizedUrls::route('storefront.product', $item['slug'], $locale);
                    }
                }
                if (count($items) < ProductSearchQuery::MAX_PER_PAGE) {
                    break;
                }
            }
        }
        $groups = [...$groups, ...array_values($products)];

        // URL của plugin (trang nội dung, bài viết…): lỗi của một plugin chỉ bỏ phần của plugin đó.
        foreach ($this->extensions->tagged(SitemapProvider::TAG) as $provider) {
            if ($provider instanceof SitemapProvider && count($groups) < self::MAX_URLS) {
                $limit = self::MAX_URLS - count($groups);
                foreach (array_slice($this->extensions->call($provider, fn (): array => $provider->urls($limit), [], 'sitemap'), 0, $limit) as $url) {
                    $groups[] = [$default => (string) $url];
                }
            }
        }

        $entries = [];
        $seen = [];
        foreach ($groups as $group) {
            $links = '';
            if (count($group) > 1) {
                foreach ([...$group, ...(isset($group[$default]) ? ['x-default' => $group[$default]] : [])] as $hreflang => $href) {
                    $links .= '<xhtml:link rel="alternate" hreflang="'.$hreflang.'" href="'.htmlspecialchars($href, ENT_XML1).'"/>';
                }
            }
            foreach ($group as $url) {
                if (! isset($seen[$url])) {
                    $seen[$url] = true;
                    $entries[] = '<url><loc>'.htmlspecialchars($url, ENT_XML1).'</loc>'.$links.'</url>';
                }
            }
        }

        return array_map(
            fn (array $chunk): string => '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'.implode('', $chunk).'</urlset>'."\n",
            array_chunk($entries, self::PER_FILE) ?: [[]],
        );
    }
}
