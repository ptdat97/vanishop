<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Shared\Contracts\MarketSetup;
use Plugin\CouponCode\CouponCodeServiceProvider;
use Plugin\CouponCode\Persistence\Coupon;
use Plugin\PromotionRules\PromotionRulesServiceProvider;

it('form mã giảm giá: chọn USD thì xoá số tiền đã nhập, nhập và hiện lại bằng đô la', function () {
    T::seed(function () {
        $plugins = app(PluginManager::class);
        foreach (['vani.promotion-rules', CouponCodeServiceProvider::ID] as $id) {
            $plugins->install($id);
            $plugins->enable($id);
        }
    });
    app()->register(PromotionRulesServiceProvider::class);
    app()->register(CouponCodeServiceProvider::class);
    app(PluginActivation::class)->flush();
    app(MarketSetup::class)->save('intl', ['US'], false);
    $this->actingAs(T::staff(['admin.access', 'coupon_code.view', 'coupon_code.manage']), 'staff');

    $page = visit('/admin/plugins/vani-coupon-code/create');
    $page->fill('input[maxlength="32"]', 'USD5')
        ->fill('input[maxlength="120"]', 'Bớt 5 đô')
        ->fill('[data-money-input] input >> nth=1', '100000')
        ->assertValue('[data-money-input] input >> nth=1', '100.000')
        ->click('[data-coupon-currency] button')
        ->click('[role="option"]:has-text("USD")')
        ->assertValue('[data-money-input] input >> nth=1', '')
        ->fill('[data-money-input] input >> nth=0', '5,50')
        ->click('button[form="coupon-form"][type="submit"]')
        ->assertSee('Đã lưu mã giảm giá.')
        ->assertNoJavaScriptErrors();

    expect(Coupon::query()->sole())->currency_code->toBe('USD')->max_discount->toBe(550)->min_subtotal->toBeNull();
    visit('/admin/plugins/vani-coupon-code')->assertSee('5,50 $')->assertNoJavaScriptErrors();
});
