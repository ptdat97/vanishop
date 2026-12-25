<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Pricing\Application\ListPriceSync;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';

beforeEach(function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    ['s' => $this->s, 'm' => $this->m] = C::store();
    app(MarketSetup::class)->addRate(ExchangeRate::perUnit('USD', Money::vnd(25_000)));
    app(MarketSetup::class)->save('intl', ['US', 'AU'], true);
    [$other] = P::variants(T::product(null, ['name' => 'Áo rẻ']), ['S']);
    P::priceList(['code' => 'base-usd', 'currency_code' => 'USD'], [$this->s->id => [1_999], $this->m->id => [1_999], $other->id => [900]]);
    T::seed(fn () => app(ListPriceSync::class)->all());
});

it('đổi "Giao đến" thì giá đổi tiền tệ, giữ ngôn ngữ và nước đã chọn khi sang trang khác', function () {
    visit('/san-pham/'.$this->s->product->slug)
        ->assertSee('300.000 ₫')
        ->select('[data-vani-ship-to]', 'US')
        ->assertSee('19,99 $')
        ->assertDontSee('300.000 ₫')
        ->navigate('/tim-kiem?price_min=1500')
        ->assertSee('19,99 $')
        ->assertScript('document.querySelector("[data-vani-ship-to]").value', 'US')
        ->select('[data-vani-ship-to]', 'VN')
        ->assertScript('location.search', '')
        ->assertSee('200.000 ₫')
        ->assertNoJavaScriptErrors();
});

it('máy tính: đổi ngôn ngữ ở đầu trang, header không tràn ngang', function () {
    visit('/tim-kiem')->resize(768, 900)
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->click('[data-vani-header-languages] a[hreflang="en"]')
        ->assertPathIs('/en/search')
        ->assertNoJavaScriptErrors();
});

it('điện thoại: đổi ngôn ngữ và "Giao đến" ở chân trang; lọc giá gõ bằng đô la', function () {
    $page = visit('/tim-kiem')->resize(390, 844)
        ->click('[data-vani-footer-languages] a[hreflang="en"]')
        ->assertPathIs('/en/search')
        ->assertSee('$19.99')
        ->click('[data-vani-drawer-open="vani-listing-filters"]')
        ->fill('input[name="price_min"]', '15')
        ->click('[data-vani-listing-range] button[type="submit"]')
        ->assertScript('new URLSearchParams(location.search).get("price_min")', '1500')
        ->assertValue('[data-vani-listing-range] input[name="price_min"]', '15')
        ->assertDontSee('Áo rẻ')
        ->assertNoJavaScriptErrors();
    expect($page->script('document.documentElement.scrollWidth <= innerWidth'))->toBeTrue();
});

it('checkout: đổi nước thì tổng và ô địa chỉ đổi theo, giữ thông tin liên hệ đã gõ', function () {
    visit("/san-pham/{$this->s->product->slug}?sku={$this->s->sku}")->on()->mobile()
        ->click('Mua ngay')
        ->assertPathIs('/thanh-toan')
        ->assertVisible('#province_code')
        ->assertMissing('[data-import-duties]')
        ->fill('#contact\\.full_name', 'Lan Trần')
        ->select('#country_code', 'US')
        ->assertVisible('#shipping_address\\.city')
        ->assertMissing('#province_code')
        ->assertValue('#country_code', 'US')
        ->assertValue('#contact\\.full_name', 'Lan Trần')
        ->assertSee('19,99 $')
        ->assertScript('document.querySelector("[data-import-duties]") !== null', true)
        ->assertScript('document.documentElement.scrollWidth <= innerWidth', true)
        ->assertNoJavaScriptErrors();
});

it('mạng chậm: khách đổi nước trước khi JS tải xong thì trang vẫn đổi theo', function (string $path, string $script, string $select) {
    $page = visit("/san-pham/{$this->s->product->slug}?sku={$this->s->sku}")->on()->mobile()
        ->click('Mua ngay')
        ->assertPathIs('/thanh-toan')
        ->navigate($path)
        ->assertScript('document.readyState', 'complete');
    // Đổi giá trị mà không có sự kiện rồi nạp lại script: đúng tình huống `change` xảy ra khi chưa có gì lắng nghe.
    $page->script("() => { document.querySelector('{$select}').value = 'US'; const src = [...document.scripts].find((script) => script.src.includes('{$script}')).src; void import(src + '?late'); }");
    $page->assertSee('19,99 $')
        ->assertScript("document.querySelector('{$select}').value", 'US')
        ->assertNoJavaScriptErrors();
})->with([
    'ô "Giao đến"' => ['/tim-kiem', '/app-', '[data-vani-ship-to]'],
    'nước ở trang thanh toán' => ['/thanh-toan', '/checkout-', '[data-checkout-country]'],
]);

it('sổ địa chỉ: đổi nước thì đổi bộ ô, lưu được địa chỉ nước ngoài', function () {
    $customer = H::account('0912345678');
    visit('/tai-khoan/dang-nhap')->on()->mobile()
        ->fill('email', $customer->email)->fill('password', H::PASSWORD)
        ->click('form[data-vani-login]:has(#vani-page-login-email) button[type="submit"]')->assertPathIs('/tai-khoan')
        ->navigate('/tai-khoan/dia-chi/them')
        ->assertVisible('#province_code')->assertMissing('#city')
        ->fill('#full_name', 'Lan')->fill('#phone', '+14155550100')
        ->select('#country_code', 'US')
        ->assertMissing('#province_code')->assertVisible('#city')->assertMissing('#region-hint')
        ->fill('#city', 'Austin')->fill('#region', 'TX')->fill('#postal_code', '78701')->fill('#street_line', '1 Congress Ave')
        ->click('form:has(#street_line) button[type="submit"]')
        ->assertPathIs('/tai-khoan/dia-chi')
        ->assertSee('Austin, TX 78701')
        ->assertNoJavaScriptErrors();
});
