<?php

use Illuminate\Support\Facades\Route;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\StorefrontOrigin;

/*
| G36 (0.5.164): VANI_STOREFRONT_URL → URL tuyệt đối của route `storefront.*` dùng origin của storefront ngoài, cùng đường
| dẫn. G35: VANI_STOREFRONT_MODE=headless → route web `storefront.*` (Core, trang plugin, form, sitemap) trả 404; Admin,
| Storefront API vẫn chạy.
*/

it('G36: có VANI_STOREFRONT_URL → URL storefront tuyệt đối theo origin đó; URL tương đối, Admin, API, url() giữ host VaniShop', function () {
    $vanishop = url('/');
    expect(LocalizedUrls::route('storefront.product', ['slug' => 'ao']))->toBe("{$vanishop}/san-pham/ao");

    config(['vanishop.storefront.url' => 'https://shop.example.test/']);

    expect(LocalizedUrls::route('storefront.product', ['slug' => 'ao']))->toBe('https://shop.example.test/san-pham/ao')
        ->and(route('storefront.account.password.reset', ['token' => 'abc']))->toBe('https://shop.example.test/tai-khoan/dat-lai-mat-khau/abc')
        ->and(route('storefront.home'))->toBe('https://shop.example.test')
        ->and(LocalizedUrls::route('storefront.product', ['slug' => 'ao'], absolute: false))->toBe('/san-pham/ao')
        ->and(route('admin.login'))->toStartWith($vanishop)
        ->and(route('api.storefront.v1.store.show'))->toBe("{$vanishop}/api/storefront/v1/store")
        ->and(url('/health'))->toBe("{$vanishop}/health");
});

it('G35: headless → trang Blade, form, sitemap trả 404; Storefront API và Admin vẫn chạy', function () {
    config(['vanishop.storefront.mode' => 'headless', 'vanishop.storefront.url' => 'https://shop.example.test']);

    $this->get('/')->assertNotFound();
    $this->get('/tai-khoan/dang-nhap')->assertNotFound();
    $this->post('/tai-khoan/dang-nhap', ['email' => 'a@example.test', 'password' => 'x'])->assertNotFound();
    $this->get('/sitemap.xml')->assertNotFound();
    $this->get('/_vani/phien')->assertNotFound();

    $this->getJson('/api/storefront/v1/store')->assertOk();
    $this->get('/admin/login')->assertOk();
});

it('G35: headless chặn theo tên route `storefront.*` → trang plugin (`storefront.p.*`, nhóm web) cũng 404', function () {
    Route::middleware('web')->get('/p/fixture-headless', fn (): string => 'trang plugin')->name('storefront.p.fixture-headless.index');
    $this->get('/p/fixture-headless')->assertOk();

    config(['vanishop.storefront.mode' => 'headless', 'vanishop.storefront.url' => 'https://shop.example.test']);
    $this->get('/p/fixture-headless')->assertNotFound();
});

it('G35: native (mặc định) → trang Blade chạy như cũ', function () {
    $this->get('/tai-khoan/dang-nhap')->assertOk();
});

it('G35/G36: lỗi cấu hình cho security check và /health', function () {
    expect(StorefrontOrigin::problems())->toBe([]);

    config(['vanishop.storefront.mode' => 'headless']);
    expect(StorefrontOrigin::problems())->toBe(['url_missing']);

    config(['vanishop.storefront.mode' => 'blade', 'vanishop.storefront.url' => 'khong-phai-url']);
    expect(StorefrontOrigin::problems())->toBe(['mode_invalid', 'url_invalid']);
});
