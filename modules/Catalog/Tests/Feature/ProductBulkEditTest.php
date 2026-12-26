<?php

use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Application\Products\ProductOptions;
use Modules\Catalog\Events\ProductUpdated;
use Modules\Catalog\Persistence\Models\Attribute;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Shared\Contracts\MarketSetup;

require_once __DIR__.'/CatalogTestHelpers.php';

/*
| Stabilization A4: danh sách sản phẩm lọc theo danh mục (gồm danh mục con), thương hiệu, bộ sưu tập; thao tác hàng loạt gán/gỡ
| danh mục, đổi thương hiệu, thêm/gỡ bộ sưu tập, xoá bản nháp.
*/

beforeEach(function () {
    $this->actingAs(T::staff(), 'staff');
    [$this->lumiere, $this->urbanx, $this->women, $this->dresses, $this->sale] = T::seed(function () {
        $women = Category::factory()->create(['slug' => 'nu']);
        $dresses = Category::factory()->create(['slug' => 'dam', 'parent_id' => $women->id]);
        $sale = ProductCollection::query()->create(['slug' => 'sale-he', 'status' => 'active', 'position' => 0]);

        return [Brand::factory()->create(['slug' => 'lumiere']), Brand::factory()->create(['slug' => 'urbanx']), $women, $dresses, $sale];
    });
    $this->dress = T::product($this->lumiere->id, ['product_code' => 'DAM01', 'category_ids' => [$this->dresses->id], 'primary_category_id' => $this->dresses->id]);
    $this->shirt = T::product($this->urbanx->id, ['product_code' => 'AO01']);
    $this->plain = T::product(null, ['product_code' => 'TUI01', 'status' => 'draft']);
    $this->codes = fn (array $query): array => collect($this->get('/admin/catalog/products?'.http_build_query($query))->assertOk()
        ->viewData('page')['props']['products'])->pluck('product_code')->sort()->values()->all();
});

it('lọc theo danh mục (gồm danh mục con), thương hiệu (cả "chưa có"), bộ sưu tập; trang có lựa chọn và thao tác hàng loạt', function () {
    T::seed(fn () => $this->sale->products()->attach($this->shirt->id, ['position' => 0]));

    expect(($this->codes)(['category' => $this->women->id]))->toBe(['DAM01'])
        ->and(($this->codes)(['brand' => $this->urbanx->id]))->toBe(['AO01'])
        ->and(($this->codes)(['brand' => 'none']))->toBe(['TUI01'])
        ->and(($this->codes)(['collection' => $this->sale->id]))->toBe(['AO01'])
        ->and(($this->codes)(['category' => $this->women->id, 'brand' => $this->urbanx->id]))->toBe([]);

    $this->get('/admin/catalog/products')->assertInertia(fn (Assert $page) => $page
        ->where('filterOptions.categories.1.label', '— '.$this->dresses->translate('name'))
        ->has('filterOptions.collections', 1)
        ->where('classificationUrl', route('admin.catalog.products.bulk-classify'))
        ->where('extensions.actions', fn (mixed $actions): bool => collect($actions)->pluck('key')->contains('delete')));
    $this->get('/admin/catalog/products?brand=abc')->assertSessionHasErrors('brand');
});

it('gán/gỡ danh mục hàng loạt: danh mục chính tự đặt khi chưa có, gỡ danh mục chính thì lấy danh mục còn lại; phát ProductUpdated', function () {
    Event::fake([ProductUpdated::class]);
    $ids = [$this->dress->id, $this->shirt->id];

    $this->post('/admin/catalog/products/bulk-edit', ['ids' => $ids, 'action' => 'category_add', 'target_id' => $this->women->id])
        ->assertRedirect()->assertSessionHas('success', 'Đã cập nhật 2 sản phẩm.');
    expect($this->shirt->fresh())->primary_category_id->toBe($this->women->id)->lock_version->toBe(1)
        ->and($this->dress->fresh()->primary_category_id)->toBe($this->dresses->id)
        ->and($this->dress->fresh()->categories()->pluck('categories.id')->sort()->values()->all())->toBe([$this->women->id, $this->dresses->id]);
    Event::assertDispatchedTimes(ProductUpdated::class, 2);

    // Đã có rồi: không tính.
    $this->post('/admin/catalog/products/bulk-edit', ['ids' => $ids, 'action' => 'category_add', 'target_id' => $this->women->id])->assertSessionHas('success', 'Đã cập nhật 0 sản phẩm. 2 sản phẩm đã đúng như vậy từ trước nên giữ nguyên.')->assertSessionMissing('bulk_result');

    $this->post('/admin/catalog/products/bulk-edit', ['ids' => [$this->dress->id], 'action' => 'category_remove', 'target_id' => $this->dresses->id]);
    expect($this->dress->fresh()->primary_category_id)->toBe($this->women->id);
    $this->post('/admin/catalog/products/bulk-edit', ['ids' => [$this->dress->id], 'action' => 'category_remove', 'target_id' => $this->women->id]);
    expect($this->dress->fresh()->primary_category_id)->toBeNull();
});

it('đổi/bỏ thương hiệu, thêm/gỡ bộ sưu tập (thêm vào cuối bộ sưu tập)', function () {
    T::seed(fn () => $this->sale->products()->attach($this->plain->id, ['position' => 4]));

    $this->post('/admin/catalog/products/bulk-edit', ['ids' => [$this->shirt->id, $this->plain->id], 'action' => 'brand', 'target_id' => $this->lumiere->id]);
    expect(Product::query()->whereKey([$this->shirt->id, $this->plain->id])->pluck('brand_id')->unique()->all())->toBe([$this->lumiere->id]);
    $this->post('/admin/catalog/products/bulk-edit', ['ids' => [$this->shirt->id], 'action' => 'brand', 'target_id' => null])->assertSessionHasNoErrors();
    expect($this->shirt->fresh()->brand_id)->toBeNull();

    $this->post('/admin/catalog/products/bulk-edit', ['ids' => [$this->shirt->id], 'action' => 'collection_add', 'target_id' => $this->sale->id]);
    expect($this->sale->products()->where('products.id', $this->shirt->id)->value('collection_product.position'))->toBe(5);
    $this->post('/admin/catalog/products/bulk-edit', ['ids' => [$this->shirt->id, $this->plain->id], 'action' => 'collection_remove', 'target_id' => $this->sale->id])
        ->assertSessionHas('success', 'Đã cập nhật 2 sản phẩm.');
    expect($this->sale->products()->count())->toBe(0);
});

it('dữ liệu sai: thiếu/không có danh mục, thao tác lạ → lỗi, không đổi gì', function () {
    $this->post('/admin/catalog/products/bulk-edit', ['ids' => [$this->shirt->id], 'action' => 'category_add'])->assertSessionHasErrors('target_id');
    $this->post('/admin/catalog/products/bulk-edit', ['ids' => [$this->shirt->id], 'action' => 'category_add', 'target_id' => 999_999])->assertSessionHasErrors('target_id');
    $this->post('/admin/catalog/products/bulk-edit', ['ids' => [$this->shirt->id], 'action' => 'xoa_het', 'target_id' => $this->women->id])->assertSessionHasErrors('action');
    expect($this->shirt->fresh()->lock_version)->toBe(0);
});

it('lưu nhiều thay đổi phân loại và phát một lần cập nhật cho mỗi sản phẩm thực sự đổi', function () {
    [$extra, $newCollection] = T::seed(function () {
        $this->sale->products()->attach($this->dress->id, ['position' => 0]);

        return [
            Category::factory()->create(),
            ProductCollection::query()->create(['slug' => 'mua-moi', 'status' => 'active', 'position' => 0]),
        ];
    });
    Event::fake([ProductUpdated::class]);
    $payload = [
        'ids' => [$this->dress->id, $this->shirt->id, $this->shirt->id],
        'changes' => [
            'brand_id' => $this->urbanx->id,
            'category_add' => [$this->women->id, $extra->id],
            'category_remove' => [$this->dresses->id],
            'collection_add' => [$newCollection->id],
            'collection_remove' => [$this->sale->id],
        ],
    ];

    $this->from('/admin/catalog/products?q=DAM')->post('/admin/catalog/products/bulk-classify', $payload)
        ->assertRedirect('/admin/catalog/products?q=DAM')
        ->assertSessionHas('success', 'Đã cập nhật 2 sản phẩm.');

    foreach ([$this->dress, $this->shirt] as $item) {
        $product = $item->fresh();
        expect($product->brand_id)->toBe($this->urbanx->id)
            ->and($product->primary_category_id)->toBe($this->women->id)
            ->and($product->categories()->orderBy('categories.id')->pluck('categories.id')->all())->toBe([$this->women->id, $extra->id])
            ->and($product->collections()->pluck('collections.id')->all())->toBe([$newCollection->id])
            ->and($product->lock_version)->toBe(1);
    }
    expect($this->plain->fresh()->lock_version)->toBe(0);

    $this->post('/admin/catalog/products/bulk-classify', $payload)->assertSessionHas('success', 'Đã cập nhật 0 sản phẩm. 2 sản phẩm đã đúng như vậy từ trước nên giữ nguyên.')->assertSessionMissing('bulk_result');
    Event::assertDispatchedTimes(ProductUpdated::class, 2);
    expect($this->dress->fresh()->lock_version)->toBe(1);
});

it('giữ thương hiệu khi bỏ qua trường và chỉ gỡ thương hiệu khi gửi null', function () {
    $ids = [$this->shirt->id];
    $this->post('/admin/catalog/products/bulk-classify', ['ids' => $ids, 'changes' => ['category_add' => [$this->women->id]]])
        ->assertSessionHasNoErrors();
    expect($this->shirt->fresh()->brand_id)->toBe($this->urbanx->id);

    $this->post('/admin/catalog/products/bulk-classify', ['ids' => $ids, 'changes' => ['brand_id' => null]])
        ->assertSessionHasNoErrors();
    expect($this->shirt->fresh()->brand_id)->toBeNull()
        ->and($this->shirt->fresh()->primary_category_id)->toBe($this->women->id);
});

it('từ chối toàn bộ thay đổi phân loại khi mục tiêu bị trùng thao tác hoặc không tồn tại', function () {
    $ids = [$this->shirt->id];
    $this->post('/admin/catalog/products/bulk-classify', ['ids' => $ids, 'changes' => [
        'brand_id' => null,
        'category_add' => [$this->women->id],
        'category_remove' => [$this->women->id],
    ]])->assertSessionHasErrors('changes.category_remove');

    $this->post('/admin/catalog/products/bulk-classify', ['ids' => $ids, 'changes' => [
        'brand_id' => null,
        'category_add' => [$this->women->id],
        'collection_add' => [999_999],
    ]])->assertSessionHasErrors('target_id');
    $this->post('/admin/catalog/products/bulk-classify', ['ids' => $ids, 'changes' => []])->assertSessionHasErrors('changes');
    $this->post('/admin/catalog/products/bulk-classify', ['ids' => $ids, 'changes' => ['category_add' => ['target' => $this->women->id]]])
        ->assertSessionHasErrors('changes.category_add');

    expect($this->shirt->fresh()->brand_id)->toBe($this->urbanx->id)
        ->and($this->shirt->fresh()->categories()->count())->toBe(0)
        ->and($this->shirt->fresh()->lock_version)->toBe(0);
});

it('xoá hàng loạt sản phẩm chưa có đơn hàng, mọi trạng thái (luật chặn sản phẩm đã có đơn: ProductDeleteTest)', function () {
    $this->post('/admin/catalog/products/bulk-delete', ['ids' => [$this->plain->id, $this->shirt->id]])
        ->assertSessionHas('success', 'Đã xoá 2 sản phẩm.');
    expect(Product::query()->whereKey([$this->plain->id, $this->shirt->id])->exists())->toBeFalse();
});

it('sản phẩm vừa bị xoá ở nơi khác được báo trong hộp kết quả, các sản phẩm còn lại vẫn đổi', function () {
    $gone = [['label' => '#999999', 'reason' => 'Sản phẩm không còn tồn tại.', 'url' => null]];
    $ids = [$this->shirt->id, 999_999];

    $this->post('/admin/catalog/products/bulk-edit', ['ids' => $ids, 'action' => 'brand', 'target_id' => $this->lumiere->id])
        ->assertSessionHas('success', 'Đã cập nhật 1 sản phẩm.')->assertSessionHas('bulk_result.skipped', $gone);
    $this->post('/admin/catalog/products/bulk-status', ['ids' => $ids, 'status' => 'archived'])
        ->assertSessionHas('success', 'Đã chuyển 1 sản phẩm sang "Lưu trữ".')->assertSessionHas('bulk_result.skipped', $gone);
});

it('chỉ xem catalog: không có thao tác hàng loạt, gọi trực tiếp bị 403', function () {
    $this->actingAs(T::staff(['admin.access', 'catalog.view']), 'staff');

    $this->get('/admin/catalog/products')->assertInertia(fn (Assert $page) => $page
        ->where('classificationUrl', null)
        ->where('extensions.actions', fn (mixed $actions): bool => ! collect($actions)->pluck('key')->contains('delete')));
    $this->post('/admin/catalog/products/bulk-classify', ['ids' => [$this->shirt->id], 'changes' => ['brand_id' => null]])->assertForbidden();
    $this->post('/admin/catalog/products/bulk-edit', ['ids' => [$this->shirt->id], 'action' => 'brand', 'target_id' => $this->lumiere->id])->assertForbidden();
    $this->post('/admin/catalog/products/bulk-delete', ['ids' => [$this->plain->id]])->assertForbidden();
    expect($this->shirt->fresh()->brand_id)->toBe($this->urbanx->id);
});

it('báo và lọc sản phẩm thiếu dữ liệu: chưa có SKU, ảnh, danh mục, khối lượng SKU đang bán, mô tả, xuất xứ, thuộc tính khách xem được', function () {
    T::seed(function () {
        $material = Attribute::factory()->create(['code' => 'material', 'input_type' => 'text']);
        $supplier = Attribute::factory()->internal()->create(['code' => 'supplier', 'input_type' => 'text']);
        $this->dress->update(['origin_country' => 'VN']);
        $this->dress->attributeValues()->create(['attribute_id' => $material->id, 'value_text' => 'Lụa']);
        $this->shirt->attributeValues()->create(['attribute_id' => $supplier->id, 'value_text' => 'Xưởng A']);
        $this->dress->syncTranslations(['vi' => ['name' => 'Đầm', 'description' => 'Đầm lụa mềm']]);
        app(ProductOptions::class)->createVariant($this->dress, [], ['weight_gram' => 300]);
        app(ProductOptions::class)->createVariant($this->shirt, [], ['weight_gram' => null]);
        $media = Media::query()->create(['disk' => 'public', 'path' => 'media/d.jpg', 'folder' => '', 'original_name' => 'd.jpg', 'mime_type' => 'image/jpeg', 'size_bytes' => 1, 'width' => 1, 'height' => 1, 'checksum' => hash('sha256', 'd')]);
        $this->dress->commonImages()->create(['media_id' => $media->id, 'role' => 'gallery', 'position' => 1]);
        $this->shirt->variants()->sole()->gallery()->create(['media_id' => $media->id, 'role' => 'gallery', 'position' => 1]);
    });

    expect(($this->codes)(['missing' => 'image']))->toBe(['AO01', 'TUI01'])
        ->and(($this->codes)(['missing' => 'variants']))->toBe(['TUI01'])
        ->and(($this->codes)(['missing' => 'weight']))->toBe(['AO01'])
        ->and(($this->codes)(['missing' => 'category']))->toBe(['AO01', 'TUI01'])
        ->and(($this->codes)(['missing' => 'description']))->toBe(['AO01', 'TUI01'])
        ->and(($this->codes)(['missing' => 'origin']))->toBe(['AO01', 'TUI01'])
        ->and(($this->codes)(['missing' => 'attributes']))->toBe(['AO01', 'TUI01']);

    $rows = collect($this->get('/admin/catalog/products')->viewData('page')['props']['products'])->keyBy('product_code');
    expect($rows['DAM01']['missing'])->toBe([])
        ->and($rows['AO01']['missing'])->toBe(['Chưa có ảnh', 'Chưa có danh mục', 'SKU chưa nhập khối lượng (đang dùng mặc định)', 'Chưa có mô tả', 'Chưa có nước xuất xứ', 'Chưa nhập thuộc tính (chất liệu, cách giặt…)']);
    $this->get('/admin/catalog/products?missing=gia')->assertSessionHasErrors('missing');

    // Danh sách chỉ hiện icon; chi tiết ở trang sửa sản phẩm.
    $this->get("/admin/catalog/products/{$this->shirt->id}/edit")->assertInertia(fn (Assert $page) => $page->where('missing', ['Chưa có ảnh', 'Chưa có danh mục', 'SKU chưa nhập khối lượng (đang dùng mặc định)', 'Chưa có mô tả', 'Chưa có nước xuất xứ', 'Chưa nhập thuộc tính (chất liệu, cách giặt…)']));
    $this->get("/admin/catalog/products/{$this->dress->id}/edit")->assertInertia(fn (Assert $page) => $page->where('missing', []));
    $this->get('/admin/catalog/products/create')->assertInertia(fn (Assert $page) => $page->where('missing', []));
});

it('điền dữ liệu hải quan hàng loạt: ô trống giữ nguyên, bỏ dấu chấm mã HS, cùng luật với form; mã HS và mô tả chỉ có khi bán bằng tiền tệ thứ hai (ADR-061)', function () {
    $this->get('/admin/catalog/products')->assertInertia(fn (Assert $page) => $page->where('customs.abroad', false)->where('customs.countries.0.value', 'VN'));
    app(MarketSetup::class)->save('intl', ['US'], false);
    $url = route('admin.catalog.products.bulk-customs');
    $this->get('/admin/catalog/products')->assertInertia(fn (Assert $page) => $page->where('customs.url', $url)->where('customs.abroad', true));
    T::seed(fn () => $this->shirt->update(['hs_code' => '6109100000', 'origin_country' => 'CN']));
    Event::fake([ProductUpdated::class]);
    $ids = [$this->dress->id, $this->shirt->id];

    $this->post($url, ['ids' => $ids, 'origin_country' => 'VN', 'hs_code' => '', 'description' => null])->assertSessionHas('success', 'Đã cập nhật 2 sản phẩm.');
    expect($this->dress->fresh())->hs_code->toBeNull()->origin_country->toBe('VN')->lock_version->toBe(1)
        ->and($this->shirt->fresh())->hs_code->toBe('6109100000')->origin_country->toBe('VN')
        ->and($this->plain->fresh()->origin_country)->toBeNull();

    $this->post($url, ['ids' => $ids, 'hs_code' => '6109.10.00.00', 'origin_country' => 'VN'])
        ->assertSessionHas('success', 'Đã cập nhật 1 sản phẩm. 1 sản phẩm đã đúng như vậy từ trước nên giữ nguyên.');
    expect($this->dress->fresh()->hs_code)->toBe('6109100000');
    Event::assertDispatchedTimes(ProductUpdated::class, 3);

    $this->post($url, ['ids' => $ids])->assertSessionHasErrors('hs_code');
    $this->post($url, ['ids' => $ids, 'hs_code' => '61', 'origin_country' => 'XX', 'description' => 'Áo thun'])->assertSessionHasErrors(['hs_code', 'origin_country', 'description']);
    $this->actingAs(T::staff(['admin.access', 'catalog.view']), 'staff');
    $this->get('/admin/catalog/products')->assertInertia(fn (Assert $page) => $page->where('customs', null));
    $this->post($url, ['ids' => $ids, 'origin_country' => 'VN'])->assertForbidden();
});
