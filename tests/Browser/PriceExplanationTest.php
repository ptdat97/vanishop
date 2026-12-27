<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/../../modules/Pricing/Tests/Feature/PricingTestHelpers.php';

it('từ trang sản phẩm mở giải thích giá: hiện giá, lý do và các bảng giá đã xét', function () {
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage', 'pricing.view']), 'staff');
    $product = T::product(null, ['product_code' => 'DAM01', 'name' => 'Đầm lụa']);
    [$small] = P::variants($product, ['S', 'M']);
    P::priceList(['code' => 'base', 'name' => 'Giá niêm yết'], [$small->id => [300_000]]);
    P::priceList(['code' => 'sale-he', 'type' => 'sale', 'priority' => 10, 'name' => 'Sale hè'], [$small->id => [240_000, 300_000]]);

    visit("/admin/catalog/products/{$product->id}/edit")->click('[data-price-explain-link]')
        ->assertPathIs('/admin/pricing/explain')->assertQueryStringHas('q', 'DAM01')
        ->assertSee('240.000 ₫')->assertSee('bảng Sale hè có giá thấp nhất')->assertSee('Đắt hơn')
        ->screenshot(filename: 'price-explain')->assertNoJavaScriptErrors();
});
