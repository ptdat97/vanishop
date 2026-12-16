<?php

use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;

require_once __DIR__.'/../../modules/Catalog/Tests/Feature/CatalogTestHelpers.php';

it('xem trước rồi lưu bộ sưu tập tự động từ form Admin', function () {
    $category = Category::factory()->create(['slug' => 'dam']);
    $brand = Brand::factory()->create(['name' => 'Lumiere']);
    T::product($brand->id, ['product_code' => 'DAM-01', 'category_ids' => [$category->id]]);
    T::product(null, ['product_code' => 'DAM-02', 'category_ids' => [$category->id]]);
    T::product(null, ['product_code' => 'AO-01']);
    $this->actingAs(T::staff(), 'staff');

    visit('/admin/catalog/collections/create')
        ->fill('[data-taxonomy-form] input[type="text"] >> nth=0', 'Đầm Lumiere')
        ->click('button >> text=Tạo từ tên')
        ->click('#collection-membership')->click('[role="option"] >> text=Tự động')
        ->click('#collection-condition-0-ids')->click('[role="option"] >> text=Dam')
        ->click('[data-add-condition]')
        ->click('#collection-condition-1')->click('[role="option"] >> text=Thương hiệu')
        ->click('#collection-condition-1-ids')->click('[role="option"] >> text=Lumiere')
        ->click('[data-collection-preview]')
        ->assertSeeIn('[data-collection-preview-result]', '1 sản phẩm khớp điều kiện')
        ->assertSeeIn('[data-collection-preview-result]', 'DAM-01')
        ->fill('[data-rule-include]', 'AO-01')
        ->click('[data-collection-preview]')
        ->assertSeeIn('[data-collection-preview-result]', '2 sản phẩm khớp điều kiện')
        ->click('[data-taxonomy-form] button[type="submit"]')
        ->assertSee('Sửa bộ sưu tập')
        ->assertNoJavaScriptErrors();

    expect(ProductCollection::query()->sole()->products()->pluck('product_code')->sort()->values()->all())->toBe(['AO-01', 'DAM-01']);
});
