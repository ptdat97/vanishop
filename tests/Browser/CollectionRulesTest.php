<?php

use Modules\Catalog\Application\Collections\CollectionService;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;

require_once __DIR__.'/../../modules/Catalog/Tests/Feature/CatalogTestHelpers.php';

it('tự xem trước khi điều kiện đủ rồi lưu bộ sưu tập tự động từ form Admin', function () {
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
        ->assertVisible('[data-preview-incomplete]')
        ->assertMissing('#collection-rule-match')
        ->assertAttribute('[data-remove-condition]', 'disabled', '')
        ->click('#collection-condition-0-ids')->click('[role="option"] >> text=Dam')
        ->assertSeeIn('[data-collection-preview-result]', '2 sản phẩm khớp điều kiện')
        ->click('[data-add-condition]')
        ->assertVisible('#collection-rule-match')
        ->click('#collection-condition-1')->click('[role="option"] >> text=Thương hiệu')
        ->click('#collection-condition-1-ids')->click('[role="option"] >> text=Lumiere')
        ->assertSeeIn('[data-collection-preview-result]', '1 sản phẩm khớp điều kiện')
        ->assertSeeIn('[data-collection-preview-result]', 'DAM-01')
        ->fill('[data-rule-include]', 'AO-01')
        ->assertSeeIn('[data-collection-preview-result]', '2 sản phẩm khớp điều kiện')
        ->click('[data-taxonomy-form] button[type="submit"]')
        ->assertSee('Sửa bộ sưu tập')
        ->assertVisible('[data-collection-products]')
        ->assertNoJavaScriptErrors();

    expect(ProductCollection::query()->sole()->products()->pluck('product_code')->sort()->values()->all())->toBe(['AO-01', 'DAM-01']);
});

it('báo lỗi của điều kiện chưa chọn giá trị ngay tại điều kiện; chuyển thủ công sang tự động giữ sản phẩm đang có', function () {
    $brand = Brand::factory()->create(['name' => 'Lumiere']);
    T::product($brand->id, ['product_code' => 'LM-01']);
    T::product(null, ['product_code' => 'UX-01']);
    $collection = T::seed(fn () => app(CollectionService::class)->save(['slug' => 'he', 'status' => 'active', 'position' => 0, 'translations' => ['vi' => ['name' => 'Hè']]], ['UX-01']));
    $this->actingAs(T::staff(), 'staff');

    visit("/admin/catalog/collections/{$collection->id}/edit")
        ->click('#collection-membership')->click('[role="option"] >> text=Tự động')
        ->assertValue('[data-rule-include]', 'UX-01')
        ->click('[data-taxonomy-form] button[type="submit"]')
        ->assertVisible('[data-collection-condition] p.text-red-600')
        ->assertNoJavaScriptErrors();
});
