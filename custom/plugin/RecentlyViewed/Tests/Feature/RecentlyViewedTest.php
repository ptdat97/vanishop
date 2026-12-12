<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\PluginAssets;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Tenancy\Contracts\Settings;
use Plugin\RecentlyViewed\RecentlyViewedServiceProvider;

require_once __DIR__.'/../../../../../modules/Catalog/Tests/Feature/CatalogTestHelpers.php';
require_once __DIR__.'/../../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    ['s' => $this->s] = C::store();
    $this->assets = storage_path('framework/testing/recently-viewed-assets-'.uniqid());
    app()->instance(PluginAssets::class, new PluginAssets($this->assets, 'https://shop.test/plugins'));
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(PluginManager::class)->install(RecentlyViewedServiceProvider::ID);
        app(PluginManager::class)->enable(RecentlyViewedServiceProvider::ID);
    });
    app()->register(RecentlyViewedServiceProvider::class);
    Cache::flush();
});

afterEach(fn () => File::deleteDirectory($this->assets));

it('PDP nhận mục Đã xem từ plugin độc lập', function () {
    $this->get('/san-pham/'.$this->s->product->slug)->assertOk()
        ->assertSee('data-vani-recently-viewed', false)
        ->assertSee('data-product-id="'.$this->s->product_id.'"', false)
        ->assertSee('data-view-url="'.route('api.storefront.v1.products.views').'"', false)
        ->assertSee(__('vani-recently-viewed::storefront.recently_viewed_products'))
        ->assertSee('https://shop.test/plugins/vani.recently-viewed/recently-viewed.', false);
});

it('trang chủ không render block Đã xem từ cấu hình cũ', function () {
    T::seed(fn () => app(Settings::class)->set('core', 'storefront.builder.home', [
        ['type' => 'extras_recently_viewed', 'config' => ['title' => 'Bạn đã xem']],
    ]));

    $this->get('/')->assertOk()
        ->assertDontSee('data-vani-recently-viewed-cart', false)
        ->assertDontSee('data-vani-recently-viewed-list', false);
});

it('giỏ trống vẫn hiện thanh Đã xem, mở nhiều lần không làm plugin bị ngắt', function () {
    foreach (range(1, 6) as $visit) {
        $this->get('/gio-hang')->assertOk()->assertSee('data-vani-recently-viewed-cart', false);
    }
});

it('thanh Đã xem ở giỏ loại sản phẩm trong giỏ và tôn trọng cài đặt', function () {
    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);

    $this->get('/gio-hang')->assertOk()
        ->assertSee('data-vani-recently-viewed-cart', false)
        ->assertSee('data-exclude-slugs="'.$this->s->product->slug.'"', false);

    T::seed(fn () => app(Settings::class)->set(RecentlyViewedServiceProvider::ID, 'recent_on_cart', false));

    $this->get('/gio-hang')->assertOk()->assertDontSee('data-vani-recently-viewed-cart', false);
});

it('GET /store công khai cài đặt cho storefront ngoài (Core 0.5.156)', function () {
    $plugins = fn (): array => $this->getJson('/api/storefront/v1/store')->assertOk()->json('data.plugins');
    expect($plugins()[RecentlyViewedServiceProvider::ID])->toBe(['recent_on_cart' => true, 'recent_on_cart_limit' => 12]);

    app(Settings::class)->set(RecentlyViewedServiceProvider::ID, 'recent_on_cart', false);
    expect($plugins()[RecentlyViewedServiceProvider::ID]['recent_on_cart'])->toBeFalse();
});
