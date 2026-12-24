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

it('danh sách sản phẩm: điền dữ liệu hải quan cho các sản phẩm đã chọn', function () {
    app(MarketSetup::class)->save('intl', ['US'], false);
    $products = [T::product(null, ['product_code' => 'DAM01']), T::product(null, ['product_code' => 'DAM02'])];
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage']), 'staff');

    visit('/admin/catalog/products')
        ->click('thead [role="checkbox"], thead input[type="checkbox"]')
        ->click('[data-bulk-customs]')
        ->assertVisible('[role="dialog"] button[type="submit"]:disabled')
        ->fill('[role="dialog"] [data-hs-code]', '62')
        ->click('#bulk-customs-country')->click('[role="option"]:has-text("Việt Nam")')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertVisible('[role="dialog"] [data-hs-code][aria-invalid="true"]')
        ->fill('[role="dialog"] [data-hs-code]', '6204.43.40.00')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertSee('Đã cập nhật 2 sản phẩm.')
        ->assertNotPresent('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    foreach ($products as $product) {
        expect($product->fresh())->hs_code->toBe('6204434000')->origin_country->toBe('VN')->customs_description->toBeNull();
    }
});

it('hộp báo lỗi nằm trên thanh lưu, không che nút Lưu', function () {
    $product = T::product();
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage']), 'staff');
    $page = visit("/admin/catalog/products/{$product->id}/edit")->assertVisible('[data-form-save]');
    $product->increment('lock_version');

    $page->click('[data-form-save]')
        ->assertVisible('[data-toast="error"]')
        ->assertScript("document.querySelector('[data-toast=\"error\"]').getBoundingClientRect().bottom <= document.querySelector('[data-form-save]').getBoundingClientRect().top", true)
        ->click('[data-form-save]')
        ->assertNoJavaScriptErrors();
});
