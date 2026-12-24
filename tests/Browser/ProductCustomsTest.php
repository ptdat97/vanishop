<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Shared\Contracts\MarketSetup;

it('form sản phẩm: nhập dữ liệu hải quan, lưu, mở lại còn nguyên', function () {
    app(MarketSetup::class)->save('intl', ['US'], false);
    $product = T::product();
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage']), 'staff');

    visit("/admin/catalog/products/{$product->id}/edit")
        ->fill('[data-hs-code]', '6204.43.40.00')
        ->fill('[data-customs-description]', "Women's silk dress")
        ->click('[data-customs] button[role="combobox"], [data-customs] button')
        ->click('[role="option"]:has-text("Việt Nam")')
        ->click('[data-form-save]')
        ->assertSee('Đã lưu')
        ->assertNoJavaScriptErrors();

    expect($product->fresh())->hs_code->toBe('6204434000')->origin_country->toBe('VN');
    visit("/admin/catalog/products/{$product->id}/edit")->assertValue('[data-hs-code]', '6204434000')->assertNoJavaScriptErrors();
});
