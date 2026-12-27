<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Inventory\Persistence\Models\StockMovement;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/../../modules/Inventory/Tests/Feature/InventoryTestHelpers.php';

it('thẻ kho: chọn loại biến động thì chỉ còn dòng loại đó, vẫn đúng SKU', function () {
    $this->actingAs(T::staff(['admin.access', 'inventory.view']), 'staff');
    [$small] = P::variants(T::product(null, ['product_code' => 'DAM01']), ['S']);
    $location = I::location(['code' => 'WH-HN']);
    I::location(['code' => 'WH-SG']);
    foreach (['receive' => 'Lô tháng mười', 'adjust' => 'Rách vai'] as $type => $reason) {
        StockMovement::query()->create(['location_id' => $location->id, 'variant_id' => $small->id, 'type' => $type, 'on_hand_delta' => 1, 'reserved_delta' => 0, 'on_hand_after' => 1, 'reserved_after' => 0, 'reason' => $reason]);
    }

    visit("/admin/inventory/movements?variant={$small->id}")->assertSee('Lô tháng mười')->assertSee('Rách vai')
        ->click('[data-movement-type] button')->click('[role="option"]:has-text("Điều chỉnh")')
        ->assertDontSee('Lô tháng mười')->assertSee('Rách vai')
        ->assertQueryStringHas('type', 'adjust')->assertQueryStringHas('variant', (string) $small->id)
        ->screenshot(filename: 'stock-card')->assertNoJavaScriptErrors();
});
