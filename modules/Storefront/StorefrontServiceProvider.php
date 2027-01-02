<?php

declare(strict_types=1);

namespace Modules\Storefront;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\View as ViewInstance;
use Modules\Extension\Contracts\Extensions;
use Modules\Identity\Contracts\AdminNavigation;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Notification\Contracts\MailLayout;
use Modules\Shared\Contracts\CacheGroups;
use Modules\Shared\Contracts\Data\CacheGroup;
use Modules\Shared\Contracts\Data\SettingDefinition;
use Modules\Shared\Contracts\Data\SettingGroup;
use Modules\Shared\Contracts\PageCacheInvalidator;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Events\PageCacheTagsInvalidated;
use Modules\Shared\Events\SettingChanged;
use Modules\Shared\Http\RateLimits;
use Modules\Shared\Http\StorefrontRouteMiddleware;
use Modules\Shared\Support\InstalledLocales;
use Modules\Shared\Support\ModuleServiceProvider;
use Modules\Shared\Support\StorefrontOrigin;
use Modules\Storefront\Application\Builder\BuilderEngine;
use Modules\Storefront\Application\Headless\DeliverCacheInvalidation;
use Modules\Storefront\Application\Links\BrandLinkType;
use Modules\Storefront\Application\Links\CategoryLinkType;
use Modules\Storefront\Application\Links\CollectionLinkType;
use Modules\Storefront\Application\Links\LinkRegistry;
use Modules\Storefront\Application\Links\ProductLinkType;
use Modules\Storefront\Application\Links\RouteLinkType;
use Modules\Storefront\Application\Links\UrlLinkType;
use Modules\Storefront\Application\Mail\MailTheme;
use Modules\Storefront\Application\Menus\MenuLinkReader;
use Modules\Storefront\Application\NativeCart;
use Modules\Storefront\Application\NativeCustomerSignIn;
use Modules\Storefront\Application\PageCache\PageCacheStore;
use Modules\Storefront\Application\PageCache\PageKind;
use Modules\Storefront\Application\PageCache\SharedPageDataCache;
use Modules\Storefront\Application\PopularSearches;
use Modules\Storefront\Application\PriceVisibility;
use Modules\Storefront\Application\ProductCardBatch;
use Modules\Storefront\Application\ProductViews;
use Modules\Storefront\Application\Seo\Breadcrumbs;
use Modules\Storefront\Application\Seo\PageAlternates;
use Modules\Storefront\Application\Seo\SitemapFilesCache;
use Modules\Storefront\Application\Seo\StoreShare;
use Modules\Storefront\Application\StoreProfile;
use Modules\Storefront\Application\Theme\Theme;
use Modules\Storefront\Application\Theme\Themes;
use Modules\Storefront\Application\Theme\ThemeTranslationLoader;
use Modules\Storefront\Console\PageCacheTagsCommand;
use Modules\Storefront\Contracts\CurrentCart;
use Modules\Storefront\Contracts\CustomerProductPrices;
use Modules\Storefront\Contracts\CustomerSignIn;
use Modules\Storefront\Contracts\LinkResolver;
use Modules\Storefront\Contracts\LinkType;
use Modules\Storefront\Contracts\MenuLinks;
use Modules\Storefront\Contracts\PageSeo;
use Modules\Storefront\Contracts\ProductCards;
use Modules\Storefront\Contracts\SharedPageData;
use Modules\Storefront\Http\Controllers\Admin\CartLinkController;
use Modules\Storefront\Http\LocalizedPaths;
use Modules\Storefront\Http\Middleware\PublicApiCache;
use Modules\Storefront\Http\Middleware\PublicPageCache;
use Modules\Storefront\Http\Middleware\ReadOnlyStorefrontRequest;
use Modules\Storefront\Http\Middleware\RejectCrossSiteRequests;
use Modules\Storefront\Http\Middleware\RequireCheckoutSignIn;
use Modules\Storefront\Http\Middleware\RequireVisiblePrices;
use Modules\Storefront\Http\Middleware\StorefrontMaintenance;
use Modules\Storefront\Http\Middleware\UseActiveTheme;
use Modules\Storefront\Listeners\ApplyMailTheme;
use Modules\Storefront\Listeners\InvalidatePageCacheOnSettingChange;
use Modules\Storefront\View\Composers\AccountMenuComposer;
use Modules\Storefront\View\Composers\ImageComposer;
use Modules\Storefront\View\Composers\LayoutComposer;
use Modules\Storefront\View\Composers\ListingComposer;
use Modules\Storefront\View\Composers\NotificationComposer;
use Modules\Storefront\View\Composers\ProductFrameComposer;

/**
 * Tầng ghép cho storefront (Storefront API và native storefront): không có bảng riêng,
 * chỉ gọi contract của các module Core. Xem docs/14-storefront/storefront.md.
 */
final class StorefrontServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Storefront';
    }

    public function register(): void
    {
        $this->app->scoped(BuilderEngine::class);
        $this->app->scoped(ProductCardBatch::class);
        // Một instance mỗi request: thế hệ cache đọc một lần cho cả lượt render.
        $this->app->scoped(PageCacheStore::class);
        $this->app->scoped(SharedPageData::class, SharedPageDataCache::class);
        $this->app->singleton(StorefrontRouteMiddleware::class, fn (): StorefrontRouteMiddleware => new StorefrontRouteMiddleware(
            api: ['api', 'vani.first-party-session', 'throttle:storefront-api', 'vani.storefront-context', 'vani.maintenance'],
            page: ['web', 'vani.storefront-context:{locale}', 'vani.customer-session', 'vani.theme', 'vani.maintenance'],
            cacheable: ['vani.page-cache'],
            account: ['web', 'vani.storefront-context:{locale}', 'vani.customer-session:required', 'vani.theme', 'vani.maintenance'],
            sessionless: PublicPageCache::SESSIONLESS,
            readOnly: ['vani.read-only'],
        ));
        $this->app->bind(ProductCards::class, ProductViews::class);
        $this->app->bind(CustomerProductPrices::class, ProductViews::class);
        $this->app->bind(CustomerSignIn::class, NativeCustomerSignIn::class);
        $this->app->bind(CurrentCart::class, NativeCart::class);
        // Ghi nhớ phân giải link/menu trong request hiện tại, không giữ qua request (kể cả Octane) để slug mới có hiệu lực ngay.
        $this->app->scoped(LinkResolver::class, LinkRegistry::class);
        $this->app->bind(MenuLinks::class, MenuLinkReader::class);
        $this->app->bind(MailLayout::class, MailTheme::class);
        $this->app->bind(PageSeo::class, PageAlternates::class);
        // Scoped vì giữ `Settings` (cũng scoped): singleton làm worker dùng mãi theme và màu của job đầu tiên.
        $this->app->scoped(Themes::class, fn (Application $app): Themes => new Themes(
            (string) config('vanishop.storefront.themes_path'),
            $app->make(Settings::class),
            Themes::BASE,
        ));
        // Chuỗi dịch `theme::` theo chuỗi theme cha → con (ADR-049).
        $this->app->extend('translation.loader', fn (Loader $loader, Application $app): ThemeTranslationLoader => new ThemeTranslationLoader(
            $loader,
            fn (): array => array_map(fn (Theme $theme): string => "{$theme->path}/lang", array_reverse($app->make(Themes::class)->chain())),
        ));
    }

    public function boot(Router $router, PermissionRegistry $permissions, AdminNavigation $navigation): void
    {
        $this->app->make(Extensions::class)->tag([CategoryLinkType::class, CollectionLinkType::class, BrandLinkType::class, ProductLinkType::class, RouteLinkType::class, UrlLinkType::class], LinkType::TAG);
        $permissions->register('storefront.manage', 'storefront::texts.storefront_service_provider.edit_storefront_design_home_page', [PermissionRegistry::PRESET_CONTENT]);
        $permissions->register(CartLinkController::PERMISSION, 'storefront::texts.storefront_service_provider.create_cart_links', [PermissionRegistry::PRESET_ORDER_OPS, PermissionRegistry::PRESET_MARKETING]);
        $navigation->group('content', 'storefront::texts.storefront_service_provider.content_design', 590);
        $navigation->add('storefront', 'storefront::texts.storefront_service_provider.storefront_design', 'admin.storefront.home', 'storefront.manage', 600, group: 'content');
        $navigation->add('cart-links', 'storefront::texts.storefront_service_provider.cart_links', 'admin.storefront.cart-links.index', CartLinkController::PERMISSION, 30, group: 'customers');
        $navigation->tab('storefront', 'builder', 'storefront::texts.tabs.storefront_builder', 'admin.storefront.builder.edit', 'storefront.manage', 10, routes: ['admin.storefront.builder.*', 'admin.storefront.home']);
        $navigation->tab('storefront', 'menus', 'storefront::texts.tabs.storefront_menus', 'admin.storefront.menus.edit', 'storefront.manage', 20, routes: ['admin.storefront.menus.*']);
        $navigation->tab('storefront', 'theme-settings', 'storefront::texts.tabs.storefront_theme_settings', 'admin.storefront.theme-settings.edit', 'storefront.manage', 30, routes: ['admin.storefront.theme-settings.*']);

        $router->aliasMiddleware('vani.theme', UseActiveTheme::class);
        $router->aliasMiddleware('vani.page-cache', PublicPageCache::class);
        $router->aliasMiddleware('vani.api-cache', PublicApiCache::class);
        $router->aliasMiddleware('vani.read-only', ReadOnlyStorefrontRequest::class);
        // Route POST miễn kiểm token CSRF: chặn thêm request từ site khác (Fetch Metadata / Origin).
        $router->aliasMiddleware('vani.same-origin', RejectCrossSiteRequests::class);
        // Thêm vào giỏ từ trang đã cache CDN (không có token CSRF trong HTML, storefront §5), mọi ngôn ngữ. An toàn: cookie
        // phiên SameSite=Lax nên form chéo trang không mang phiên theo — không đụng được giỏ của nạn nhân.
        // Beacon lượt xem PDP (§3.5-2) và từ khoá tìm kiếm: navigator.sendBeacon không gửi được header CSRF.
        PreventRequestForgery::except(['api/storefront/v1/products/views', 'api/storefront/v1/search/terms']);
        PreventRequestForgery::except(array_map(
            fn (string $locale): string => trim(LocalizedPaths::prefix($locale).'/'.LocalizedPaths::path('cart', $locale), '/'),
            InstalledLocales::codes(),
        ));
        $router->aliasMiddleware('vani.maintenance', StorefrontMaintenance::class);
        $router->aliasMiddleware('vani.prices-visible', RequireVisiblePrices::class);
        $router->aliasMiddleware('vani.checkout-sign-in', RequireCheckoutSignIn::class);
        // Dữ liệu dựng sẵn cho theme — template chỉ in ra (layout, danh sách, ảnh, khung ảnh sản phẩm, thông báo, menu tài khoản).
        // Trang lỗi của địa chỉ lạ dựng ngoài nhóm `web`, không qua ShareErrorsFromSession: `@error` trong theme và plugin vẫn cần `$errors`.
        View::share('errors', new ViewErrorBag);
        View::composer('theme::layouts.app', LayoutComposer::class);
        View::composer('theme::partials.listing', ListingComposer::class);
        View::composer('theme::partials.image', ImageComposer::class);
        View::composer(['theme::partials.product-card', 'theme::partials.mini-cart', 'theme::partials.cart-page', 'theme::pages.cart-link'], ProductFrameComposer::class);
        View::composer('theme::partials.notification', NotificationComposer::class);
        View::composer('theme::pages.search', fn (ViewInstance $view) => $view->with('popularSearches', $this->app->make(StoreProfile::class)->popularSearches()));
        // Breadcrumb dựng sẵn (Trang chủ, link có kiểu, JSON-LD) — partial chỉ hiển thị `$breadcrumb`.
        View::composer('theme::partials.breadcrumb', fn (ViewInstance $view) => $view->with('breadcrumb', $this->app->make(Breadcrumbs::class)->trail((array) ($view->getData()['crumbs'] ?? []))));
        View::composer('theme::partials.account-menu', AccountMenuComposer::class);
        Blade::componentNamespace('Modules\\Storefront\\View\\Components', 'vani');
        Blade::anonymousComponentPath(__DIR__.'/resources/views/components', 'vani');
        // Component giao diện của theme: `<x-theme::button>` → view `theme::components.button` — đi theo chuỗi theme (con → cha
        // → base) như mọi view `theme::`, nên theme con override được từng component.
        Blade::anonymousComponentNamespace('theme::components', 'theme');

        // Trang lỗi HTTP (resources/views/errors/*.blade.php) render TRƯỚC khi middleware `vani.theme` (UseActiveTheme) chạy —
        // vd. 404/405 do router ném trước khi route khớp. Đăng ký sẵn namespace view `theme::` (theme base) ở boot để
        // `@extends('theme::layouts.app')` trong trang lỗi luôn tìm được view.
        $this->registerThemeViewNamespaces();

        $settings = $this->app->make(Settings::class);
        $settings->define(new SettingDefinition(
            'core', StorefrontOrigin::MODE_SETTING, 'storefront::texts.external_storefront.mode', 'select',
            config('vanishop.storefront.mode'),
            options: [
                StorefrontOrigin::NATIVE => 'storefront::texts.external_storefront.native',
                StorefrontOrigin::HEADLESS => 'storefront::texts.external_storefront.headless',
            ],
            help: 'storefront::texts.external_storefront.mode_help',
            group: SettingGroup::Appearance,
        ));
        $settings->define(new SettingDefinition(
            'core', StorefrontOrigin::URL_SETTING, 'storefront::texts.external_storefront.url',
            default: config('vanishop.storefront.url'),
            help: 'storefront::texts.external_storefront.url_help',
            group: SettingGroup::Appearance,
        ));
        $settings->define(new SettingDefinition(
            'core', StorefrontOrigin::KEYS_SETTING, 'storefront::texts.external_storefront.keys', 'secret',
            help: 'storefront::texts.external_storefront.keys_help',
            rules: ['regex:/^[0-9a-fA-F]{64}$/D'],
            group: SettingGroup::Appearance,
        ));
        $settings->define(new SettingDefinition(
            'core', 'theme', 'storefront::texts.storefront_service_provider.storefront_theme', 'select', Themes::BASE,
            options: array_map(fn (Theme $theme): string => $theme->label, $this->app->make(Themes::class)->all()),
            help: 'storefront::texts.storefront_service_provider.store_s_active_theme_custom',
            group: SettingGroup::Appearance,
        ));
        $settings->define(new SettingDefinition(
            'core', 'theme.tokens', 'storefront::texts.storefront_service_provider.design_tokens_json', 'text',
            help: 'storefront::texts.storefront_service_provider.override_theme_s_tokens_color',
            group: SettingGroup::Appearance,
        ));
        $settings->define(new SettingDefinition(
            'core', 'storefront.maintenance', 'storefront::texts.storefront_service_provider.store_maintenance', 'bool', false,
            help: 'storefront::texts.storefront_service_provider.storefront_storefront_api_return_503',
            group: SettingGroup::Store,
        ));
        $settings->define(new SettingDefinition(
            'core', 'storefront.maintenance_message', 'storefront::texts.storefront_service_provider.maintenance_message', 'text',
            help: 'storefront::texts.storefront_service_provider.maintenance_page_text_leave_empty',
            rules: ['max:1000'],
            group: SettingGroup::Store,
        ));
        $settings->define(new SettingDefinition(
            'core', PriceVisibility::SETTING, 'storefront::texts.storefront_service_provider.show_prices', 'select', PriceVisibility::PUBLIC,
            options: [PriceVisibility::PUBLIC => 'storefront::texts.storefront_service_provider.everyone', PriceVisibility::MEMBERS => 'storefront::texts.storefront_service_provider.signed_customers_only'],
            help: 'storefront::texts.storefront_service_provider.signed_customers_only_guests_see',
            group: SettingGroup::Store,
        ));

        $settings->define(new SettingDefinition(
            'core', 'storefront.per_page', 'storefront::texts.storefront_service_provider.products_per_page', 'int', 24,
            help: 'storefront::texts.storefront_service_provider.products_per_page_help',
            rules: ['integer', 'min:12', 'max:60'],
            group: SettingGroup::Store,
        ));
        $settings->define(new SettingDefinition(
            'core', StoreShare::DESCRIPTION_SETTING, 'storefront::texts.storefront_service_provider.store_description_google_link_sharing', 'text',
            help: 'storefront::texts.storefront_service_provider.shown_under_store_name_google',
            rules: ['max:300'],
            group: SettingGroup::Seo,
        ));
        $settings->define(new SettingDefinition(
            'core', StoreShare::IMAGE_SETTING, 'storefront::texts.storefront_service_provider.link_sharing_image', 'media',
            help: 'storefront::texts.storefront_service_provider.facebook_zalo_image_shown_when',
            // Ảnh không còn trong thư viện → bỏ qua (StoreShare trả null), không cần kiểm bảng của Catalog ở đây.
            rules: ['min:1'],
            group: SettingGroup::Seo,
        ));
        $settings->define(new SettingDefinition(
            'core', PopularSearches::SETTING, 'storefront::texts.storefront_service_provider.featured_search_keywords', 'text',
            help: 'storefront::texts.storefront_service_provider.one_keyword_per_line_most',
            rules: ['max:1000'],
            group: SettingGroup::Seo,
        ));

        // Tạo giỏ không cần đăng nhập → giới hạn riêng, chặt hơn, chống spam bảng carts.
        // Tra cứu đơn bằng số đơn + SĐT: chặn dò số điện thoại.
        RateLimiter::for('vani-order-track', fn (Request $request): Limit => RateLimits::perMinuteByIp($request, (int) config('vanishop.rate_limits.order_track', 10)));
        RateLimiter::for('vani-checkout', fn (Request $request): Limit => RateLimits::perMinuteByIp($request, (int) config('vanishop.rate_limits.checkout', 20)));
        RateLimiter::for('vani-voucher', fn (Request $request): Limit => RateLimits::perMinuteByIp($request, (int) config('vanishop.rate_limits.voucher', 10), 'voucher:'));
        RateLimiter::for('vani-cart-create', fn (Request $request): Limit => RateLimits::perMinuteByIp($request, (int) config('vanishop.rate_limits.cart_create', 30)));

        $this->loadStorefrontApiRoutes($this->modulePath('Http/routes/storefront-api.php'));
        $this->loadWebRoutes($this->modulePath('Http/routes/storefront-web.php'));
        $this->loadAdminRoutes($this->modulePath('Http/routes/admin-home.php'));
        $this->loadAdminSectionRoutes('storefront', $this->modulePath('Http/routes/admin-workspace.php'));
        Event::listen(MessageSending::class, ApplyMailTheme::class);
        $this->callAfterResolving(CacheGroups::class, function (CacheGroups $groups): void {
            foreach (PageKind::cases() as $kind) {
                $groups->define(new CacheGroup("pages.{$kind->value}", "storefront::texts.cache_groups.{$kind->value}.label", "storefront::texts.cache_groups.{$kind->value}.description", CacheGroup::PAGES,
                    fn () => $this->app->make(PageCacheInvalidator::class)->invalidateNow(...$kind->invalidates())));
            }
            $groups->define(new CacheGroup('pages.sitemap', 'storefront::texts.cache_groups.sitemap.label', 'storefront::texts.cache_groups.sitemap.description', CacheGroup::PAGES,
                fn () => $this->app->make(PageCacheInvalidator::class)->invalidateNow(PageCacheTags::SITEMAP)));
        });
        // Cache trang (ADR-051): cấu hình đổi → tag; tag đã xoá → sitemap, storefront headless.
        Event::listen(SettingChanged::class, InvalidatePageCacheOnSettingChange::class);
        Event::listen(PageCacheTagsInvalidated::class, function (PageCacheTagsInvalidated $event): void {
            if ($this->app->resolved(PageCacheStore::class)) {
                $this->app->make(PageCacheStore::class)->forgetGeneration();
            }
            if ($event->everything() || in_array(PageCacheTags::SITEMAP, $event->tags, true)) {
                $this->app->make(SitemapFilesCache::class)->forget();
            }

            if (DeliverCacheInvalidation::configured()) {
                // Next groups cache by resource, so a batch of SKU changes needs only one product tag.
                // Số tồn đổi mà nhãn còn hàng giữ nguyên (`stock:`) thì storefront ngoài không có gì để làm mới.
                $tags = $event->everything() ? [PageCacheTags::EVERYTHING] : array_values(array_unique(array_map(
                    fn (string $tag): string => preg_replace('/:[0-9]+$/D', ':*', $tag) ?? $tag,
                    array_filter($event->tags, fn (string $tag): bool => ! str_starts_with($tag, PageCacheTags::STOCK)),
                )));
                foreach (array_chunk($tags, 100) as $chunk) {
                    DeliverCacheInvalidation::dispatch($chunk)->afterCommit();
                }
            }
        });
        if ($this->app->runningInConsole()) {
            $this->commands([PageCacheTagsCommand::class]);
        }

        $this->bootModuleResources();
    }

    /**
     * Đăng ký namespace view `theme::` (theme base) ở boot — dùng cho trang lỗi HTTP render trước khi middleware `vani.theme`
     * chạy. Chỉ đọc theme base từ filesystem, không đọc setting `core.theme` (tránh truy vấn DB lúc boot/test); middleware vẫn
     * thay bằng chuỗi đầy đủ (active → cha → base) cho request thường.
     */
    private function registerThemeViewNamespaces(): void
    {
        $base = $this->app->make(Themes::class)->all()[Themes::BASE] ?? null;
        if ($base === null) {
            return;
        }
        View::replaceNamespace('theme', [$base->viewsPath()]);
        View::share('themeTokens', $base->tokens);
    }
}
