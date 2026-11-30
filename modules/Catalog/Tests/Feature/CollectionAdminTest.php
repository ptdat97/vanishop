<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Contracts\CollectionDirectory;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Persistence\Models\Mediable;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;

require_once __DIR__.'/CatalogTestHelpers.php';

beforeEach(function () {
    $this->brand = Brand::factory()->create(['slug' => 'lumiere']);
    $this->other = Brand::factory()->create();
    $this->actingAs(T::staff(), 'staff');
    T::product($this->brand->id, ['product_code' => 'LM01']);
    T::product($this->brand->id, ['product_code' => 'LM02']);
    T::product($this->other->id, ['product_code' => 'UX01']);
});

function collectionPayload(string $codes): array
{
    return ['slug' => 'he-2026', 'status' => 'active', 'position' => 0, 'translations' => ['vi' => ['name' => 'Hè 2026']], 'product_codes' => $codes];
}

it('tạo bộ sưu tập theo danh sách mã, giữ thứ tự', function () {
    $this->post('/admin/catalog/collections', collectionPayload("LM02\nLM01"))->assertSessionHasNoErrors();

    $collection = T::seed(fn () => ProductCollection::query()->sole());
    expect(T::seed(fn () => $collection->products()->pluck('product_code')->all()))->toBe(['LM02', 'LM01']);

    $this->get("/admin/catalog/collections/{$collection->id}/edit")
        ->assertInertia(fn (Assert $page) => $page->component('Catalog::Collections/Form')->where('collection.product_codes', "LM02\nLM01"));
});

it('báo mã sản phẩm không tồn tại; sản phẩm của brand khác vẫn thêm được (một catalog chung)', function () {
    $this->post('/admin/catalog/collections', collectionPayload('LM01, UX01, KHONGCO'))
        ->assertSessionHasErrors(['product_codes' => __('catalog::messages.product_codes_not_found', ['codes' => 'KHONGCO'])]);
    $this->post('/admin/catalog/collections', collectionPayload('LM01, UX01'))->assertSessionHasNoErrors();
});

it('CollectionDirectory trả slug bộ sưu tập đang hiển thị theo product', function () {
    $this->post('/admin/catalog/collections', collectionPayload('LM01'))->assertSessionHasNoErrors();
    $this->post('/admin/catalog/collections', array_replace(collectionPayload('LM01'), ['slug' => 'sale-2026', 'status' => 'hidden']))->assertSessionHasNoErrors();

    $lm01 = T::seed(fn () => Product::where('product_code', 'LM01')->value('id'));
    $ux01 = T::seed(fn () => Product::where('product_code', 'UX01')->value('id'));
    expect(app(CollectionDirectory::class)->slugsForProducts([$lm01, $ux01]))->toBe([$lm01 => ['he-2026']])
        ->and(app(CollectionDirectory::class)->slugsForProducts([]))->toBe([]);
});

it('danh sách bộ sưu tập', function () {
    $this->post('/admin/catalog/collections', collectionPayload('LM01'));

    $this->get('/admin/catalog/collections')
        ->assertInertia(fn (Assert $page) => $page->component('Catalog::Collections/Index')->where('collections.0.products_count', 1));
});

it('xem trước theo danh mục và thương hiệu rồi cập nhật thành viên khi dữ liệu sản phẩm đổi', function () {
    $category = Category::factory()->create();
    $otherCategory = Category::factory()->create();
    $matched = T::product($this->brand->id, ['product_code' => 'MATCH', 'name' => 'Đầm Lumiere', 'category_ids' => [$category->id]]);
    $sameCategory = T::product($this->other->id, ['product_code' => 'CATEGORY', 'name' => 'Chân váy', 'category_ids' => [$category->id]]);
    $draft = T::product($this->brand->id, ['product_code' => 'DRAFT', 'category_ids' => [$category->id], 'status' => 'draft']);
    $rules = ['category_ids' => [$category->id, $otherCategory->id], 'brand_ids' => [$this->brand->id]];
    $base = '/admin/catalog/collections';
    $members = fn (ProductCollection $collection): array => $collection->products()->pluck('product_code')->sort()->values()->all();

    $this->postJson($base.'/preview', ['rules' => $rules])->assertOk()
        ->assertJsonPath('total', 1)->assertJsonPath('products.0.code', 'MATCH');
    $this->assertDatabaseCount('collections', 0);
    $this->post($base, [...collectionPayload(''), 'rules' => $rules])->assertSessionHasNoErrors();
    $collection = ProductCollection::query()->sole();
    expect($members($collection))->toBe(['MATCH']);
    $this->get('/bo-suu-tap/he-2026')->assertOk()->assertSee('Đầm Lumiere')->assertDontSee('Chân váy');

    $products = '/admin/catalog/products';
    $this->post($products.'/bulk-edit', ['ids' => [$matched->id], 'action' => 'collection_remove', 'target_id' => $collection->id])
        ->assertSessionHasErrors('target_id');
    $this->post($products.'/bulk-edit', ['ids' => [$sameCategory->id], 'action' => 'brand', 'target_id' => $this->brand->id])
        ->assertSessionHasNoErrors();
    $this->post($products.'/bulk-status', ['ids' => [$draft->id], 'status' => 'active'])->assertSessionHasNoErrors();
    $this->post($products.'/bulk-edit', ['ids' => [$matched->id], 'action' => 'category_remove', 'target_id' => $category->id])
        ->assertSessionHasNoErrors();
    expect($members($collection))->toBe(['CATEGORY', 'DRAFT']);
    expect(app(CollectionDirectory::class)->slugsForProducts([$matched->id, $sameCategory->id]))->toBe([$sameCategory->id => ['he-2026']]);
    $this->assertDatabaseMissing('product_facet_values', ['product_id' => $matched->id, 'facet' => 'collection', 'token' => (string) $collection->id]);
    $this->assertDatabaseHas('product_facet_values', ['product_id' => $sameCategory->id, 'facet' => 'collection', 'token' => (string) $collection->id]);
    $this->get('/bo-suu-tap/he-2026')->assertOk()->assertSee('Chân váy')->assertDontSee('Đầm Lumiere');

    $this->put("{$base}/{$collection->id}", [...collectionPayload(''), 'rules' => ['brand_ids' => [$this->other->id]], 'lock_version' => 0])
        ->assertSessionHasNoErrors();
    expect($members($collection))->toBe(['UX01']);

    $this->put("{$base}/{$collection->id}", [...collectionPayload('LM02, LM01'), 'rules' => null, 'lock_version' => 1])
        ->assertSessionHasNoErrors();
    expect($collection->fresh()->rules)->toBeNull()
        ->and($collection->products()->pluck('product_code')->all())->toBe(['LM02', 'LM01']);
});

it('từ chối quy tắc trống hoặc tham chiếu sai và yêu cầu quyền quản lý khi xem trước', function () {
    $base = '/admin/catalog/collections';
    $this->postJson($base.'/preview', ['rules' => ['brand_ids' => []]])->assertUnprocessable()->assertJsonValidationErrors('rules');
    $this->post($base, [...collectionPayload(''), 'rules' => ['brand_ids' => [999_999]]])->assertSessionHasErrors('rules.brand_ids.0');
    $this->actingAs(T::staff(['admin.access', 'catalog.view']), 'staff');
    $this->postJson($base.'/preview', ['rules' => ['brand_ids' => [$this->brand->id]]])->assertForbidden();
    $this->assertDatabaseCount('collections', 0);
});

it('cùng khuôn với danh mục: ảnh bìa từ Thư viện ảnh, SEO theo ngôn ngữ, chống ghi đè khi hai người cùng sửa', function () {
    $this->post('/admin/catalog/collections', collectionPayload('LM01'))->assertSessionHasNoErrors();
    $collection = T::seed(fn () => ProductCollection::query()->sole());
    $media = T::seed(fn () => Media::query()->create(['disk' => 'public', 'path' => 'media/bia.jpg', 'original_name' => 'bia.jpg', 'mime_type' => 'image/jpeg', 'size_bytes' => 10, 'width' => 1600, 'height' => 900, 'checksum' => str_repeat('a', 64)]));
    $edit = fn (array $overrides) => array_replace_recursive(collectionPayload('LM01'), $overrides);

    $this->put("/admin/catalog/collections/{$collection->id}", $edit(['lock_version' => 0, 'image_media_id' => $media->id, 'translations' => ['vi' => ['meta_title' => 'Hè rực rỡ']]]))->assertSessionHasNoErrors();
    $this->put("/admin/catalog/collections/{$collection->id}", $edit(['lock_version' => 0]))->assertSessionHasErrors('lock_version');
    $this->put("/admin/catalog/collections/{$collection->id}", $edit(['lock_version' => 1, 'image_media_id' => 999_999]))->assertSessionHasErrors('image_media_id');

    $this->get("/admin/catalog/collections/{$collection->id}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('collection.image_media_id', $media->id)->where('collection.lock_version', 1)
        ->where('collection.translations.vi.meta_title', 'Hè rực rỡ')->where('extensionSections', [])->where('extensionLinks', []));
    expect(T::seed(fn () => Mediable::query()->where(['mediable_type' => 'collection', 'mediable_id' => $collection->id])->pluck('media_id')->all()))->toBe([$media->id]);
});
