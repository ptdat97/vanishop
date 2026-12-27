<?php

declare(strict_types=1);

namespace Plugin\Lookbook\Infrastructure;

use Illuminate\Support\Str;
use Modules\Catalog\Contracts\CatalogLookup;
use Modules\Catalog\Contracts\ContentImages;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\StoreLocale;
use Plugin\Lookbook\LookbookServiceProvider;
use Plugin\Lookbook\Persistence\Lookbook;
use Plugin\Lookbook\Persistence\LookbookImage;

/**
 * Dữ liệu lookbook cho storefront (Blade + Storefront API) theo ngôn ngữ, ảnh tra lại URL lúc hiển thị (theo lô).
 */
final class LookbookPresenter
{
    public function __construct(
        private readonly MediaDirectory $media,
        private readonly CatalogLookup $catalog,
        private readonly MediaUrls $mediaUrls,
        private readonly ContentImages $contentImages,
    ) {}

    /**
     * @param  list<Lookbook>  $lookbooks
     * @return list<array{slug: string, name: string, cover_url: ?string, url: string, images_count: int}>
     */
    public function summaries(array $lookbooks, string $locale): array
    {
        app(PageCacheTags::class)->add(LookbookServiceProvider::ID.':listing');
        $covers = $this->media->find(array_values(array_filter(array_map(fn (Lookbook $lookbook): ?int => $this->coverId($lookbook), $lookbooks))));

        return array_map(fn (Lookbook $lookbook): array => [
            'slug' => $lookbook->slug, 'name' => (string) $lookbook->text('name', $locale),
            // Kích thước có tên (Core 0.3.87): bìa cắt khung 2:3, chỉnh được ở Admin → Kích thước ảnh.
            'cover_url' => ($id = $this->coverId($lookbook)) !== null && isset($covers[$id]) ? ($this->mediaUrls->image($id, LookbookImageSizes::COVER) ?? '') : null,
            'url' => LocalizedUrls::route('storefront.p.vani-lookbook.show', $lookbook->slug, $locale),
            'images_count' => $lookbook->images->count(),
        ], $lookbooks);
    }

    /**
     * Như `summaries()`, thêm ảnh bìa không cắt khung cho ô lớn: nhiều cỡ, có ảnh riêng cho điện thoại.
     *
     * @param  list<Lookbook>  $lookbooks
     * @return list<array<string, mixed>>
     */
    public function tiles(array $lookbooks, string $locale): array
    {
        $images = $this->contentImages->resolve(array_map(fn (Lookbook $lookbook): array => [
            'desktop' => (int) $this->coverId($lookbook), 'mobile' => (int) $lookbook->cover_mobile_media_id,
        ], $lookbooks), LookbookImageSizes::TILE);

        $tiles = [];
        foreach ($this->summaries($lookbooks, $locale) as $index => $summary) {
            $tiles[] = [...$summary, 'responsive_image' => $images[$index] ?? null];
        }

        return $tiles;
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Lookbook $lookbook, string $locale): array
    {
        app(PageCacheTags::class)->add(LookbookServiceProvider::ID.':book:'.$lookbook->id);
        $ids = [...$lookbook->images->pluck('media_id')->all(), ...($lookbook->cover_media_id === null ? [] : [$lookbook->cover_media_id])];
        $media = $ids === [] ? [] : $this->media->find(array_values(array_unique($ids)));
        $name = (string) $lookbook->text('name', $locale);
        $description = $lookbook->text('description', $locale);
        $category = $lookbook->category_id === null ? null : ($this->catalog->visible('category', [$lookbook->category_id], $locale)[$lookbook->category_id] ?? null);
        $cover = $media[$this->coverId($lookbook) ?? 0] ?? null;
        $productIds = $lookbook->images->flatMap(fn (LookbookImage $image): array => $image->product_ids ?? [])->unique()->values()->all();
        $products = $this->catalog->visible('product', $productIds, $locale);

        return [
            'slug' => $lookbook->slug, 'name' => $name,
            // Một đường dẫn cho mọi ngôn ngữ; `locales` = ngôn ngữ đã dịch, để storefront ngoài dựng hreflang (G53).
            'slugs' => array_fill_keys(StoreLocale::supported(), $lookbook->slug), 'locales' => $lookbook->translatedLocales(),
            'description_html' => $description === null ? null : self::descriptionHtml($description),
            'meta_title' => $lookbook->text('meta_title', $locale) ?? $name,
            'meta_description' => $lookbook->text('meta_description', $locale) ?? ($description === null ? null : Str::limit(strip_tags($description), 160)),
            'cover_url' => $cover?->urlFor(1600),
            'responsive_image' => $this->contentImages->resolve([[
                'desktop' => (int) $lookbook->cover_media_id, 'mobile' => (int) $lookbook->cover_mobile_media_id,
            ]])[0] ?? null,
            'images' => $lookbook->images->filter(fn (mixed $image): bool => isset($media[$image->media_id]))->map(fn (mixed $image): array => [
                'url' => $media[$image->media_id]->urlFor(800), 'full_url' => $media[$image->media_id]->url,
                'srcset' => $media[$image->media_id]->srcset() ?: null,
                'alt' => (string) ($image->alt[$locale] ?? $image->alt[StoreLocale::default()] ?? $name),
                'width' => $media[$image->media_id]->width, 'height' => $media[$image->media_id]->height,
                'products' => array_values(array_map(
                    fn (int $id): array => ['name' => $products[$id]['name'], 'url' => LocalizedUrls::route('storefront.product', $products[$id]['slug'], $locale)],
                    array_intersect($image->product_ids ?? [], array_keys($products)),
                )),
            ])->values()->all(),
            // Danh mục gắn đã ẩn/xoá → không có link (tiêu chí §8.6).
            'category' => $category === null ? null : ['name' => $category['name'], 'url' => LocalizedUrls::route('storefront.category', $category['slug'], $locale)],
            'url' => LocalizedUrls::route('storefront.p.vani-lookbook.show', $lookbook->slug, $locale),
        ];
    }

    public static function descriptionHtml(string $description): string
    {
        return str_starts_with(ltrim($description), '<') && RichText::isHtml($description)
            ? RichText::sanitize($description)
            : Str::markdown($description, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    /** Ảnh bìa; không chọn → ảnh đầu tiên. */
    private function coverId(Lookbook $lookbook): ?int
    {
        return $lookbook->cover_media_id ?? $lookbook->images->first()?->media_id;
    }
}
