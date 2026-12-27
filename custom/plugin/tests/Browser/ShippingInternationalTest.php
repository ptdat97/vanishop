<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\MarketSetup;
use Plugin\ShippingInternational\Persistence\CountryRate;
use Plugin\ShippingInternational\ShippingInternationalServiceProvider;

it('Admin nhập mức cân và phí đô la cho Mỹ', function () {
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(PluginManager::class)->install(ShippingInternationalServiceProvider::ID);
        app(PluginManager::class)->enable(ShippingInternationalServiceProvider::ID);
    });
    app()->register(ShippingInternationalServiceProvider::class);
    app(MarketSetup::class)->save('intl', ['US'], false);
    $this->actingAs(T::staff(['admin.access', 'shipping_international.view', 'shipping_international.manage']), 'staff');

    visit('/admin/plugins/vani-shipping-international')
        ->assertSee('Hoa Kỳ (USD)')
        ->assertVisible('[data-missing-rates]')
        ->click('[data-add-band]')
        ->fill('[data-band] input[type="number"]', '500')
        ->fill('[data-band] [data-money-input] input', '15,50')
        ->click('[data-country="US"] button[type="submit"]')
        ->assertSee('Đã lưu phí giao đi Hoa Kỳ')
        ->assertMissing('[data-missing-rates]')
        ->assertNoJavaScriptErrors();
    expect(CountryRate::query()->sole()->bands)->toEqual([['max_grams' => 500, 'fee' => 1_550]]);
});
