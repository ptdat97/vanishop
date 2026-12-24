<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Promotion\Persistence\Models\Promotion;
use Modules\Shared\Contracts\MarketSetup;

it('form khuyến mãi: đổi tiền tệ thì xoá số tiền đã nhập và nhập bằng đô la', function () {
    app(MarketSetup::class)->save('intl', ['US'], false);
    $promotion = T::seed(fn () => Promotion::query()->create(['name' => 'Bớt 50k', 'status' => 'active', 'priority' => 0, 'stacking' => 'combinable',
        'requires_voucher' => false, 'action_type' => 'amount_off_order', 'action_config' => ['amount' => 50_000], 'currency_code' => 'VND']));
    $this->actingAs(T::staff(['admin.access', 'promotion.view', 'promotion.manage']), 'staff');

    $page = visit("/admin/promotion/promotions/{$promotion->id}/edit");
    $page->assertValue('[data-money-input] input >> nth=0', '50.000')
        ->click('[data-promotion-currency] button')
        ->click('[role="option"]:has-text("USD")')
        ->assertValue('[data-money-input] input >> nth=0', '')
        ->fill('[data-money-input] input >> nth=0', '5,50')
        ->click('button[form="promotion-form"][type="submit"]')
        ->assertSee('Đã lưu')
        ->assertNoJavaScriptErrors();

    expect($promotion->fresh())->currency_code->toBe('USD')->action_config->toBe(['amount' => 550]);
});
