<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

/** Dữ liệu trang bộ sưu tập, dùng giữa Catalog và Storefront. */
interface CollectionPages
{
    /** Số bộ sưu tập tối đa của {@see self::listed()}. */
    public const int LISTED_LIMIT = 200;

    /** @return array{id: int, slug: string, slugs: array<string, string>, locales: list<string>, name: string, description: string|null, description_html?: string, meta_title: string|null, meta_description: string|null, image_url: string|null, image_srcset: string, status: string}|null */
    public function published(string $slug, string $locale): ?array;

    /** @return array{id: int, slug: string, slugs: array<string, string>, locales: list<string>, name: string, description: string|null, description_html?: string, meta_title: string|null, meta_description: string|null, image_url: string|null, image_srcset: string, status: string}|null */
    public function editable(int $id, string $locale): ?array;

    /**
     * Bộ sưu tập đang hiện cho trang tất cả bộ sưu tập, theo thứ tự sắp xếp ở Admin (tối đa {@see self::LISTED_LIMIT}).
     *
     * @return list<array{id: int, slug: string, name: string, description: string|null, image_url: string|null, image_srcset: string}>
     */
    public function listed(string $locale): array;

    /** @return iterable<array{slugs: array<string, string>, locales: list<string>}> */
    public function sitemapSlugs(int $limit): iterable;
}
