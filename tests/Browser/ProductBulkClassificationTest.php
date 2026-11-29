<?php

use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;

require_once __DIR__.'/../../modules/Catalog/Tests/Feature/CatalogTestHelpers.php';

it('lưu phân loại đã chọn cho mọi sản phẩm khớp bộ lọc qua nhiều trang', function () {
    $this->actingAs(T::staff(), 'staff');
    [$brand, $category, $collection] = T::seed(fn () => [
        Brand::factory()->create(['name' => 'Lumiere']),
        Category::factory()->create(['slug' => 'mua-he']),
        ProductCollection::query()->create(['slug' => 'lookbook-he', 'status' => 'active', 'position' => 0]),
    ]);
    foreach (range(1, 31) as $number) {
        T::product(null, ['product_code' => sprintf('SUMMER%02d', $number)]);
    }
    $other = T::product(null, ['product_code' => 'AUTUMN']);
    $save = '[role="dialog"] button[type="submit"]';

    visit('/admin/catalog/products?q=SUMMER')
        ->click('[data-select-matching] button')
        ->assertSee('Đã chọn tất cả 31 sản phẩm khớp bộ lọc')
        ->click('button >> text=Phân loại hàng loạt')
        ->assertVisible($save.':disabled')
        ->click('#bulk-classification-brand')->click('[role="option"] >> text=Lumiere')
        ->click('#bulk-classification-category_add')->click('[role="option"] >> text=Mua He')
        ->click('#bulk-classification-category_remove')->click('[role="option"] >> text=Mua He')
        ->assertSee('Một danh mục hoặc bộ sưu tập chỉ có thể được thêm hoặc gỡ trong cùng một lần lưu.')
        ->assertVisible($save.':disabled')
        ->click('#bulk-classification-category_remove')->click('[role="option"] >> text=Mua He')
        ->click('#bulk-classification-collection_add')->click('[role="option"] >> text=lookbook-he')
        ->click($save)
        ->assertSee('Đã cập nhật 31 sản phẩm.')
        ->assertNotPresent('[role="dialog"]')
        ->assertQueryStringHas('q', 'SUMMER')
        ->assertNoJavaScriptErrors();

    expect(Product::query()->where('brand_id', $brand->id)->where('primary_category_id', $category->id)->count())->toBe(31)
        ->and($collection->products()->count())->toBe(31)
        ->and($other->fresh()->lock_version)->toBe(0);
});
