<?php

declare(strict_types=1);

namespace Plugin\StoreContents;

use Modules\Catalog\Contracts\ImageSizeProvider;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\PluginServiceProvider;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Contracts\Data\SlotView;
use Modules\Storefront\Contracts\StorefrontEnricher;
use Plugin\StoreContents\Database\StoreContentsDemoContent;
use Plugin\StoreContents\Infrastructure\AnnouncementEnricher;
use Plugin\StoreContents\Infrastructure\BannerForm;
use Plugin\StoreContents\Infrastructure\BrandBannerEnricher;
use Plugin\StoreContents\Infrastructure\CatalogBannerView;
use Plugin\StoreContents\Infrastructure\CategoryBannerEnricher;
use Plugin\StoreContents\Infrastructure\CollectionBannerEnricher;
use Plugin\StoreContents\Infrastructure\ExtraContent;
use Plugin\StoreContents\Infrastructure\Markdown;
use Plugin\StoreContents\Infrastructure\ProductExtrasEnricher;
use Plugin\StoreContents\Infrastructure\StoreContentImageSizes;
use Plugin\StoreContents\Persistence\Banner;
use Plugin\StoreContents\Persistence\ProductExtra;

/**
 * Nội dung bổ sung cửa hàng (docs/05-plugin/specs/store-content.md, trước trong vani.cms 1.5): thanh thông báo nhiều
 * dòng, hộp ưu đãi và điểm nổi bật ở trang sản phẩm, banner đầu trang tất cả danh mục / danh mục / thương hiệu / bộ sưu tập. Dữ liệu ở
 * bảng plg_store_contents_* (ADR-027).
 */
final class StoreContentsServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.store-contents';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function register(): void
    {
        $this->app->singleton(Markdown::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole() && ! $this->app->isProduction()) {
            $this->contribute(DemoContent::TAG, StoreContentsDemoContent::class);
        }
        // Dữ liệu hiện trên storefront: vô hiệu hoá theo thực thể, không xoá toàn bộ cache (ADR-051).
        $this->pageCacheModels([ProductExtra::class], fn (ProductExtra $extra): array => [self::ID.':product:'.$extra->product_id]);
        $this->pageCacheModels([Banner::class], fn (Banner $banner): array => [
            self::ID.':banner:'.$banner->subject_type.':'.$banner->subject_id,
            self::ID.':banner:'.$banner->subject_type.':'.($banner->getRawOriginal('subject_id') ?? $banner->subject_id),
        ]);

        $this->translations($this->pluginPath('Resources/lang'), 'vani-store-contents');
        $this->permissions(['store_contents.view' => 'vani-store-contents::texts.service_provider.view_store_content', 'store_contents.manage' => 'vani-store-contents::texts.service_provider.write_publish_delete_store_content'], [PermissionRegistry::PRESET_CONTENT]);

        $this->storefrontViews($this->pluginPath('Resources/views'), 'vani-store-contents');

        $content = fn (): ExtraContent => $this->app->make(ExtraContent::class);
        $this->settings($this->extraContentSettings(), [PermissionRegistry::PRESET_CONTENT]);
        $this->contribute(StorefrontEnricher::TAG, AnnouncementEnricher::class);
        $this->contribute(StorefrontEnricher::TAG, ProductExtrasEnricher::class);
        $this->contribute(StorefrontEnricher::TAG, CategoryBannerEnricher::class);
        $this->contribute(StorefrontEnricher::TAG, BrandBannerEnricher::class);
        $this->contribute(StorefrontEnricher::TAG, CollectionBannerEnricher::class);
        $this->contribute(ImageSizeProvider::TAG, StoreContentImageSizes::class);

        $this->onSlot('vani.storefront.layout.body_start', fn (): ?SlotView => ($announcement = $content()->announcement(app()->getLocale())) === null
            ? null
            : new SlotView('vani-store-contents::announcement', [
                'announcement' => $announcement,
                'product' => trim(($announcement['bg'] ? "background-color:{$announcement['bg']};" : '').($announcement['fg'] ? "color:{$announcement['fg']};" : '')),
                'scriptSrc' => (count($announcement['lines']) > 1 || $announcement['until'] !== null) ? $this->asset('announcement.js') : '',
            ]));
        $this->onSlot('vani.storefront.pdp.after_title', fn (array $product): ?SlotView => ($product['extensions'][self::ID]['highlights'] ?? []) === []
            ? null
            : new SlotView('vani-store-contents::highlights', ['highlights' => $product['extensions'][self::ID]['highlights']]));
        foreach (array_keys(ExtraContent::POSITIONS) as $position) {
            $this->onSlot("vani.storefront.pdp.{$position}", fn (array $product): ?SlotView => $content()->promoPosition() === $position && ($html = $product['extensions'][self::ID]['promo_box'] ?? null) !== null
                ? new SlotView('vani-store-contents::promo-box', ['html' => $html])
                : null);
        }
        $this->onSlot('vani.storefront.plp.before_listing', function (array $context) use ($content): ?SlotView {
            $type = $context['type'] ?? null;
            if (! in_array($type, CatalogBannerView::LISTING_TYPES, true)) {
                return null;
            }
            $subject = $context[$type] ?? null;
            if (! is_array($subject) || ! isset($subject['id'])) {
                return null;
            }
            $banner = $content()->banner($type, (int) $subject['id'], app()->getLocale());

            return $banner === null ? null : new SlotView('vani-store-contents::banner', ['banner' => $banner]);
        });
        // Banner đầu trang có h1 — thay phần đầu mặc định của theme: trang tất cả danh mục / bộ sưu tập / thương hiệu;
        // danh mục / thương hiệu / bộ sưu tập.
        $this->onSlot('vani.storefront.categories.header', fn (): SlotView => CatalogBannerView::categories());
        $this->onSlot('vani.storefront.collections.header', fn (): SlotView => CatalogBannerView::collections());
        $this->onSlot('vani.storefront.brands.header', fn (): SlotView => CatalogBannerView::brands());
        $this->onSlot('vani.storefront.plp.header', function (array $context): ?SlotView {
            $type = $context['type'] ?? null;
            $page = in_array($type, CatalogBannerView::LISTING_TYPES, true) ? ($context[$type] ?? null) : null;

            return is_array($page) && isset($page['name']) ? CatalogBannerView::listing($type, $page) : null;
        });

        // Form sản phẩm: điểm nổi bật theo ngôn ngữ (mỗi dòng một ý) + ẩn hộp ưu đãi.
        $fields = fn (): array => [
            ...array_map(fn (string $locale): FieldDefinition => FieldDefinition::text(ExtraContent::highlightKey($locale), __('vani-store-contents::texts.service_provider.highlights_locale', ['locale' => $locale]), help: __('vani-store-contents::texts.service_provider.one_point_per_line_most').ExtraContent::MAX_HIGHLIGHTS.__('vani-store-contents::texts.service_provider.shown_below_product_name'), max: 2000), StoreLocale::supported()),
            FieldDefinition::bool('hide_promo_box', __('vani-store-contents::texts.service_provider.hide_shared_offer_box_product')),
        ];
        $this->adminFormSection('product', 'extras', 'vani-store-contents::texts.service_provider.extra_content', $fields,
            load: fn (int $id): array => $content()->productForm($id),
            save: fn (int $id, array $values) => $content()->saveProduct($id, $values),
            order: 400,
        );

        // Form danh mục / thương hiệu / bộ sưu tập: banner đầu trang.
        foreach (CatalogBannerView::LISTING_TYPES as $type) {
            $bannerForm = fn (): BannerForm => new BannerForm($type, $this->app->make(ExtraContent::class));
            $this->adminFormSection($type, BannerForm::KEY, 'vani-store-contents::admin.banners_index.banners', fn (): array => $bannerForm()->fields(),
                load: fn (int $id): array => $bannerForm()->load($id),
                save: fn (int $id, array $values) => $bannerForm()->save($id, $values),
                permission: 'store_contents.manage',
            );
        }

        $this->adminMenu('store-contents', 'vani-store-contents::texts.service_provider.store_contents', 'admin.plugins.vani-store-contents.banners.index', 'store_contents.view', 620, 'content');
        $this->adminRoutes($this->pluginPath('Http/routes/admin.php'));
        $this->adminPages('StoreContents', $this->pluginPath('Resources/js/Pages'));
    }

    /**
     * Cấu hình thanh thông báo và hộp ưu đãi (đặc tả store-content.md §5).
     *
     * @return list<array<string, mixed>>
     */
    private function extraContentSettings(): array
    {
        $time = ['regex:/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/'];
        $color = ['regex:/^#[0-9a-fA-F]{6}$/'];
        $definitions = [
            ['key' => 'announcement_enabled', 'label' => 'vani-store-contents::texts.service_provider.enable_announcement_bar', 'type' => 'bool', 'default' => false,
                'help' => 'vani-store-contents::texts.service_provider.multiple_lines_rotating_automatically_when'],
            ['key' => 'announcement_bg', 'label' => 'vani-store-contents::texts.service_provider.announcement_bar_background_colour', 'help' => 'vani-store-contents::texts.service_provider.format_rrggbb_empty_theme_s', 'rules' => $color],
            ['key' => 'announcement_fg', 'label' => 'vani-store-contents::texts.service_provider.announcement_bar_text_colour', 'help' => 'vani-store-contents::texts.service_provider.format_rrggbb_empty_white', 'rules' => $color],
            ['key' => 'announcement_pause_ms', 'label' => 'vani-store-contents::texts.service_provider.time_each_line_shown_ms', 'type' => 'int', 'default' => 3000, 'rules' => ['min:1000', 'max:15000']],
            ['key' => 'announcement_fade_ms', 'label' => 'vani-store-contents::texts.service_provider.line_transition_time_ms_0', 'type' => 'int', 'default' => 500, 'rules' => ['min:0', 'max:2000']],
            ['key' => 'announcement_from', 'label' => 'vani-store-contents::texts.service_provider.show_from_store_time', 'help' => 'vani-store-contents::texts.service_provider.format_2026_11_20_0800', 'rules' => $time],
            ['key' => 'announcement_to', 'label' => 'vani-store-contents::texts.service_provider.show_until_store_time', 'help' => 'vani-store-contents::texts.service_provider.format_2026_11_30_2359', 'rules' => $time],
            ['key' => 'promo_box_enabled', 'label' => 'vani-store-contents::texts.service_provider.enable_offer_box_product_pages', 'type' => 'bool', 'default' => false, 'help' => 'vani-store-contents::texts.service_provider.one_shared_content_every_product'],
            ['key' => 'promo_box_position', 'label' => 'vani-store-contents::texts.service_provider.offer_box_position', 'type' => 'select', 'default' => 'after_add_to_cart', 'options' => ExtraContent::POSITIONS],
        ];
        foreach (StoreLocale::supported() as $locale) {
            $definitions[] = ['key' => "announcement_lines.{$locale}", 'label' => 'vani-store-contents::texts.service_provider.announcement_lines_locale', 'type' => 'text',
                'help' => 'vani-store-contents::texts.service_provider.one_announcement_per_line_single'];
            $definitions[] = ['key' => "promo_box_markdown.{$locale}", 'label' => 'vani-store-contents::texts.service_provider.offer_box_content_locale_markdown', 'type' => 'rich_text'];
        }

        return $definitions;
    }
}
