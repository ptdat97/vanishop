<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Collections;

use Modules\Catalog\Contracts\CollectionPages;
use Modules\Catalog\Contracts\ContentImages;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Contracts\RichText;

final class EloquentCollectionPages implements CollectionPages
{
    /** Cỡ ảnh bìa trên thẻ của trang tất cả bộ sưu tập. */
    private const int CARD_IMAGE_SIZE = 800;

    public function __construct(
        private readonly MediaUrls $media,
        private readonly ContentImages $contentImages,
        private readonly PageCacheTags $pageTags,
    ) {}

    public function published(string $slug, string $locale): ?array
    {
        $collection = ProductCollection::query()->wherePublishedSlug($slug, $locale)->with('translations')->first();

        return $collection === null ? null : $this->data($collection, $locale);
    }

    public function editable(int $id, string $locale): ?array
    {
        $collection = ProductCollection::query()->with('translations')->find($id);

        return $collection === null ? null : $this->data($collection, $locale);
    }

    public function listed(string $locale): array
    {
        // Thêm, sửa, ẩn bộ sưu tập đều xoá `catalog:taxonomy` (CatalogServiceProvider).
        $this->pageTags->add(PageCacheTags::CATALOG_TAXONOMY);
        $collections = ProductCollection::query()->where('status', 'active')->with('translations')
            ->orderBy('position')->orderBy('id')->limit(self::LISTED_LIMIT)->get();
        $images = $this->media->urls($collections->pluck('image_media_id')->filter()->map(fn (mixed $id): int => (int) $id)->values()->all(), self::CARD_IMAGE_SIZE);

        return $collections->map(fn (ProductCollection $collection): array => [
            'id' => $collection->id,
            'slug' => $collection->slugFor($locale),
            'name' => (string) $collection->translate('name', $locale),
            'description' => $this->plainDescription($collection->translate('description', $locale)),
            'image_url' => $collection->image_media_id === null ? null : ($images[$collection->image_media_id] ?? null),
            'image_srcset' => $this->media->srcset($collection->image_media_id),
        ])->values()->all();
    }

    public function sitemapSlugs(int $limit): iterable
    {
        foreach (ProductCollection::query()->where('status', 'active')->with('translations')->orderBy('id')->limit($limit)->get(['id', 'slug']) as $collection) {
            yield ['slugs' => $collection->slugs(), 'locales' => $collection->translatedLocales()];
        }
    }

    private function plainDescription(?string $description): ?string
    {
        $plain = $description === null ? '' : trim(RichText::plain($description));

        return $plain === '' ? null : $plain;
    }

    /** @return array{id: int, slug: string, slugs: array<string, string>, locales: list<string>, name: string, description: string|null, description_html?: string, meta_title: string|null, meta_description: string|null, image_url: string|null, image_srcset: string, status: string} */
    private function data(ProductCollection $collection, string $locale): array
    {
        return [
            'id' => $collection->id,
            'slug' => $collection->slugFor($locale),
            'slugs' => $collection->slugs(),
            'locales' => $collection->translatedLocales(),
            'name' => (string) $collection->translate('name', $locale),
            ...RichText::description($collection->translate('description', $locale)),
            'meta_title' => $collection->translate('meta_title', $locale),
            'meta_description' => $collection->translate('meta_description', $locale),
            // Ảnh bìa từ Thư viện ảnh (bản thu nhỏ 1600px cho banner đầu trang và ảnh chia sẻ).
            'image_url' => $collection->image_media_id === null ? null : $this->media->url($collection->image_media_id, 1600),
            'image_srcset' => $this->media->srcset($collection->image_media_id),
            ...($collection->image_mobile_media_id === null ? [] : ['responsive_image' => $this->contentImages->resolve([[
                'desktop' => (int) $collection->image_media_id, 'mobile' => (int) $collection->image_mobile_media_id,
            ]])[0] ?? null]),
            'status' => $collection->status,
        ];
    }
}
