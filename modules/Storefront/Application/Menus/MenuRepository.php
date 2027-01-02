<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\Menus;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Application\Theme\Themes;
use Modules\Storefront\Contracts\Data\LinkTarget;
use Modules\Storefront\Contracts\LinkResolver;
use Throwable;

/**
 * Menu theo vị trí do theme khai báo (`theme.json` → `menus`), lưu ở cấu hình cửa hàng `core.storefront.menu.<vị trí>`
 * (module Storefront không có bảng, ADR-021): bản nháp, bản đã xuất bản và tối đa 10 bản xuất bản trước để khôi phục.
 * Storefront chỉ đọc bản đã xuất bản.
 *
 * Mục: `{id, link: LinkTarget|null, label: {locale: nhãn}, badge: null|new|sale, image_media_id (tới cấp `image_depth` của vị trí, mặc định chỉ cấp 1), enabled,
 * visible_from, visible_to (giờ cửa hàng, `Y-m-d\TH:i`), children}`. Mục không có link là tiêu đề nhóm (cần nhãn).
 *
 * Vị trí có `mega` trong theme.json: mục cấp 1 kiểu mega-menu có thêm `display: 'mega'` và `banners: list<{id, image_media_id,
 * link: LinkTarget|null, label: {locale: chữ}}>`; kiểu thường không có hai khoá này (đổi về kiểu thường thì banner bị bỏ).
 *
 * @phpstan-type MenuItem array{id: string, link: array{type: string, value: string, label: array<string, string>}|null, label: array<string, string>, badge: ?string, image_media_id: ?int, enabled: bool, visible_from: ?string, visible_to: ?string, display?: string, banners?: list<array<string, mixed>>, children: list<mixed>}
 */
final class MenuRepository
{
    public const int MAX_ITEMS = 200;

    public const int MAX_VERSIONS = 10;

    public const array BADGES = ['new', 'sale'];

    public const string DISPLAY_DROPDOWN = 'dropdown';

    public const string DISPLAY_MEGA = 'mega';

    /** Số banner tối đa của một mega-menu; vị trí khai `banners` trong theme.json có giới hạn riêng. */
    public const int MAX_BANNERS = 3;

    public const int MAX_BADGE_LABEL = 12;

    private const string SETTING = 'storefront.menu.';

    public function __construct(
        private readonly Settings $settings,
        private readonly Themes $themes,
        private readonly LinkResolver $links,
        private readonly MediaDirectory $media,
    ) {}

    /**
     * @return array<string, array{label: string, depth: int, image_depth: int, mega: bool, banners: int}>
     */
    public function locations(): array
    {
        return $this->themes->menuLocations();
    }

    /**
     * @return array{draft: list<array<string, mixed>>, published: list<array<string, mixed>>|null, draft_title: array<string, string>, published_title: array<string, string>, published_at: ?string, versions: list<array{items: list<array<string, mixed>>, title?: array<string, string>, published_at: ?string}>, updated_at: ?string}
     */
    public function state(string $location): array
    {
        $this->location($location);
        $stored = $this->settings->get('core', self::SETTING.$location);
        $stored = is_array($stored) ? $stored : [];

        return [
            'draft' => array_values((array) ($stored['draft'] ?? ($stored['published'] ?? []))),
            'published' => isset($stored['published']) && is_array($stored['published']) ? array_values($stored['published']) : null,
            'draft_title' => $stored['draft_title'] ?? $stored['published_title'] ?? [],
            'published_title' => $stored['published_title'] ?? [],
            'published_at' => $stored['published_at'] ?? null,
            'versions' => array_values(array_filter((array) ($stored['versions'] ?? []), 'is_array')),
            'updated_at' => $stored['updated_at'] ?? null,
        ];
    }

    public static function supportsTitle(string $location): bool
    {
        return preg_match('/^footer_[1-4]$/D', $location) === 1;
    }

    /**
     * Bản đã xuất bản; null nếu vị trí chưa có menu (theme dùng mặc định của nó).
     *
     * @return list<array<string, mixed>>|null
     */
    public function published(string $location): ?array
    {
        return isset($this->locations()[$location]) ? $this->state($location)['published'] : null;
    }

    /**
     * Mục đang bật và trong khung giờ hiển thị.
     *
     * @param  array<string, mixed>  $item
     */
    public static function isShown(array $item, string $now): bool
    {
        return ($item['enabled'] ?? true) && (($item['visible_from'] ?? null) === null || $now >= $item['visible_from'])
            && (($item['visible_to'] ?? null) === null || $now < $item['visible_to']);
    }

    /**
     * Kiểm tra + chuẩn hoá rồi lưu nháp.
     *
     * @param  list<mixed>  $items
     * @param  array<string, string|null>|null  $title
     */
    public function saveDraft(string $location, array $items, ?array $title = null): void
    {
        ['depth' => $depth, 'image_depth' => $imageDepth, 'mega' => $mega, 'banners' => $maxBanners] = $this->location($location);
        $count = 0;
        $clean = $this->normalize($items, 1, $depth, $imageDepth, $mega, $maxBanners, 'items', $count);

        $changes = ['draft' => $clean, 'updated_at' => now()->toIso8601String()];
        if ($title !== null && self::supportsTitle($location)) {
            $title = array_intersect_key($title, array_flip(StoreLocale::supported()));
            $changes['draft_title'] = array_filter(array_map(fn (?string $text): string => trim($text ?? ''), $title), fn (string $text): bool => $text !== '');
        }
        $this->write($location, $changes);
    }

    /** Xuất bản bản nháp; bản đang xuất bản vào lịch sử (giữ 10 bản gần nhất). */
    public function publish(string $location): void
    {
        $state = $this->state($location);
        $versions = $state['versions'];
        if ($state['published'] !== null) {
            array_unshift($versions, ['items' => $state['published'], 'title' => $state['published_title'], 'published_at' => $state['published_at']]);
        }

        $this->write($location, [
            'published' => $state['draft'],
            'published_title' => $state['draft_title'],
            'published_at' => now()->toIso8601String(),
            'versions' => array_slice($versions, 0, self::MAX_VERSIONS),
        ]);
    }

    /** Bỏ thay đổi chưa xuất bản. */
    public function discardDraft(string $location): void
    {
        $state = $this->state($location);
        $this->write($location, ['draft' => $state['published'] ?? [], 'draft_title' => $state['published_title'], 'updated_at' => now()->toIso8601String()]);
    }

    /** Đưa một bản xuất bản trước vào nháp (xuất bản lại để áp dụng). */
    public function restore(string $location, int $version): void
    {
        $versions = $this->state($location)['versions'];
        $items = $versions[$version]['items'] ?? throw ValidationException::withMessages(['business' => __('storefront::texts.menu_repository.version_does_not_exist')]);

        $this->write($location, ['draft' => $items, 'draft_title' => $versions[$version]['title'] ?? [], 'updated_at' => now()->toIso8601String()]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function write(string $location, array $changes): void
    {
        $stored = $this->settings->get('core', self::SETTING.$location);
        $state = [...(is_array($stored) ? $stored : []), ...$changes];
        $ids = [];
        $collect = function (array $items) use (&$collect, &$ids): void {
            foreach ($items as $item) {
                if (isset($item['image_mobile_media_id'])) {
                    $ids[] = (int) $item['image_media_id'];
                    $ids[] = (int) $item['image_mobile_media_id'];
                }
                foreach ($item['banners'] ?? [] as $banner) {
                    $ids[] = (int) $banner['image_media_id'];
                }
                $collect($item['children'] ?? []);
            }
        };
        $collect($state['draft'] ?? []);
        $collect($state['published'] ?? []);
        foreach ($state['versions'] ?? [] as $version) {
            $collect($version['items'] ?? []);
        }
        DB::transaction(function () use ($location, $state, $ids): void {
            $this->settings->set('core', self::SETTING.$location, $state);
            $this->media->syncUsages('storefront.menu', 1, $location, array_values(array_unique($ids)));
        });
    }

    /**
     * @return array{label: string, depth: int, image_depth: int, mega: bool, banners: int}
     */
    private function location(string $location): array
    {
        return $this->locations()[$location] ?? throw ValidationException::withMessages(['location' => __('storefront::texts.menu_repository.theme_has_no_such_menu')]);
    }

    /**
     * @param  array<array-key, mixed>  $items  dữ liệu gửi lên (JSON object/mảng bất kỳ) — chuẩn hoá về danh sách
     * @return list<array<string, mixed>>
     */
    private function normalize(array $items, int $level, int $maxDepth, int $imageDepth, bool $mega, int $maxBanners, string $path, int &$count): array
    {
        $clean = [];
        foreach (array_values($items) as $index => $item) {
            $key = "{$path}.{$index}";
            $item = is_array($item) ? $item : [];
            if (++$count > self::MAX_ITEMS) {
                throw ValidationException::withMessages(['items' => __('storefront::texts.menu_repository.most').self::MAX_ITEMS.__('storefront::texts.menu_repository.items_per_menu')]);
            }

            $label = $this->label($item['label'] ?? null);
            $link = $this->link($item['link'] ?? null, "{$key}.link");
            if ($link === null && $label === []) {
                throw ValidationException::withMessages(["{$key}.label" => __('storefront::texts.menu_repository.items_without_link_need_label')]);
            }

            $badge = $item['badge'] ?? null;
            if ($badge !== null && $badge !== '' && ! in_array($badge, self::BADGES, true)) {
                throw ValidationException::withMessages(["{$key}.badge" => __('storefront::texts.menu_repository.invalid_badge')]);
            }

            [$from, $to] = [$this->time($item['visible_from'] ?? null, "{$key}.visible_from"), $this->time($item['visible_to'] ?? null, "{$key}.visible_to")];
            if ($from !== null && $to !== null && $from >= $to) {
                throw ValidationException::withMessages(["{$key}.visible_to" => __('storefront::texts.menu_repository.end_time_must_after_start')]);
            }

            $children = (array) ($item['children'] ?? []);
            if ($children !== [] && $level >= $maxDepth) {
                throw ValidationException::withMessages(["{$key}.children" => __('storefront::texts.menu_repository.location_allows_most_max_depth', ['max_depth' => $maxDepth])]);
            }

            $media = $item['image_media_id'] ?? null;
            $mobile = $item['image_mobile_media_id'] ?? null;
            if ($mobile !== null && $level <= $imageDepth) {
                if (! is_numeric($media) || (int) $media <= 0) {
                    throw ValidationException::withMessages(["{$key}.image_media_id" => __('validation.required', ['attribute' => __('storefront::admin.responsive_images.main')])]);
                }
                $resolved = $this->media->find(is_numeric($mobile) ? [(int) $media, (int) $mobile] : [(int) $media]);
                if (! str_starts_with($resolved[(int) $media]->mimeType ?? '', 'image/')) {
                    throw ValidationException::withMessages(["{$key}.image_media_id" => __('storefront::texts.page_blocks.choose_image')]);
                }
                if (! is_numeric($mobile) || ! str_starts_with($resolved[(int) $mobile]->mimeType ?? '', 'image/')) {
                    throw ValidationException::withMessages(["{$key}.image_mobile_media_id" => __('storefront::texts.page_blocks.choose_image')]);
                }
            }
            $display = $item['display'] ?? self::DISPLAY_DROPDOWN;
            if (! in_array($display, [self::DISPLAY_DROPDOWN, self::DISPLAY_MEGA], true)) {
                throw ValidationException::withMessages(["{$key}.display" => __('storefront::texts.menu_repository.invalid_display')]);
            }
            $badgeLabel = $badge === null || $badge === '' ? [] : $this->label($item['badge_label'] ?? null, self::MAX_BADGE_LABEL);
            $isMega = $mega && $display === self::DISPLAY_MEGA;
            $banners = $isMega || $maxBanners > 0 ? $this->banners((array) ($item['banners'] ?? []), $isMega ? self::MAX_BANNERS : $maxBanners, "{$key}.banners") : [];
            $clean[] = [
                'id' => $this->id($item['id'] ?? null),
                'link' => $link?->toArray(),
                'label' => $label,
                'badge' => $badge === '' ? null : $badge,
                ...($badgeLabel !== [] ? ['badge_label' => $badgeLabel] : []),
                'image_media_id' => $level <= $imageDepth && is_numeric($media) && (int) $media > 0 ? (int) $media : null,
                ...($level <= $imageDepth && $mobile !== null ? ['image_mobile_media_id' => (int) $mobile] : []),
                'enabled' => (bool) ($item['enabled'] ?? true),
                'visible_from' => $from,
                'visible_to' => $to,
                ...($isMega ? ['display' => $display] : []),
                ...($isMega || $banners !== [] ? ['banners' => $banners] : []),
                'children' => $this->normalize($children, $level + 1, $maxDepth, $imageDepth, false, 0, "{$key}.children", $count),
            ];
        }

        return $clean;
    }

    /**
     * @param  array<array-key, mixed>  $banners
     * @return list<array{id: string, image_media_id: int, link: array<string, mixed>|null, label: array<string, string>}>
     */
    private function banners(array $banners, int $max, string $path): array
    {
        if (count($banners) > $max) {
            throw ValidationException::withMessages([$path => __('storefront::texts.menu_repository.too_many_banners', ['max' => $max])]);
        }

        $banners = array_map(fn (mixed $banner): array => is_array($banner) ? $banner : [], array_values($banners));
        $mediaIds = array_map(fn (array $banner): int => is_numeric($banner['image_media_id'] ?? null) ? (int) $banner['image_media_id'] : 0, $banners);
        $images = $mediaIds === [] ? [] : $this->media->find(array_values(array_unique($mediaIds)));

        $clean = [];
        foreach ($banners as $index => $banner) {
            if (! str_starts_with($images[$mediaIds[$index]]->mimeType ?? '', 'image/')) {
                throw ValidationException::withMessages(["{$path}.{$index}.image_media_id" => __('storefront::texts.page_blocks.choose_image')]);
            }
            $clean[] = [
                'id' => $this->id($banner['id'] ?? null),
                'image_media_id' => $mediaIds[$index],
                'link' => $this->link($banner['link'] ?? null, "{$path}.{$index}.link")?->toArray(),
                'label' => $this->label($banner['label'] ?? null),
            ];
        }

        return $clean;
    }

    private function id(mixed $id): string
    {
        return is_string($id) && preg_match('/^[a-z0-9]{1,24}$/D', $id) === 1 ? $id : bin2hex(random_bytes(6));
    }

    /**
     * @return array<string, string>
     */
    private function label(mixed $label, int $max = 80): array
    {
        return array_filter(array_map(fn (mixed $text): string => mb_substr(trim((string) $text), 0, $max), (array) $label), fn (string $text): bool => $text !== '');
    }

    private function link(mixed $data, string $key): ?LinkTarget
    {
        $link = is_array($data) ? LinkTarget::fromArray($data) : null;
        if ($link !== null && ! $this->links->accepts($link)) {
            throw ValidationException::withMessages([$key => __('storefront::texts.menu_repository.invalid_link_link_type_no')]);
        }

        return $link;
    }

    private function time(mixed $value, string $key): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return Carbon::parse((string) $value, StoreClock::timezone())->format('Y-m-d\TH:i');
        } catch (Throwable) {
            throw ValidationException::withMessages([$key => __('storefront::texts.menu_repository.invalid_time')]);
        }
    }
}
