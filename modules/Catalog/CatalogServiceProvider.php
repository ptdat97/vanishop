<?php

declare(strict_types=1);

namespace Modules\Catalog;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;
use Modules\Catalog\Application\Categories\CategoryTreeQuery;
use Modules\Catalog\Application\Collections\EloquentCollectionDirectory;
use Modules\Catalog\Application\Collections\EloquentCollectionPages;
use Modules\Catalog\Application\EloquentCatalogLookup;
use Modules\Catalog\Application\EloquentCategoryDirectory;
use Modules\Catalog\Application\Media\ContentImageSources;
use Modules\Catalog\Application\Media\EloquentMediaDirectory;
use Modules\Catalog\Application\Media\EloquentMediaUrls;
use Modules\Catalog\Application\Media\ImageCache;
use Modules\Catalog\Application\Media\ImageSizes;
use Modules\Catalog\Application\Media\LibraryMediaUploads;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Application\Media\MediaModels;
use Modules\Catalog\Application\Products\EloquentCustomsDirectory;
use Modules\Catalog\Application\Products\EloquentProductLinks;
use Modules\Catalog\Application\Products\EloquentVariantComponents;
use Modules\Catalog\Application\Products\EloquentVariantDirectory;
use Modules\Catalog\Application\Products\ListingPublicationSchedule;
use Modules\Catalog\Application\Products\ProductAdminSearch;
use Modules\Catalog\Application\Products\ProductIdentifiers;
use Modules\Catalog\Application\Products\ProductLinkService;
use Modules\Catalog\Application\Products\ProductListPrices;
use Modules\Catalog\Application\Products\ProductViewBeacon;
use Modules\Catalog\Application\Products\StorefrontProductQuery;
use Modules\Catalog\Application\Search\ListingCacheVersion;
use Modules\Catalog\Application\Search\ProductListingProjector;
use Modules\Catalog\Application\Search\SearchTermBeacon;
use Modules\Catalog\Application\StorefrontCatalog;
use Modules\Catalog\Console\MediaCacheCommand;
use Modules\Catalog\Console\RebuildListingCommand;
use Modules\Catalog\Console\RefreshCollectionsCommand;
use Modules\Catalog\Console\SearchIndexCommand;
use Modules\Catalog\Contracts\CatalogLookup;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\CategoryDirectory;
use Modules\Catalog\Contracts\CollectionDirectory;
use Modules\Catalog\Contracts\CollectionPages;
use Modules\Catalog\Contracts\ContentImages;
use Modules\Catalog\Contracts\CustomsDirectory;
use Modules\Catalog\Contracts\Data\DefaultWeight;
use Modules\Catalog\Contracts\ImageFormat;
use Modules\Catalog\Contracts\ListingAvailability;
use Modules\Catalog\Contracts\ListPrices;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Catalog\Contracts\MediaUploads;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Catalog\Contracts\ProductLinks;
use Modules\Catalog\Contracts\ProductViewRecorder;
use Modules\Catalog\Contracts\PublicationSchedule;
use Modules\Catalog\Contracts\SearchTermRecorder;
use Modules\Catalog\Contracts\VariantComponents;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Catalog\Contracts\VariantUsage;
use Modules\Catalog\Contracts\VideoDriver;
use Modules\Catalog\Events\ProductArchived;
use Modules\Catalog\Events\ProductListingProjected;
use Modules\Catalog\Events\ProductUpdated;
use Modules\Catalog\Listeners\DeclareSettingMedia;
use Modules\Catalog\Listeners\QueuePageCacheInvalidation;
use Modules\Catalog\Persistence\Models\Attribute;
use Modules\Catalog\Persistence\Models\AttributeTranslation;
use Modules\Catalog\Persistence\Models\AttributeValue;
use Modules\Catalog\Persistence\Models\AttributeValueTranslation;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\CategoryTranslation;
use Modules\Catalog\Persistence\Models\LinkType;
use Modules\Catalog\Persistence\Models\LinkTypeTranslation;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Persistence\Models\OptionType;
use Modules\Catalog\Persistence\Models\OptionTypeTranslation;
use Modules\Catalog\Persistence\Models\OptionValue;
use Modules\Catalog\Persistence\Models\OptionValueTranslation;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Catalog\Persistence\Models\ProductCollectionTranslation;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Extension\Contracts\AdminScreen;
use Modules\Extension\Contracts\AdminSearchProvider;
use Modules\Extension\Contracts\Extensions;
use Modules\Identity\Contracts\AdminNavigation;
use Modules\Identity\Contracts\AuditSubjects;
use Modules\Identity\Contracts\Data\AuditSubject;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Inventory\Events\AvailabilityChanged;
use Modules\Pricing\Events\PriceChanged;
use Modules\Shared\Contracts\CacheGroups;
use Modules\Shared\Contracts\Data\CacheGroup;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Contracts\Data\SettingDefinition;
use Modules\Shared\Contracts\Data\SettingGroup;
use Modules\Shared\Contracts\OperationTasks;
use Modules\Shared\Contracts\PageCacheInvalidator;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Events\SettingChanged;
use Modules\Shared\Support\ModuleServiceProvider;

final class CatalogServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Catalog';
    }

    public function register(): void
    {
        $this->app->bind(ContentImages::class, ContentImageSources::class);
        $this->app->bind(MediaLibrary::class, fn (Application $app): MediaLibrary => new MediaLibrary((string) config('vanishop.media.disk', 'public'), $app->make(ImageCache::class)));
        $this->app->scoped(ImageSizes::class);
        $this->app->scoped(ImageCache::class, fn (Application $app): ImageCache => new ImageCache(
            // strip: mọi bản trong cache bỏ EXIF/GPS (giữ hồ sơ màu ICC).
            ImageManager::usingDriver(extension_loaded('imagick') ? ImagickDriver::class : GdDriver::class, strip: true),
            $app->make(Extensions::class),
            $app->make(ImageSizes::class),
            rtrim((string) config('vanishop.media.cache.path'), '/'),
        ));

        $this->app->bind(CatalogReader::class, StorefrontCatalog::class);
        $this->app->bind(PublicationSchedule::class, ListingPublicationSchedule::class);
        $this->app->scoped(StorefrontProductQuery::class);
        $this->app->scoped(ProductLinkService::class);
        $this->app->scoped(CategoryTreeQuery::class);
        $this->app->scoped(MediaModels::class);
        // Màn hình Admin của module mở cho plugin thêm form/cột/lọc/thao tác/tab (ADR-030).
        $this->app->make(AdminScreen::class)->declareResource('product');
        $this->app->make(AdminScreen::class)->declareResource('category');
        $this->app->make(AdminScreen::class)->declareResource('brand');
        $this->app->make(AdminScreen::class)->declareResource('collection');
        // Bộ lọc phụ của SkuPicker (EP v3 X1): plugin lọc SKU theo dữ liệu riêng (bộ sưu tập, nhãn…); id = variant id.
        $this->app->make(AdminScreen::class)->declareResource('variant');
        $this->app->bind(MediaDirectory::class, EloquentMediaDirectory::class);
        $this->app->bind(MediaUploads::class, LibraryMediaUploads::class);
        // Scoped: ghi nhớ ảnh đã tra trong một request (một trang tra cùng ảnh nhiều lần).
        $this->app->scoped(MediaUrls::class, EloquentMediaUrls::class);
        $this->app->bind(ProductViewRecorder::class, ProductViewBeacon::class);
        $this->app->bind(SearchTermRecorder::class, SearchTermBeacon::class);
        $this->app->bind(VariantDirectory::class, EloquentVariantDirectory::class);
        $this->app->bind(CustomsDirectory::class, EloquentCustomsDirectory::class);
        // Set bán một SKU (ADR-059): SKU đang là thành phần của set thì chỉ ngừng bán, không xoá.
        $this->app->bind(VariantComponents::class, EloquentVariantComponents::class);
        $this->app->make(Extensions::class)->tag([EloquentVariantComponents::class], VariantUsage::TAG);
        $this->app->bind(ListPrices::class, ProductListPrices::class);
        $this->app->bind(ListingAvailability::class, ProductListPrices::class);
        // Có trạng thái (deferring) — một instance cho cả request/job.
        $this->app->singleton(ProductListingProjector::class);
        $this->app->bind(CollectionDirectory::class, EloquentCollectionDirectory::class);
        $this->app->bind(CategoryDirectory::class, EloquentCategoryDirectory::class);
        $this->app->bind(ProductLinks::class, EloquentProductLinks::class);
        $this->app->bind(CollectionPages::class, EloquentCollectionPages::class);
        $this->app->scoped(CatalogLookup::class, EloquentCatalogLookup::class);
        // Định dạng ảnh thu nhỏ (WebP/AVIF…) là plugin (vani.media-webp); không có → giữ định dạng gốc.
        $this->app->make(Extensions::class)->kindContract('image_format', ImageFormat::TAG);
        // Nền tảng video sản phẩm là plugin; không có → không thêm được video.
        $this->app->make(Extensions::class)->kindContract('video', VideoDriver::TAG);
    }

    public function boot(PermissionRegistry $permissions, AdminNavigation $navigation): void
    {
        // Nhật ký thao tác: mã và link của đối tượng.
        $auditSubjects = $this->app->make(AuditSubjects::class);
        $auditSubjects->define(new AuditSubject('product', 'admin.catalog.products.edit', 'catalog.manage', fn () => Product::query(), 'product_code'));
        $auditSubjects->define(new AuditSubject('category', 'admin.catalog.categories.edit', 'catalog.manage', fn () => Category::query(), 'slug'));
        $auditSubjects->define(new AuditSubject('collection', 'admin.catalog.collections.edit', 'catalog.manage', fn () => ProductCollection::query(), 'slug'));
        $auditSubjects->define(new AuditSubject('brand', 'admin.catalog.brands.edit', 'catalog.manage', fn () => Brand::query(), 'code'));
        $auditSubjects->define(new AuditSubject('attribute', 'admin.catalog.attributes.edit', 'catalog.manage', fn () => Attribute::query(), 'code'));
        $this->app->make(Extensions::class)->tag([ProductAdminSearch::class], AdminSearchProvider::TAG);
        // Ảnh chọn ở cấu hình kiểu `media` là "đang dùng" trong Thư viện ảnh (backlog L22).
        Event::listen(SettingChanged::class, DeclareSettingMedia::class);
        // Cache trang (ADR-051): sản phẩm, giá, tồn đổi → xoá theo tag trong lô kế tiếp.
        Event::listen([ProductListingProjected::class, ProductUpdated::class, ProductArchived::class, PriceChanged::class, AvailabilityChanged::class], QueuePageCacheInvalidation::class);
        $this->invalidatePageCacheOnTaxonomyChange();
        // Ảnh đã nhớ trong request không còn đúng sau khi lưu/xoá (điểm lấy nét, poster, thay file).
        $forgetMedia = function (): void {
            if ($this->app->resolved(MediaModels::class)) {
                $this->app->make(MediaModels::class)->forget();
            }
        };
        Media::saved($forgetMedia);
        Media::deleted($forgetMedia);

        if ($this->app->runningInConsole()) {
            $this->commands([MediaCacheCommand::class, RebuildListingCommand::class, RefreshCollectionsCommand::class, SearchIndexCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('vani:catalog:refresh-collections')->dailyAt('03:20')->withoutOverlapping()->onOneServer();
            $schedule->command('vani:catalog:search-index --repair')->dailyAt('03:25')->withoutOverlapping()->onOneServer();
        });
        $this->callAfterResolving(CacheGroups::class, fn (CacheGroups $groups) => $groups->define(new CacheGroup(
            'catalog.listing', 'catalog::texts.cache_groups.listing.label', 'catalog::texts.cache_groups.listing.description', CacheGroup::DATA,
            function (): void {
                $this->app->make(ListingCacheVersion::class)->bump();
                $this->app->make(PageCacheInvalidator::class)->invalidateNow(PageCacheTags::CATALOG_TAXONOMY, PageCacheTags::CATALOG_LISTING);
            },
        )));
        $this->callAfterResolving(OperationTasks::class, function (OperationTasks $tasks): void {
            $tasks->define(new OperationTask('catalog.rebuild-listing', 'vani:catalog:rebuild-listing', 'catalog::texts.operations.rebuild_listing.label', 'catalog::texts.operations.rebuild_listing.description', OperationTask::CATALOG));
            $tasks->define(new OperationTask('catalog.refresh-collections', 'vani:catalog:refresh-collections', 'catalog::texts.operations.refresh_collections.label', 'catalog::texts.operations.refresh_collections.description', OperationTask::CATALOG, manualCommand: 'vani:catalog:refresh-collections --all'));
            $tasks->define(new OperationTask('catalog.search-index', 'vani:catalog:search-index --repair', 'catalog::texts.operations.search_index.label', 'catalog::texts.operations.search_index.description', OperationTask::CATALOG));
            $tasks->define(new OperationTask('media.warm', 'vani:media:cache --warm', 'catalog::texts.operations.warm_media.label', 'catalog::texts.operations.warm_media.description', OperationTask::CATALOG, unlimited: true));
        });

        // Không lưu tên class vào cột *_type (đổi namespace không làm hỏng dữ liệu).
        Relation::morphMap(['catalog.category' => Category::class, 'catalog.product' => Product::class, 'catalog.variant' => Variant::class, 'catalog.media' => Media::class]);

        $permissions->register('catalog.view', 'Xem catalog', [PermissionRegistry::PRESET_ORDER_OPS, PermissionRegistry::PRESET_MARKETING, PermissionRegistry::PRESET_CONTENT, PermissionRegistry::PRESET_ANALYST]);
        $permissions->register('catalog.manage', 'catalog::texts.catalog_service_provider.edit_catalogue_products_brands_categories', [PermissionRegistry::PRESET_CONTENT]);

        $permissions->register('media.view', 'catalog::texts.catalog_service_provider.view_choose_images_from_media', [PermissionRegistry::PRESET_MARKETING, PermissionRegistry::PRESET_CONTENT]);
        $permissions->register('media.manage', 'catalog::texts.catalog_service_provider.manage_media_library_upload_folders', [PermissionRegistry::PRESET_CONTENT]);

        $navigation->group('catalog', 'catalog::texts.catalog_service_provider.products', 95);
        $navigation->add('catalog', 'catalog::texts.tabs.catalog_products', 'admin.catalog.home', 'catalog.view', 100, group: 'catalog');
        $navigation->tab('catalog', 'products', 'catalog::texts.tabs.catalog_products', 'admin.catalog.products.index', 'catalog.view', 10);
        $navigation->tab('catalog', 'categories', 'catalog::texts.tabs.catalog_categories', 'admin.catalog.categories.index', 'catalog.view', 20);
        $navigation->tab('catalog', 'collections', 'catalog::texts.tabs.catalog_collections', 'admin.catalog.collections.index', 'catalog.view', 30);
        $navigation->tab('catalog', 'brands', 'catalog::texts.tabs.catalog_brands', 'admin.catalog.brands.index', 'catalog.view', 40);
        $navigation->tab('catalog', 'option-types', 'catalog::texts.tabs.catalog_option_types', 'admin.catalog.option-types.index', 'catalog.view', 50);
        $navigation->tab('catalog', 'attributes', 'catalog::texts.tabs.catalog_attributes', 'admin.catalog.attributes.index', 'catalog.view', 60);
        $navigation->tab('catalog', 'filters', 'catalog::texts.tabs.catalog_filters', 'admin.catalog.filters.index', 'catalog.view', 70);
        $navigation->tab('catalog', 'search', 'catalog::texts.tabs.catalog_search', 'admin.catalog.search.index', 'catalog.view', 75);
        $navigation->tab('catalog', 'link-types', 'catalog::texts.tabs.catalog_link_types', 'admin.catalog.link-types.index', 'catalog.view', 80);
        $navigation->add('media', 'catalog::texts.catalog_service_provider.media_library', 'admin.media.index', 'media.view', 610, group: 'content');
        $navigation->tab('media', 'library', 'catalog::texts.tabs.media_library', 'admin.media.index', 'media.view', 10);
        $navigation->tab('media', 'sizes', 'catalog::texts.tabs.media_sizes', 'admin.media.sizes.index', 'media.view', 20);

        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', DefaultWeight::SETTING, 'catalog::texts.catalog_service_provider.default_weight_gram', 'int', 300,
            help: 'catalog::texts.catalog_service_provider.default_weight_gram_help', rules: ['min:1', 'max:50000'], group: SettingGroup::Inventory,
        ));
        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', ProductIdentifiers::PREFIX_SETTING, 'catalog::texts.catalog_service_provider.product_code_prefix', 'string',
            help: 'catalog::texts.catalog_service_provider.product_code_prefix_help', rules: ['max:20', 'regex:/^[A-Za-z0-9._-]*$/'], group: SettingGroup::Store,
        ));
        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', ProductIdentifiers::DIGITS_SETTING, 'catalog::texts.catalog_service_provider.product_code_digits', 'int', 4,
            help: 'catalog::texts.catalog_service_provider.product_code_digits_help', rules: ['min:1', 'max:10'], group: SettingGroup::Store,
        ));

        if (! $this->app->routesAreCached()) {
            Route::group([], $this->modulePath('Http/routes/media-cache.php'));
        }
        $this->loadAdminRoutes($this->modulePath('Http/routes/admin-home.php'));
        $this->loadAdminSectionRoutes('catalog', $this->modulePath('Http/routes/admin-workspace.php'));
        $this->loadAdminSectionRoutes('media', $this->modulePath('Http/routes/admin-media.php'));
        $this->bootModuleResources();
    }

    /**
     * Danh mục, thương hiệu, bộ sưu tập, thuộc tính, tuỳ chọn, loại liên kết (kể cả bản dịch) hiện ở menu, thẻ, bộ lọc của
     * hầu hết trang → `catalog:taxonomy` (và tag của chính bản ghi) trong lô xoá kế tiếp.
     */
    private function invalidatePageCacheOnTaxonomyChange(): void
    {
        $own = [Category::class => 'category', Brand::class => 'brand', ProductCollection::class => 'collection'];
        $models = [
            ...array_keys($own), CategoryTranslation::class, ProductCollectionTranslation::class, Attribute::class, AttributeTranslation::class,
            AttributeValue::class, AttributeValueTranslation::class, OptionType::class, OptionTypeTranslation::class, OptionValue::class,
            OptionValueTranslation::class, LinkType::class, LinkTypeTranslation::class,
        ];
        foreach ($models as $model) {
            $invalidate = function (Model $record) use ($own): void {
                $prefix = $own[$record::class] ?? null;
                $this->app->make(PageCacheInvalidator::class)->invalidate(PageCacheTags::CATALOG_TAXONOMY, ...($prefix === null ? [] : [$prefix.':'.$record->getKey()]));
                // Cây danh mục đã nhớ trong request này không còn đúng.
                if ($this->app->resolved(CategoryTreeQuery::class)) {
                    $this->app->make(CategoryTreeQuery::class)->forget();
                }
            };
            $model::saved($invalidate);
            $model::deleted($invalidate);
        }
    }
}
