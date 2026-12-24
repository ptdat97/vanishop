<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Pricing\Persistence\Models\Price;
use Modules\Pricing\Persistence\Models\PriceList;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;

it('tạo bảng giá USD, gợi ý giá từ VND, áp rồi sửa một ô bằng số lẻ', function () {
    app(MarketSetup::class)->save('intl', ['US'], false);
    app(MarketSetup::class)->addRate(ExchangeRate::perUnit('USD', Money::vnd(25_000)));
    [$variant] = P::variants(T::product(), ['S']);
    P::priceList(['code' => 'base'], [$variant->id => [490_000]]);
    $this->actingAs(T::staff(['admin.access', 'pricing.view', 'pricing.manage']), 'staff');

    $page = visit('/admin/pricing/price-lists/create')
        ->click('#price-list-currency')
        ->click('[role="option"]:has-text("USD")')
        ->click('input[type="radio"][value="base"]')
        ->fill('#price-list-form input[placeholder]', 'Giá USD')
        ->click('[data-form-save]')
        ->assertPresent('[data-foreign-base]')
        ->click('[data-suggest-missing]')
        ->click('[data-preview]')
        ->assertSeeIn('[data-preview-result]', '490.000 ₫')
        ->assertSeeIn('[data-preview-result]', '19,99 $')
        ->assertDontSeeIn('[data-preview-result]', '[]')
        ->click('[data-apply]')
        ->assertMissing('[data-suggest-missing]');
    $amount = fn (): ?int => Price::query()->where('variant_id', $variant->id)->where('price_list_id', PriceList::query()->where('code', 'base-usd')->value('id'))->value('amount');
    expect($amount())->toBe(1_999);

    $page->fill('[data-money-input] input >> nth=0', '24,5')
        ->click('[data-save-edits]')
        ->assertMissing('[data-save-edits]')
        ->assertNoJavaScriptErrors();
    expect($amount())->toBe(2_450);
});
