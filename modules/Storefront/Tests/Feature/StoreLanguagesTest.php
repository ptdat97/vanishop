<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\StoreLocale;

/*
| Bật/tắt ngôn ngữ ở Admin → Cài đặt → Cửa hàng (ADR-061 §2): có hiệu lực ngay, không dựng lại route.
*/

beforeEach(function () {
    config(['vanishop.locale.supported' => ['vi']]);
    $this->actingAs(T::staff(['admin.access', 'settings.manage']), 'staff');
    $this->toggle = fn (mixed $value) => $this->put('/admin/settings', ['namespace' => 'core', 'values' => ['locale.enabled.en' => $value]])->assertSessionHasNoErrors();
});

it('ngôn ngữ chưa bật: trang trả 404, không hreflang, API dùng ngôn ngữ mặc định', function () {
    expect(StoreLocale::supported())->toBe(['vi']);
    foreach (['/en', '/en/cart', '/en/account'] as $path) {
        $this->get($path)->assertNotFound();
    }
    expect($this->get('/')->assertOk()->getContent())->not->toContain('hreflang=')
        ->and(LocalizedUrls::route('storefront.home', locale: 'en'))->toBe(LocalizedUrls::route('storefront.home', locale: 'vi'));
    $this->getJson('/api/storefront/v1/store', ['X-Vani-Locale' => 'en'])->assertOk()->assertJsonPath('data.locale.current', 'vi')->assertJsonCount(1, 'data.locale.supported');
});

it('bật rồi tắt ở Admin có hiệu lực ngay, kể cả trang đã cache', function () {
    $this->get('/')->assertOk();
    $this->get('/admin/settings/store')->assertInertia(fn (Assert $page) => $page
        ->where('fields', fn (mixed $fields): bool => collect($fields)->firstWhere('key', 'locale.enabled.en')['label'] === 'Bật ngôn ngữ English' && collect($fields)->where('key', 'locale.enabled.vi')->isEmpty()));

    ($this->toggle)(true);
    expect(StoreLocale::supported())->toBe(['vi', 'en']);
    $this->get('/en')->assertOk()->assertSee('lang="en"', false);
    expect($this->get('/')->getContent())->toContain('hreflang="en"');
    $this->get('/admin/settings/markets')->assertInertia(fn (Assert $page) => $page->where('locales.1.value', 'en'));

    ($this->toggle)(false);
    $this->get('/en')->assertNotFound();
    expect($this->get('/')->getContent())->not->toContain('hreflang=');
});

it('lựa chọn trong Admin thay giá trị lúc cài; ngôn ngữ mặc định không tắt được', function () {
    config(['vanishop.locale.supported' => ['vi', 'en']]);
    expect(StoreLocale::supported())->toBe(['vi', 'en']);
    app(Settings::class)->set('core', 'locale.enabled.en', false);
    app(Settings::class)->set('core', 'locale.enabled.vi', false);
    expect(StoreLocale::supported())->toBe(['vi']);
});
