<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Catalog\Testing\ImageSizeProviderContract;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Testing\DemoContentContract;
use Modules\Extension\Testing\FakeDemoStore;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Testing\StorefrontEnricherContract;
use Plugin\StoreContents\Database\StoreContentsDemoContent;
use Plugin\StoreContents\Infrastructure\AnnouncementEnricher;
use Plugin\StoreContents\Infrastructure\BrandBannerEnricher;
use Plugin\StoreContents\Infrastructure\CategoryBannerEnricher;
use Plugin\StoreContents\Infrastructure\CollectionBannerEnricher;
use Plugin\StoreContents\Infrastructure\ExtraContent;
use Plugin\StoreContents\Infrastructure\ProductExtrasEnricher;
use Plugin\StoreContents\Infrastructure\StoreContentImageSizes;
use Plugin\StoreContents\Persistence\Banner;
use Plugin\StoreContents\StoreContentsServiceProvider;

require_once __DIR__.'/../../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

function scBannerMedia(string $name): Media
{
    $name = uniqid().'-'.$name;
    Storage::disk('public')->put("media/{$name}", 'x');

    return Media::query()->create(['disk' => 'public', 'path' => "media/{$name}", 'folder' => '', 'original_name' => $name, 'mime_type' => 'image/jpeg', 'size_bytes' => 1, 'width' => 1600, 'height' => 480, 'checksum' => hash('sha256', $name)]);
}

beforeEach(function () {
    Storage::fake('public');
    ['s' => $this->s] = C::store();
    $this->product = $this->s->product;
    $this->brand = $this->s->product->brand;
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(PluginManager::class)->install(StoreContentsServiceProvider::ID);
        app(PluginManager::class)->enable(StoreContentsServiceProvider::ID);
    });
    app()->register(StoreContentsServiceProvider::class);
    Cache::flush();
    $this->set = fn (array $values) => T::seed(function () use ($values) {
        foreach ($values as $key => $value) {
            app(Settings::class)->set(StoreContentsServiceProvider::ID, $key, $value);
        }
    });
    $this->pdp = fn (): string => $this->get('/san-pham/'.$this->product->slug)->assertOk()->getContent();
    $this->extension = fn () => $this->getJson('/api/storefront/v1/products/'.$this->product->slug)->assertOk()->json('data.extensions')[StoreContentsServiceProvider::ID] ?? null;
});

// R26: implementation của plugin chạy bộ contract test của Core.
StorefrontEnricherContract::define('vani.store-contents announcement', fn () => app(AnnouncementEnricher::class), items: function (): array {
    (test()->set)(['announcement_enabled' => true, 'announcement_lines.vi' => 'Miễn phí giao từ **500k**', 'announcement_bg' => '#111111', 'announcement_to' => '2099-01-01 00:00']);

    return [['id' => 'store']];
});
StorefrontEnricherContract::define('vani.store-contents product extras', fn () => app(ProductExtrasEnricher::class), items: function (): array {
    (test()->set)(['promo_box_enabled' => true, 'promo_box_markdown.vi' => 'Tặng **túi vải**']);
    T::seed(fn () => app(ExtraContent::class)->saveProduct(test()->product->id, [ExtraContent::highlightKey('vi') => 'Lụa tơ tằm']));

    return [['id' => test()->product->id], ['id' => test()->product->id + 1]];
});
$bannerItems = fn (string $subject): Closure => function () use ($subject): array {
    T::seed(fn () => app(ExtraContent::class)->saveBanner(null, $subject, 1, ['desktop_media_id' => scBannerMedia('mau.jpg')->id, 'content' => ['vi' => ['title' => 'Mẫu', 'markdown' => 'Nội dung', 'button_text' => 'Xem']], 'button_url' => '/khuyen-mai']));

    return [['id' => 1]];
};
StorefrontEnricherContract::define('vani.store-contents category banner', fn () => app(CategoryBannerEnricher::class), items: $bannerItems('category'));
StorefrontEnricherContract::define('vani.store-contents brand banner', fn () => app(BrandBannerEnricher::class), items: $bannerItems('brand'));
StorefrontEnricherContract::define('vani.store-contents collection banner', fn () => app(CollectionBannerEnricher::class), items: $bannerItems('collection'));
ImageSizeProviderContract::define('vani.store-contents', fn () => app(StoreContentImageSizes::class));

it('thanh thông báo: tắt → không hiện; bật → có HTML và Markdown an toàn, cùng dữ liệu trong GET /store (headless)', function () {
    ($this->set)(['announcement_lines.vi' => "Miễn phí giao từ **500k**\n[Xem ưu đãi](/khuyen-mai) <script>alert(1)</script>"]);
    $this->get('/')->assertOk()->assertDontSee('data-vani-store-contents-announcement', false);
    expect($this->getJson('/api/storefront/v1/store')->assertOk()->json('data.extensions'))->toBeNull();

    ($this->set)(['announcement_enabled' => true, 'announcement_bg' => '#111111']);
    $html = $this->get('/')->assertOk()->getContent();
    expect($html)->toContain('data-vani-store-contents-announcement')->toContain('background-color:#111111;')
        ->toContain('Miễn phí giao từ <strong>500k</strong>')->toContain('<a href="/khuyen-mai">Xem ưu đãi</a>')
        ->not->toContain('<script>alert(1)');

    $announcement = $this->getJson('/api/storefront/v1/store')->assertOk()->json('data.extensions')[StoreContentsServiceProvider::ID]['announcement'];
    expect($announcement)->toMatchArray(['pause_ms' => 3000, 'fade_ms' => 500, 'bg' => '#111111', 'fg' => null, 'until' => null])
        ->and($announcement['lines'])->toBe(['Miễn phí giao từ <strong>500k</strong>', '<a href="/khuyen-mai">Xem ưu đãi</a> alert(1)']);
});

it('hộp ưu đãi và điểm nổi bật ở trang sản phẩm (Blade + Storefront API)', function () {
    ($this->set)(['promo_box_enabled' => true, 'promo_box_position' => 'after_price', 'promo_box_markdown.vi' => 'Tặng **túi vải**']);
    T::seed(fn () => app(ExtraContent::class)->saveProduct($this->product->id, [ExtraContent::highlightKey('vi') => "Lụa tơ tằm\nÝ 1"]));

    $html = ($this->pdp)();
    expect($html)->toContain('data-vani-store-contents-promo-box')->toContain('data-vani-store-contents-highlights')->toContain('Lụa tơ tằm');
    expect(($this->extension)())->toMatchArray(['highlights' => ['Lụa tơ tằm', 'Ý 1']]);
    expect(($this->extension)()['promo_box'])->toContain('<strong>túi vải</strong>');
});

it('banner đầu trang danh mục / thương hiệu / bộ sưu tập hiện đúng đối tượng, và có trong Storefront API', function () {
    $category = T::seed(function () {
        $category = Category::factory()->create(['slug' => 'dam']);
        $category->syncTranslations(['vi' => ['name' => 'Đầm']]);

        return $category;
    });
    $collection = T::seed(function () {
        $collection = ProductCollection::query()->create(['slug' => 'bo-moi', 'status' => 'active', 'position' => 0]);
        $collection->syncTranslations(['vi' => ['name' => 'Bộ mới']]);

        return $collection;
    });
    $desktop = scBannerMedia('banner.jpg');

    T::seed(function () use ($category, $collection, $desktop): void {
        $content = app(ExtraContent::class);
        $content->saveBanner(null, 'category', $category->id, ['desktop_media_id' => $desktop->id, 'active' => true, 'content' => ['vi' => ['title' => 'Đầm mùa thu']]]);
        $content->saveBanner(null, 'brand', $this->brand->id, ['desktop_media_id' => $desktop->id, 'active' => true, 'content' => ['vi' => ['title' => 'Thương hiệu Lumiere']]]);
        $content->saveBanner(null, 'collection', $collection->id, ['desktop_media_id' => $desktop->id, 'active' => true, 'content' => ['vi' => ['title' => 'Bộ sưu tập mới']]]);
    });

    expect($this->get('/danh-muc/dam')->assertOk()->getContent())->toContain('Đầm mùa thu');
    expect($this->get('/thuong-hieu/'.$this->brand->slug)->assertOk()->getContent())->toContain('Thương hiệu Lumiere');
    expect($this->get('/bo-suu-tap/bo-moi')->assertOk()->getContent())->toContain('Bộ sưu tập mới');

    $categoryBanner = $this->getJson('/api/storefront/v1/categories/dam')->assertOk()->json('data.extensions')[StoreContentsServiceProvider::ID]['banner'];
    expect($categoryBanner['title'])->toBe('Đầm mùa thu');
    $brandBanner = $this->getJson('/api/storefront/v1/brands/'.$this->brand->slug)->assertOk()->json('data.extensions')[StoreContentsServiceProvider::ID]['banner'];
    expect($brandBanner['title'])->toBe('Thương hiệu Lumiere');
    $collectionBanner = $this->getJson('/api/storefront/v1/collections/bo-moi')->assertOk()->json('data.extensions')[StoreContentsServiceProvider::ID]['banner'];
    expect($collectionBanner['title'])->toBe('Bộ sưu tập mới');

    expect(DB::table('mediables')->where('media_id', $desktop->id)->exists())->toBeTrue();
    expect(Banner::query()->count())->toBe(3);
});

it('banner phần đầu trang (h1) thay phần đầu mặc định của theme ở trang tất cả danh mục / bộ sưu tập / thương hiệu và trang danh mục', function () {
    T::seed(function (): void {
        $category = Category::factory()->create(['slug' => 'ao']);
        $category->syncTranslations(['vi' => ['name' => 'Áo', 'description' => 'Áo sơ mi, áo thun.']]);
    });

    $this->get(route('storefront.categories'))->assertOk()
        ->assertSeeInOrder(['data-listing-banner', 'data-categories-banner', 'Khám phá danh mục', '<h1 id="categories-title"', 'href="#category-list"', 'id="category-list"'], false)
        ->assertDontSee('data-page-header', false);
    $this->get(route('storefront.collections'))->assertOk()
        ->assertSeeInOrder(['data-collections-banner', 'Khám phá bộ sưu tập', '<h1 id="collections-title"', 'href="#collection-list"', 'id="collection-list"'], false)
        ->assertDontSee('data-page-header', false);
    $this->get(route('storefront.brands'))->assertOk()
        ->assertSeeInOrder(['data-brands-banner', 'Khám phá thương hiệu', '<h1 id="brands-title"', 'href="#brand-list"', 'id="brand-list"'], false)
        ->assertDontSee('data-page-header', false);
    $this->get('/danh-muc/ao')->assertOk()
        ->assertSeeInOrder(['data-category-banner', '<h1 id="listing-title"', 'Áo', 'Áo sơ mi, áo thun.', 'href="#listing-products"'], false)
        ->assertDontSee('data-page-header', false);
});

DemoContentContract::define('vani.store-contents', fn () => app(StoreContentsDemoContent::class), fn () => new FakeDemoStore(products: ['VS-1' => test()->product->id]));
