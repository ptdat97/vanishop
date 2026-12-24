<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Pricing\Application\ListPriceSync;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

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
