<?php

declare(strict_types=1);

namespace Plugin\StoreContents\Infrastructure;

use DateTimeImmutable;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\ContentImages;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Contracts\PublicPageExpiry;
use Plugin\StoreContents\Persistence\Banner;
use Plugin\StoreContents\Persistence\ProductExtra;
use Plugin\StoreContents\StoreContentsServiceProvider;

/**
 * Nội dung thêm của cửa hàng (vani.store-contents): thanh thông báo nhiều dòng ở đầu trang, hộp ưu đãi dùng chung ở
 * trang sản phẩm, điểm nổi bật theo sản phẩm, banner đầu trang danh mục / thương hiệu / bộ sưu tập. Mọi nội dung như
 * nhau cho mọi khách nên nằm được trong HTML cache CDN.
 */
final class ExtraContent
{
    public const int MAX_HIGHLIGHTS = 8;

    public const int HIGHLIGHT_LENGTH = 160;

    public const string BANNER_OWNER = 'plg.store-contents.banner';

    public const array POSITIONS = ['after_price' => 'vani-store-contents::texts.extra_content.after_price', 'after_add_to_cart' => 'vani-store-contents::texts.extra_content.after_add_cart_button', 'after_details' => 'vani-store-contents::texts.extra_content.after_detailed_description'];

    /** Thẻ được giữ trong một dòng thông báo (Markdown một dòng: đậm, nghiêng, link). */
    private const string INLINE_TAGS = '<a><strong><em><code><del>';

    public function __construct(
        private readonly Markdown $markdown,
        private readonly MediaDirectory $media,
        private readonly MediaUrls $mediaUrls,
        private readonly Settings $settings,
        private readonly ContentImages $contentImages,
    ) {}

    /**
     * @return Collection<int, Banner>
     */
    public function allBanners(): Collection
    {
        return Banner::query()->orderByDesc('id')->get();
    }

    /**
     * Thanh thông báo đang hiệu lực (bật, trong khung giờ, có ít nhất một dòng) hoặc null.
     *
     * @return array{lines: list<string>, pause_ms: int, fade_ms: int, bg: ?string, fg: ?string, until: ?int}|null
     */
    public function announcement(string $locale, ?DateTimeImmutable $now = null): ?array
    {
        if (! (bool) $this->setting('announcement_enabled', false)) {
            return null;
        }
        $now ??= StoreClock::now();
        $from = $this->storeTime($this->setting('announcement_from'));
        $until = $this->storeTime($this->setting('announcement_to'));
        if ($until !== null && $now >= $until) {
            return null;
        }

        $lines = $this->lines((string) $this->localized('announcement_lines', $locale));
        $lines = array_values(array_filter(array_map(fn (string $line): string => $this->inline($line), $lines), fn (string $html): bool => trim(strip_tags($html)) !== ''));
        if ($lines === []) {
            return null;
        }

        if ($from !== null && $now < $from) {
            PublicPageExpiry::limit(request(), $from);

            return null;
        }
        if ($until !== null) {
            PublicPageExpiry::limit(request(), $until);
        }

        return [
            'lines' => $lines,
            'pause_ms' => max(1000, min(15000, (int) $this->setting('announcement_pause_ms', 3000))),
            'fade_ms' => max(0, min(2000, (int) $this->setting('announcement_fade_ms', 500))),
            'bg' => self::color($this->setting('announcement_bg')),
            'fg' => self::color($this->setting('announcement_fg')),
            'until' => $until?->getTimestamp(),
        ];
    }

    /**
     * Một dòng Markdown → HTML nội dòng an toàn (bỏ đoạn văn, ảnh, khối; link `javascript:` đã bị Markdown chặn).
     */
    public function inline(string $markdown): string
    {
        return trim(strip_tags($this->markdown->html($markdown), self::INLINE_TAGS));
    }

    public function promoPosition(): string
    {
        $position = (string) $this->setting('promo_box_position', 'after_add_to_cart');

        return array_key_exists($position, self::POSITIONS) ? $position : 'after_add_to_cart';
    }

    /**
     * HTML hộp ưu đãi dùng chung (đã render Markdown) hoặc null khi tắt/trống.
     */
    public function promoBox(string $locale): ?string
    {
        $markdown = trim((string) $this->localized('promo_box_markdown', $locale));

        return (bool) $this->setting('promo_box_enabled', false) && $markdown !== '' ? $this->markdown->html($markdown) : null;
    }

    /**
     * Dữ liệu `extensions["vani.store-contents"]` của trang sản phẩm: điểm nổi bật + hộp ưu đãi (null khi tắt hoặc sản phẩm ẩn hộp).
     *
     * @param  list<int>  $productIds
     * @return array<int, array{highlights: list<string>, promo_box: ?string}>
     */
    public function forProducts(array $productIds, string $locale): array
    {
        app(PageCacheTags::class)->add(...array_map(fn (int $id): string => StoreContentsServiceProvider::ID.':product:'.$id, $productIds));
        $extras = ProductExtra::query()->whereIn('product_id', $productIds)->get()->keyBy('product_id');
        $promoBox = $this->promoBox($locale);
        $default = StoreLocale::default();
        $result = [];
        foreach ($productIds as $id) {
            $extra = $extras->get($id);
            $highlights = $extra === null ? [] : (($extra->highlights[$locale] ?? []) ?: ($extra->highlights[$default] ?? []));
            $box = $extra?->hide_promo_box ? null : $promoBox;
            if ($highlights !== [] || $box !== null) {
                $result[$id] = ['highlights' => $highlights, 'promo_box' => $box];
            }
        }

        return $result;
    }

    /**
     * Giá trị cho phần form "Nội dung thêm" ở form sản phẩm.
     *
     * @return array<string, mixed>
     */
    public function productForm(int $productId): array
    {
        $extra = ProductExtra::query()->where('product_id', $productId)->first();
        $values = ['hide_promo_box' => (bool) $extra?->hide_promo_box];
        foreach (StoreLocale::supported() as $locale) {
            $values[self::highlightKey($locale)] = implode("\n", $extra->highlights[$locale] ?? []);
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function saveProduct(int $productId, array $values): void
    {
        $highlights = [];
        foreach (StoreLocale::supported() as $locale) {
            $lines = $this->highlights((string) ($values[self::highlightKey($locale)] ?? ''));
            if ($lines !== []) {
                $highlights[$locale] = $lines;
            }
        }
        $hide = (bool) ($values['hide_promo_box'] ?? false);
        if ($highlights === [] && ! $hide) {
            ProductExtra::query()->where('product_id', $productId)->first()?->delete();

            return;
        }
        ProductExtra::query()->updateOrCreate(['product_id' => $productId], ['highlights' => $highlights === [] ? null : $highlights, 'hide_promo_box' => $hide]);
    }

    /**
     * Mỗi dòng một điểm nổi bật: bỏ dòng trống, cắt độ dài, tối đa 8.
     *
     * @return list<string>
     */
    public function highlights(string $text): array
    {
        $lines = array_map(fn (string $line): string => mb_substr(trim($line), 0, self::HIGHLIGHT_LENGTH), $this->lines($text));

        return array_slice(array_values(array_filter($lines, fn (string $line): bool => $line !== '')), 0, self::MAX_HIGHLIGHTS);
    }

    public static function highlightKey(string $locale): string
    {
        return 'highlights_'.strtolower(str_replace('-', '_', $locale));
    }

    /**
     * Banner đang bật của một đối tượng catalog, đã trình bày cho storefront.
     *
     * @param  'category'|'brand'|'collection'  $subjectType
     * @return array{title: ?string, html: ?string, button_text: ?string, button_url: ?string, desktop: ?string, desktop_srcset: string, mobile: ?string, responsive_image: ?array<string, mixed>}|null
     */
    public function banner(string $subjectType, int $subjectId, string $locale): ?array
    {
        app(PageCacheTags::class)->add(StoreContentsServiceProvider::ID.':banner:'.$subjectType.':'.$subjectId);
        $banner = Banner::query()->where('subject_type', $subjectType)->where('subject_id', $subjectId)->where('active', true)->first();

        return $banner === null ? null : $this->present($banner, $locale, $this->bannerImages([$banner->subject_id => $banner])[$banner->subject_id] ?? null);
    }

    /**
     * Banner đã trình bày cho một danh sách đối tượng cùng loại (enricher, tránh N+1).
     *
     * @param  'category'|'brand'|'collection'  $subjectType
     * @param  list<array<string, mixed>>  $items
     * @return array<int, array{banner: array{title: ?string, html: ?string, button_text: ?string, button_url: ?string, desktop: ?string, desktop_srcset: string, mobile: ?string, responsive_image: ?array<string, mixed>}}>
     */
    public function banners(string $subjectType, array $items, string $locale): array
    {
        $ids = array_map(fn (array $item): int => (int) $item['id'], $items);
        app(PageCacheTags::class)->add(...array_map(fn (int $id): string => StoreContentsServiceProvider::ID.':banner:'.$subjectType.':'.$id, $ids));
        $banners = Banner::query()->where('subject_type', $subjectType)->whereIn('subject_id', $ids)->where('active', true)->get()->keyBy('subject_id');

        $images = $this->bannerImages($banners);
        $result = [];
        foreach ($ids as $id) {
            $banner = $banners->get($id);
            if ($banner !== null && ($presented = $this->present($banner, $locale, $images[$id] ?? null)) !== null) {
                $result[$id] = ['banner' => $presented];
            }
        }

        return $result;
    }

    /**
     * @param  iterable<int, Banner>  $banners
     * @return array<int|string, array<string, mixed>>
     */
    private function bannerImages(iterable $banners): array
    {
        $pairs = [];
        foreach ($banners as $id => $banner) {
            $pairs[$id] = ['desktop' => (int) $banner->desktop_media_id, 'mobile' => (int) $banner->mobile_media_id];
        }

        return $this->contentImages->resolve($pairs);
    }

    /**
     * @param  array<string, mixed>|null  $responsive
     * @return array{title: ?string, html: ?string, button_text: ?string, button_url: ?string, desktop: ?string, desktop_srcset: string, mobile: ?string, responsive_image: ?array<string, mixed>}|null
     */
    private function present(Banner $banner, string $locale, ?array $responsive): ?array
    {
        $default = StoreLocale::default();
        $markdown = $banner->text('markdown', $locale, $default);
        $desktop = $banner->desktop_media_id === null ? null : $this->mediaUrls->image($banner->desktop_media_id, StoreContentImageSizes::BANNER_DESKTOP);
        $mobileId = $banner->mobile_media_id ?? $banner->desktop_media_id;
        $buttonText = $banner->text('button_text', $locale, $default);
        $presented = [
            'title' => $banner->text('title', $locale, $default),
            'html' => $markdown === null ? null : $this->markdown->html($markdown),
            'button_text' => $buttonText,
            'button_url' => $buttonText !== null && self::allowedUrl($banner->button_url) ? $banner->button_url : null,
            'responsive_image' => $responsive,
            'desktop' => $desktop,
            'desktop_srcset' => $this->mediaUrls->srcset($banner->desktop_media_id),
            // Không có ảnh mobile → dùng ảnh desktop.
            'mobile' => $mobileId === null ? null : $this->mediaUrls->url($mobileId, StoreContentImageSizes::BANNER_MOBILE)
                ?? $this->mediaUrls->image($banner->desktop_media_id, StoreContentImageSizes::BANNER_MOBILE),
        ];

        return $presented['title'] === null && $presented['html'] === null && $desktop === null ? null : $presented;
    }

    /**
     * @param  'category'|'brand'|'collection'  $subjectType
     * @param  array{content?: array<string, array<string, ?string>>, button_url?: ?string, desktop_media_id?: ?int, mobile_media_id?: ?int, active?: bool}  $data
     */
    public function saveBanner(?Banner $banner, string $subjectType, int $subjectId, array $data): Banner
    {
        if (Banner::query()->where('subject_type', $subjectType)->where('subject_id', $subjectId)->when($banner !== null, fn (Builder $query) => $query->whereKeyNot($banner->id))->exists()) {
            throw ValidationException::withMessages(['subject_id' => __('vani-store-contents::texts.extra_content.subject_already_has_banner')]);
        }
        $url = trim((string) ($data['button_url'] ?? ''));
        if ($url !== '' && ! self::allowedUrl($url)) {
            throw ValidationException::withMessages(['button_url' => __('vani-store-contents::texts.extra_content.button_link_must_store_path')]);
        }
        $content = [];
        foreach (StoreLocale::supported() as $locale) {
            $texts = array_map(fn (mixed $value): ?string => is_string($value) && trim($value) !== '' ? trim($value) : null, array_intersect_key((array) ($data['content'][$locale] ?? []), array_flip(['title', 'markdown', 'button_text'])));
            if (isset($texts['markdown'])) {
                $texts['markdown'] = Markdown::stored($texts['markdown']);
            }
            if (array_filter($texts) !== []) {
                $content[$locale] = $texts;
            }
        }
        $desktop = isset($data['desktop_media_id']) && (int) $data['desktop_media_id'] > 0 ? (int) $data['desktop_media_id'] : null;
        $mobile = isset($data['mobile_media_id']) && (int) $data['mobile_media_id'] > 0 ? (int) $data['mobile_media_id'] : null;
        $ids = array_values(array_unique(array_filter([$desktop, $mobile])));
        $media = $ids === [] ? [] : $this->media->find($ids);
        foreach (['desktop_media_id' => $desktop, 'mobile_media_id' => $mobile] as $field => $id) {
            if ($id === null) {
                continue;
            }
            if (! isset($media[$id])) {
                throw ValidationException::withMessages([$field => __('vani-store-contents::texts.extra_content.some_images_no_longer_media')]);
            }
            if (! str_starts_with($media[$id]->mimeType, 'image/')) {
                throw ValidationException::withMessages([$field => __('vani-store-contents::texts.extra_content.banner_image_required')]);
            }
        }
        if ($mobile !== null && $desktop === null) {
            throw ValidationException::withMessages(['desktop_media_id' => __('vani-store-contents::texts.extra_content.choose_desktop_image_before_mobile')]);
        }

        return DB::transaction(function () use ($banner, $subjectType, $subjectId, $content, $url, $desktop, $mobile, $data): Banner {
            $banner ??= new Banner;
            $banner->fill([
                'subject_type' => $subjectType, 'subject_id' => $subjectId, 'content' => $content === [] ? null : $content, 'button_url' => $url === '' ? null : $url,
                'desktop_media_id' => $desktop, 'mobile_media_id' => $mobile, 'active' => (bool) ($data['active'] ?? true),
            ])->save();
            $inlineIds = collect($content)->flatMap(fn (array $texts): array => Markdown::mediaIds($texts['markdown'] ?? ''))->unique()->values()->all();
            $this->media->syncUsages(self::BANNER_OWNER, $banner->id, 'rich-text', $inlineIds);
            $this->media->syncUsages(self::BANNER_OWNER, $banner->id, 'desktop', $desktop === null ? [] : [$desktop]);
            $this->media->syncUsages(self::BANNER_OWNER, $banner->id, 'mobile', $mobile === null ? [] : [$mobile]);

            return $banner->refresh();
        });
    }

    /**
     * @param  array<string, array<string, ?string>>  $content
     * @return array<string, array<string, ?string>>
     */
    public function bannerEditorContent(array $content): array
    {
        foreach ($content as &$texts) {
            if (isset($texts['markdown'])) {
                $texts['markdown'] = trim(RichText::sanitize($this->markdown->html($texts['markdown'])));
            }
        }
        unset($texts);

        return $content;
    }

    public function deleteBanner(Banner $banner): void
    {
        DB::transaction(function () use ($banner): void {
            $banner->delete();
            $this->media->releaseUsages(self::BANNER_OWNER, $banner->id);
        });
    }

    /**
     * Link nút banner: đường dẫn trong cửa hàng (`/…`, không phải `//host`) hoặc `https://`.
     */
    public static function allowedUrl(?string $url): bool
    {
        if ($url === null || $url === '' || preg_match('/[\s\x00-\x1f]/', $url) === 1) {
            return false;
        }

        return (str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_starts_with($url, '/\\'))
            || (str_starts_with(strtolower($url), 'https://') && filter_var($url, FILTER_VALIDATE_URL) !== false);
    }

    private static function color(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? $value : null;
    }

    /**
     * @return list<string>
     */
    private function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', $text) ?: []), fn (string $line): bool => $line !== ''));
    }

    private function storeTime(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d H:i', trim($value), StoreClock::zone());

        return $parsed === false ? null : $parsed;
    }

    private function localized(string $key, string $locale): mixed
    {
        $value = $this->setting("{$key}.{$locale}");

        return is_string($value) && trim($value) !== '' ? $value : $this->setting($key.'.'.StoreLocale::default());
    }

    private function setting(string $key, mixed $default = null): mixed
    {
        return $this->settings->get(StoreContentsServiceProvider::ID, $key, $default);
    }
}
