<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\Menus;

use Modules\Catalog\Contracts\Data\MediaData;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Support\StoreClock;
use Modules\Storefront\Contracts\Data\LinkTarget;
use Modules\Storefront\Contracts\Data\ResolvedLink;
use Modules\Storefront\Contracts\LinkResolver;
use Modules\Storefront\Contracts\PublicPageExpiry;
use Modules\Storefront\Contracts\SharedPageData;

/**
 * Menu đã xuất bản để theme render: phân giải mọi link của menu một lần (một truy vấn mỗi loại), bỏ mục tắt, ngoài
 * khung giờ hiển thị, hoặc trỏ tới đối tượng đã xoá/ẩn (kèm cả nhánh con của nó). Ghi nhớ trong request.
 *
 * Mục trả về: `{label, url (null = tiêu đề nhóm), badge, image_url, children}`, thêm `badge_label` khi huy hiệu có chữ riêng;
 * mục cấp 1 kiểu mega-menu có thêm `display: 'mega'` và `banners: list<{label, alt, url, image: {url, srcset, width, height}}>`;
 * mục cấp 1 của vị trí khai `banners` trong theme.json có `banners` khi đã gắn banner. Cache trang (ADR-051): tag `menu:{vị trí}`,
 * hạn bản cache tới mốc hiện/ẩn sớm nhất của mục có khung giờ.
 */
final class MenuPresenter
{
    /** @var array<string, list<array<string, mixed>>|null> */
    private array $memo = [];

    public function __construct(
        private readonly MenuRepository $menus,
        private readonly LinkResolver $links,
        private readonly MediaDirectory $media,
        private readonly PageCacheTags $pageTags,
        private readonly SharedPageData $shared,
    ) {}

    /**
     * @return list<array{label: string, url: ?string, badge: ?string, badge_label?: string, image_url: ?string, display?: string, banners?: list<array<string, mixed>>, children: list<mixed>}>|null null = vị trí chưa có menu xuất bản
     */
    public function items(string $location, string $locale): ?array
    {
        $this->preload([$location], $locale);

        return $this->memo["{$locale}|{$location}"];
    }

    /**
     * Dựng mọi vị trí trang cần trong một lượt: link cùng loại và ảnh của các menu chung một truy vấn.
     *
     * @param  list<string>  $locations
     */
    public function preload(array $locations, string $locale): void
    {
        $this->pageTags->add(...array_map(fn (string $location): string => 'menu:'.$location, $locations));
        $missing = array_values(array_filter($locations, fn (string $location): bool => ! array_key_exists("{$locale}|{$location}", $this->memo)));
        if ($missing === []) {
            return;
        }

        // Menu giống nhau ở mọi trang: dựng một lần cho các trang MISS sau (§6b L91) — link (danh mục, bộ sưu tập, sản phẩm,
        // trang nội dung) và ảnh không tra lại ở mỗi trang.
        $menus = $this->shared->remember('storefront:menu:'.implode(',', $missing).":{$locale}", function () use ($missing, $locale): array {
            $this->pageTags->add(...array_map(fn (string $location): string => 'menu:'.$location, $missing));

            return $this->build($missing, $locale);
        });
        foreach ($missing as $location) {
            $this->memo["{$locale}|{$location}"] = $menus[$location];
        }
    }

    public function title(string $location, string $locale): ?string
    {
        if (! MenuRepository::supportsTitle($location)) {
            return null;
        }

        $titles = $this->menus->state($location)['published_title'];

        return $titles[$locale] ?? array_values($titles)[0] ?? null;
    }

    /**
     * @param  list<string>  $locations
     * @return array<string, list<array{label: string, url: ?string, badge: ?string, badge_label?: string, image_url: ?string, display?: string, banners?: list<array<string, mixed>>, children: list<mixed>}>|null> vị trí => mục
     */
    private function build(array $locations, string $locale): array
    {
        $now = StoreClock::now()->format('Y-m-d\TH:i');
        $published = [];
        $targets = [];
        $mediaIds = [];
        foreach ($locations as $location) {
            $published[$location] = $this->menus->published($location);
            $targets[$location] = [];
            if ($published[$location] !== null) {
                $this->collect($published[$location], $targets[$location], $mediaIds);
                $this->limitPageCache($published[$location], $now);
            }
        }

        // Id mục chỉ duy nhất trong một menu: gộp để tra một lượt, sau đó mỗi menu lấy lại kết quả đã nhớ của mình.
        $this->links->resolveMany(array_merge(...array_map('array_values', array_values($targets))), $locale);
        $images = $mediaIds === [] ? [] : $this->media->find(array_values(array_unique($mediaIds)));

        $menus = [];
        foreach ($published as $location => $items) {
            $menus[$location] = $items === null ? null : $this->present($items, $this->links->resolveMany($targets[$location], $locale), $images, $locale, $now);
        }

        return $menus;
    }

    /**
     * Mục hẹn giờ hiện/ẩn: bản cache trang hết hạn đúng mốc sớm nhất.
     *
     * @param  list<array<string, mixed>>  $items
     */
    private function limitPageCache(array $items, string $now): void
    {
        $next = null;
        $walk = function (array $items) use (&$walk, &$next, $now): void {
            foreach ($items as $item) {
                foreach (['visible_from', 'visible_to'] as $field) {
                    $at = $item[$field] ?? null;
                    if (is_string($at) && $at > $now && ($next === null || $at < $next)) {
                        $next = $at;
                    }
                }
                $walk((array) ($item['children'] ?? []));
            }
        };
        $walk($items);
        if ($next !== null) {
            PublicPageExpiry::limit(request(), StoreClock::fromInput($next));
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, LinkTarget>  $targets
     * @param  list<int>  $mediaIds
     */
    private function collect(array $items, array &$targets, array &$mediaIds): void
    {
        foreach ($items as $item) {
            if (is_array($item['link'] ?? null) && ($target = LinkTarget::fromArray($item['link'])) !== null) {
                $targets[(string) $item['id']] = $target;
            }
            if (is_int($item['image_media_id'] ?? null)) {
                $mediaIds[] = $item['image_media_id'];
            }
            if (is_int($item['image_mobile_media_id'] ?? null)) {
                $mediaIds[] = $item['image_mobile_media_id'];
            }
            foreach ((array) ($item['banners'] ?? []) as $banner) {
                $mediaIds[] = (int) $banner['image_media_id'];
                if (is_array($banner['link'] ?? null) && ($target = LinkTarget::fromArray($banner['link'])) !== null) {
                    $targets["{$item['id']}.{$banner['id']}"] = $target;
                }
            }
            $this->collect((array) ($item['children'] ?? []), $targets, $mediaIds);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, ResolvedLink>  $resolved
     * @param  array<int, MediaData>  $images
     * @return list<array{label: string, url: ?string, badge: ?string, badge_label?: string, image_url: ?string, display?: string, banners?: list<array<string, mixed>>, children: list<mixed>}>
     */
    private function present(array $items, array $resolved, array $images, string $locale, string $now): array
    {
        $shown = [];
        foreach ($items as $item) {
            if (! MenuRepository::isShown($item, $now)) {
                continue;
            }

            $link = $resolved[(string) $item['id']] ?? null;
            $override = $item['label'][$locale] ?? null;
            if ($link === null) {
                // Tiêu đề nhóm: cần nhãn theo ngôn ngữ (hoặc nhãn bất kỳ đã nhập).
                $label = $override ?? (is_array($item['label'] ?? null) ? reset($item['label']) : null);
                if (! is_string($label) || $label === '') {
                    continue;
                }
                $url = null;
            } elseif (! $link->exists) {
                continue;
            } else {
                $label = $override ?? $link->label;
                $url = $link->url;
            }

            $image = is_int($item['image_media_id'] ?? null) ? ($images[$item['image_media_id']] ?? null) : null;
            $mobile = $images[$item['image_mobile_media_id'] ?? 0] ?? null;
            $shown[] = [
                'label' => $label,
                'url' => $url,
                'badge' => $item['badge'] ?? null,
                ...(($badgeLabel = $item['badge_label'][$locale] ?? array_values($item['badge_label'] ?? [])[0] ?? null) !== null ? ['badge_label' => $badgeLabel] : []),
                'image_url' => $image?->urlFor(480),
                ...($image !== null && $mobile !== null ? ['image_mobile_url' => $mobile->urlFor(480)] : []),
                ...(($item['display'] ?? null) === MenuRepository::DISPLAY_MEGA ? ['display' => MenuRepository::DISPLAY_MEGA] : []),
                ...(isset($item['banners']) ? ['banners' => $this->banners($item, $resolved, $images, $locale)] : []),
                'children' => $this->present((array) ($item['children'] ?? []), $resolved, $images, $locale, $now),
            ];
        }

        return $shown;
    }

    /**
     * Banner của mục cấp 1; bỏ banner có ảnh đã xoá hoặc trỏ tới đối tượng đã ẩn. `label` = chữ in dưới ảnh (null = không in),
     * `alt` = chữ thay ảnh (không nhập thì lấy tên đối tượng của link).
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, ResolvedLink>  $resolved
     * @param  array<int, MediaData>  $images
     * @return list<array{label: ?string, alt: string, url: ?string, image: array{url: string, srcset: string, width: ?int, height: ?int}}>
     */
    private function banners(array $item, array $resolved, array $images, string $locale): array
    {
        $shown = [];
        foreach ((array) ($item['banners'] ?? []) as $banner) {
            $image = $images[$banner['image_media_id']] ?? null;
            $link = $resolved["{$item['id']}.{$banner['id']}"] ?? null;
            if ($image === null || ($banner['link'] !== null && ($link === null || ! $link->exists))) {
                continue;
            }
            $label = $banner['label'][$locale] ?? null;
            $shown[] = [
                'label' => $label,
                'alt' => $label ?? $link->label ?? '',
                'url' => $link?->url,
                'image' => ['url' => $image->url, 'srcset' => $image->srcset(), 'width' => $image->width, 'height' => $image->height],
            ];
        }

        return $shown;
    }
}
