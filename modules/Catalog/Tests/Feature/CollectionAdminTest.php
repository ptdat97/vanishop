<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Application\Search\ProductListingProjector;
use Modules\Catalog\Application\Taxonomy\OptionTypeService;
use Modules\Catalog\Contracts\CatalogLookup;
use Modules\Catalog\Contracts\CollectionDirectory;
use Modules\Catalog\Persistence\Models\Attribute;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Persistence\Models\Mediable;
use Modules\Catalog\Persistence\Models\OptionValue;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Inventory\Events\AvailabilityChanged;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Contracts\PageCacheTags;

require_once __DIR__.'/CatalogTestHelpers.php';
require_once __DIR__.'/../../../Inventory/Tests/Feature/InventoryTestHelpers.php';
require_once __DIR__.'/../../../Pricing/Tests/Feature/PricingTestHelpers.php';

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

/**
 * Điều kiện bộ sưu tập tự động như form gửi.
 *
 * @param  list<array<string, mixed>>  $conditions
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function automaticRules(array $conditions, array $extra = []): array
{
    return ['match' => 'all', 'conditions' => $conditions, 'in_stock_only' => false, 'include' => '', 'exclude' => '', ...$extra];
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
        ->and(app(CollectionDirectory::class)->idsForProducts([$lm01, $ux01]))->toBe([$lm01 => [ProductCollection::query()->where('slug', 'he-2026')->sole()->id]])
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
    $rules = automaticRules([['type' => 'category', 'ids' => [$category->id, $otherCategory->id]], ['type' => 'brand', 'ids' => [$this->brand->id]]]);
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

    $this->put("{$base}/{$collection->id}", [...collectionPayload(''), 'rules' => automaticRules([['type' => 'brand', 'ids' => [$this->other->id]]]), 'lock_version' => 0])
        ->assertSessionHasNoErrors();
    expect($members($collection))->toBe(['UX01']);

    $this->put("{$base}/{$collection->id}", [...collectionPayload('LM02, LM01'), 'rules' => null, 'lock_version' => 1])
        ->assertSessionHasNoErrors();
    expect($collection->fresh()->rules)->toBeNull()
        ->and($collection->products()->pluck('product_code')->all())->toBe(['LM02', 'LM01']);
});

it('từ chối quy tắc trống hoặc tham chiếu sai và yêu cầu quyền quản lý khi xem trước', function () {
    $base = '/admin/catalog/collections';
    $this->postJson($base.'/preview', ['rules' => automaticRules([])])->assertUnprocessable()->assertJsonValidationErrors('rules.conditions');
    $this->postJson($base.'/preview', ['rules' => automaticRules([['type' => 'brand', 'ids' => []]])])->assertUnprocessable()
        ->assertJsonValidationErrors(['rules.conditions.0' => __('catalog::messages.collection_condition_invalid')])->assertJsonMissingValidationErrors('rules');
    $this->post($base, [...collectionPayload(''), 'rules' => automaticRules([['type' => 'brand', 'ids' => [999_999]]])])->assertSessionHasErrors('rules.conditions.0');
    $this->post($base, [...collectionPayload(''), 'rules' => automaticRules([['type' => 'new_within_days', 'days' => 400]])])->assertSessionHasErrors('rules.conditions.0.days');
    $this->post($base, [...collectionPayload(''), 'rules' => automaticRules([['type' => 'brand', 'ids' => [$this->brand->id]]], ['include' => 'LM01 KHONGCO', 'exclude' => 'LM01'])])
        ->assertSessionHasErrors(['rules.include' => __('catalog::messages.product_codes_not_found', ['codes' => 'KHONGCO'])]);
    $this->post($base, [...collectionPayload(''), 'rules' => automaticRules([['type' => 'brand', 'ids' => [$this->brand->id]]], ['include' => 'LM01', 'exclude' => 'LM01'])])
        ->assertSessionHasErrors(['rules.exclude' => __('catalog::messages.collection_include_exclude_overlap', ['codes' => 'LM01'])]);
    $this->actingAs(T::staff(['admin.access', 'catalog.view']), 'staff');
    $this->postJson($base.'/preview', ['rules' => automaticRules([['type' => 'brand', 'ids' => [$this->brand->id]]])])->assertForbidden();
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
        ->where('collection.image_media_id', $media->id)->where('productsUrl', route('admin.catalog.products.index', ['collection' => $collection->id]))->where('collection.lock_version', 1)
        ->where('collection.translations.vi.meta_title', 'Hè rực rỡ')->where('extensionSections', []));
    expect(T::seed(fn () => Mediable::query()->where(['mediable_type' => 'collection', 'mediable_id' => $collection->id])->pluck('media_id')->all()))->toBe([$media->id]);
});

it('điều kiện danh mục gồm cả danh mục con; chuyển nhánh cây cập nhật thành viên', function () {
    $dresses = Category::factory()->create();
    $maxi = Category::factory()->childOf($dresses)->create();
    $tops = Category::factory()->create();
    T::product($this->brand->id, ['product_code' => 'MAXI', 'category_ids' => [$maxi->id]]);
    T::product($this->brand->id, ['product_code' => 'TOP', 'category_ids' => [$tops->id]]);
    $base = '/admin/catalog/collections';
    $rules = automaticRules([['type' => 'category', 'ids' => [$dresses->id]]]);

    $this->postJson($base.'/preview', ['rules' => $rules])->assertOk()->assertJsonPath('total', 1)->assertJsonPath('products.0.code', 'MAXI');
    $this->post($base, [...collectionPayload(''), 'rules' => $rules])->assertSessionHasNoErrors();
    $collection = ProductCollection::query()->sole();
    expect($collection->products()->pluck('product_code')->all())->toBe(['MAXI']);

    // Chuyển "Áo" vào dưới "Đầm": sản phẩm của nhánh mới vào bộ sưu tập; chuyển "Đầm maxi" ra ngoài: rời bộ sưu tập.
    $move = fn (Category $category, ?int $parentId) => $this->put("/admin/catalog/categories/{$category->id}", [
        'slug' => $category->slug, 'parent_id' => $parentId, 'status' => 'active', 'position' => 0, 'lock_version' => $category->fresh()->lock_version,
        'translations' => ['vi' => ['name' => "Danh mục {$category->id}"]],
    ])->assertSessionHasNoErrors();
    $move($tops, $dresses->id);
    $move($maxi, null);
    expect($collection->products()->pluck('product_code')->all())->toBe(['TOP']);
});

it('xoá danh mục/thương hiệu: gỡ id khỏi điều kiện bộ sưu tập; chặn khi đó là điều kiện duy nhất của nhóm', function () {
    $dresses = Category::factory()->create();
    $skirts = Category::factory()->create();
    $empty = Brand::factory()->create();
    T::product($this->brand->id, ['product_code' => 'DRESS', 'category_ids' => [$dresses->id]]);
    $base = '/admin/catalog/collections';
    $this->post($base, [...collectionPayload(''), 'rules' => automaticRules([['type' => 'category', 'ids' => [$dresses->id, $skirts->id]], ['type' => 'brand', 'ids' => [$this->brand->id, $empty->id]]])])->assertSessionHasNoErrors();
    $this->post($base, [...collectionPayload(''), 'slug' => 'chan-vay', 'translations' => ['vi' => ['name' => 'Chân váy']], 'rules' => automaticRules([['type' => 'category', 'ids' => [$skirts->id]]])])->assertSessionHasNoErrors();
    [$both, $onlySkirts] = ProductCollection::query()->orderBy('id')->get()->all();

    $this->delete("/admin/catalog/categories/{$skirts->id}")->assertSessionHasErrors(['category' => __('catalog::messages.used_by_collection_rules', ['collections' => 'Chân váy'])]);
    $this->assertDatabaseHas('categories', ['id' => $skirts->id]);

    $onlySkirts->delete();
    $this->delete("/admin/catalog/categories/{$skirts->id}")->assertSessionHasNoErrors();
    $this->delete("/admin/catalog/brands/{$empty->id}")->assertSessionHasNoErrors();
    expect($both->fresh()->rules['conditions'])->toEqual([['type' => 'category', 'ids' => [$dresses->id]], ['type' => 'brand', 'ids' => [$this->brand->id]]])
        ->and($both->fresh()->lock_version)->toBe(2)
        ->and($both->products()->pluck('product_code')->all())->toBe(['DRESS']);
});

it('điều kiện thuộc tính và tuỳ chọn (theo nhóm màu), khớp bất kỳ hoặc tất cả, thêm/loại tay ưu tiên hơn điều kiện', function () {
    [$material, $silk, $linen] = T::seed(function () {
        $material = Attribute::factory()->create(['code' => 'material', 'input_type' => 'select', 'is_filterable' => true]);

        return [$material, $material->values()->create(['code' => 'silk']), $material->values()->create(['code' => 'linen'])];
    });
    $silkWhite = T::product($this->brand->id, ['product_code' => 'SILKWHITE', 'attributes' => [$material->id => $silk->id]]);
    T::product($this->brand->id, ['product_code' => 'SILK', 'attributes' => [$material->id => $silk->id]]);
    T::product($this->brand->id, ['product_code' => 'LINEN', 'attributes' => [$material->id => $linen->id]]);
    $white = T::product($this->brand->id, ['product_code' => 'WHITE']);
    P::variants($silkWhite, ['S']);
    P::variants($white, ['S']);
    $colorTypeId = (int) DB::table('option_types')->where('code', 'color')->value('id');
    $conditions = [['type' => 'attribute', 'attribute_id' => $material->id, 'ids' => [$silk->id]], ['type' => 'option', 'option_type_id' => $colorTypeId, 'tokens' => ['white']]];
    $base = '/admin/catalog/collections';
    $this->get($base.'/create')->assertInertia(fn (Assert $page) => $page
        ->where('ruleOptions.attributes.0.values', [['id' => $silk->id, 'label' => 'silk'], ['id' => $linen->id, 'label' => 'linen']])
        ->where('ruleOptions.options', fn (mixed $options) => collect($options)->firstWhere('id', $colorTypeId)['values'] === [['id' => 'white', 'label' => __('catalog::labels.color_family.white')]]));

    $this->post($base, [...collectionPayload(''), 'rules' => automaticRules($conditions, ['match' => 'any', 'include' => 'LM01', 'exclude' => 'SILK'])])->assertSessionHasNoErrors();
    $collection = ProductCollection::query()->sole();
    $members = fn (): array => $collection->products()->pluck('product_code')->sort()->values()->all();
    expect($members())->toBe(['LM01', 'SILKWHITE', 'WHITE']);
    $this->assertDatabaseHas('product_facet_values', ['product_id' => $white->id, 'facet' => 'collection', 'token' => (string) $collection->id]);
    $this->get("{$base}/{$collection->id}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('collection.rules.include', 'LM01')->where('collection.rules.exclude', 'SILK')->where('collection.rules.match', 'any'));

    $this->put("{$base}/{$collection->id}", [...collectionPayload(''), 'rules' => automaticRules($conditions, ['include' => 'LM01']), 'lock_version' => 0])->assertSessionHasNoErrors();
    expect($members())->toBe(['LM01', 'SILKWHITE']);
});

it('sản phẩm mới trong N ngày rời bộ sưu tập khi quá hạn qua lệnh hằng ngày', function () {
    $this->post('/admin/catalog/collections', [...collectionPayload(''), 'rules' => automaticRules([['type' => 'new_within_days', 'days' => 7]])])->assertSessionHasNoErrors();
    $collection = ProductCollection::query()->sole();
    expect($collection->products()->count())->toBe(3);

    $this->travel(8)->days();
    $fresh = T::product($this->brand->id, ['product_code' => 'NEW01']);
    $this->artisan('vani:catalog:refresh-collections')->assertSuccessful();

    expect($collection->products()->pluck('product_code')->all())->toBe(['NEW01']);
    $this->assertDatabaseMissing('product_facet_values', ['facet' => 'collection', 'token' => (string) $collection->id, 'product_id' => T::seed(fn () => Product::where('product_code', 'LM01')->value('id'))]);
    $this->assertDatabaseHas('product_facet_values', ['facet' => 'collection', 'token' => (string) $collection->id, 'product_id' => $fresh->id]);
});

it('chỉ còn hàng: sản phẩm vào/ra bộ sưu tập khi tồn kho đổi', function () {
    $product = T::product($this->brand->id, ['product_code' => 'STOCK01']);
    [$variant] = P::variants($product, ['S']);
    $location = I::location();
    $this->post('/admin/catalog/collections', [...collectionPayload(''), 'rules' => automaticRules([['type' => 'brand', 'ids' => [$this->brand->id]]], ['in_stock_only' => true])])->assertSessionHasNoErrors();
    $collection = ProductCollection::query()->sole();
    expect($collection->products()->count())->toBe(0);

    I::stock($location, $variant->id, 5);
    event(new AvailabilityChanged([$variant->id]));
    expect($collection->products()->pluck('product_code')->all())->toBe(['STOCK01']);
    $this->assertDatabaseHas('product_facet_values', ['facet' => 'collection', 'token' => (string) $collection->id, 'product_id' => $product->id]);

    I::stock($location, $variant->id, 0);
    event(new AvailabilityChanged([$variant->id]));
    expect($collection->products()->count())->toBe(0);
    $this->assertDatabaseMissing('product_facet_values', ['facet' => 'collection', 'token' => (string) $collection->id, 'product_id' => $product->id]);
});

it('chuyển điều kiện dạng cũ (danh mục + thương hiệu) sang danh sách điều kiện', function () {
    $collection = T::seed(fn () => ProductCollection::query()->create(['slug' => 'cu', 'status' => 'active', 'position' => 0]));
    DB::table('collections')->where('id', $collection->id)->update(['rules' => json_encode(['category_ids' => [], 'brand_ids' => [$this->brand->id]])]);

    (require base_path('modules/Catalog/Persistence/Database/migrations/2026_12_16_180000_convert_collection_rules_to_conditions.php'))->up();

    expect($collection->fresh()->rules)->toEqual(['match' => 'all', 'conditions' => [['type' => 'brand', 'ids' => [$this->brand->id]]], 'in_stock_only' => false, 'include' => [], 'exclude' => []]);
});

it('chặn xoá thuộc tính hoặc loại tuỳ chọn đang là điều kiện bộ sưu tập', function () {
    [$material, $silk] = T::seed(function () {
        $material = Attribute::factory()->create(['input_type' => 'select', 'is_filterable' => true]);

        return [$material, $material->values()->create(['code' => 'silk'])];
    });
    $fabric = T::seed(fn () => OptionValue::factory()->create(['code' => 'cotton']));
    $base = '/admin/catalog/collections';
    $this->post($base, [...collectionPayload(''), 'rules' => automaticRules([['type' => 'attribute', 'attribute_id' => $material->id, 'ids' => [$silk->id]]])])->assertSessionHasNoErrors();
    $this->post($base, [...collectionPayload(''), 'slug' => 'vai', 'translations' => ['vi' => ['name' => 'Vải']], 'rules' => automaticRules([['type' => 'option', 'option_type_id' => $fabric->option_type_id, 'tokens' => ['cotton']]])])->assertSessionHasNoErrors();

    $this->delete("/admin/catalog/attributes/{$material->id}")->assertSessionHasErrors(['attribute' => __('catalog::messages.used_by_collection_rules', ['collections' => 'Hè 2026'])]);
    $this->delete("/admin/catalog/option-types/{$fabric->option_type_id}")->assertSessionHasErrors(['option_type' => __('catalog::messages.used_by_collection_rules', ['collections' => 'Vải'])]);
    $this->assertDatabaseHas('attributes', ['id' => $material->id]);
    $this->assertDatabaseHas('option_types', ['id' => $fabric->option_type_id]);

    ProductCollection::query()->delete();
    $this->delete("/admin/catalog/attributes/{$material->id}")->assertSessionHasNoErrors();
    $this->delete("/admin/catalog/option-types/{$fabric->option_type_id}")->assertSessionHasNoErrors();
});

it('điều kiện khoảng giá theo giá bán thật: sale đang chạy đưa sản phẩm vào, hết sale thì rời bộ sưu tập', function () {
    $onSale = T::product($this->brand->id, ['product_code' => 'SALE01']);
    $cheap = T::product($this->brand->id, ['product_code' => 'CHEAP01']);
    $dear = T::product($this->brand->id, ['product_code' => 'DEAR01']);
    [$onSaleVariant] = P::variants($onSale, ['S']);
    [$cheapVariant] = P::variants($cheap, ['S']);
    [$dearVariant] = P::variants($dear, ['S']);
    P::priceList(['code' => 'base'], [$onSaleVariant->id => [500_000], $cheapVariant->id => [200_000], $dearVariant->id => [400_000]]);
    P::priceList(['code' => 'sale', 'type' => 'sale', 'priority' => 10, 'ends_at' => now()->addHour()], [$onSaleVariant->id => [250_000]]);
    $base = '/admin/catalog/collections';

    $this->post($base, [...collectionPayload(''), 'rules' => automaticRules([['type' => 'price', 'min' => 300_000, 'max' => 100_000]])])->assertSessionHasErrors('rules.conditions.0');
    $this->post($base, [...collectionPayload(''), 'rules' => automaticRules([['type' => 'price', 'min' => null, 'max' => null]])])->assertSessionHasErrors('rules.conditions.0');
    $this->post($base, [...collectionPayload(''), 'rules' => automaticRules([['type' => 'price', 'min' => 100_000, 'max' => 300_000]])])->assertSessionHasNoErrors();
    $collection = ProductCollection::query()->sole();
    expect($collection->rules['conditions'])->toEqual([['type' => 'price', 'min' => 100_000, 'max' => 300_000]])
        ->and($collection->products()->pluck('product_code')->sort()->values()->all())->toBe(['CHEAP01', 'SALE01']);

    $this->artisan('vani:pricing:sync-sale-prices')->assertSuccessful();
    $this->travel(2)->hours();
    $this->artisan('vani:pricing:sync-sale-prices')->assertSuccessful();

    expect($collection->products()->pluck('product_code')->all())->toBe(['CHEAP01']);
    $this->assertDatabaseMissing('product_facet_values', ['facet' => 'collection', 'token' => (string) $collection->id, 'product_id' => $onSale->id]);
});

it('dựng lại sản phẩm chỉ tính lại bộ sưu tập có điều kiện dùng trường đã đổi', function () {
    $dresses = Category::factory()->create();
    $product = T::product($this->brand->id, ['product_code' => 'SCOPE01']);
    $base = '/admin/catalog/collections';
    foreach (range(1, 8) as $index) {
        $this->post($base, [...collectionPayload(''), 'slug' => "brand-{$index}", 'rules' => automaticRules([['type' => 'brand', 'ids' => [$this->other->id]]])])->assertSessionHasNoErrors();
    }
    $this->post($base, [...collectionPayload(''), 'slug' => 'dam', 'rules' => automaticRules([['type' => 'category', 'ids' => [$dresses->id]]])])->assertSessionHasNoErrors();
    $byCategory = ProductCollection::query()->where('slug', 'dam')->sole();
    $refreshed = function (Closure $change) use ($product): array {
        $collections = [];
        DB::listen(function (mixed $query) use (&$collections): void {
            if (str_contains(str_replace('`', '"', $query->sql), 'from "collection_product" where "collection_id" = ?')) {
                $collections[] = $query->bindings[0];
            }
        });
        $change();
        app(ProductListingProjector::class)->project($product->id);

        return array_values(array_unique($collections));
    };

    expect($refreshed(fn () => null))->toBe([]);
    expect($refreshed(fn () => DB::table('category_product')->insert(['category_id' => $dresses->id, 'product_id' => $product->id])))->toBe([$byCategory->id])
        ->and($byCategory->products()->pluck('product_code')->all())->toBe(['SCOPE01']);
    expect($refreshed(fn () => DB::table('products')->where('id', $product->id)->update(['status' => 'draft'])))->toHaveCount(9)
        ->and($byCategory->products()->count())->toBe(0);
});

it('mã lọc tuỳ chọn đổi: điều kiện bộ sưu tập đổi theo; xoá giá trị gỡ mã, chặn khi điều kiện hết mã', function () {
    $product = T::product($this->brand->id, ['product_code' => 'TOKEN01']);
    [$variant] = P::variants($product, ['S']);
    $color = $variant->valueOf('color');
    $size = $variant->valueOf('size');
    $spare = T::seed(fn () => OptionValue::factory()->size()->create(['code' => 'XXS']));
    $base = '/admin/catalog/collections';
    $this->post($base, [...collectionPayload(''), 'rules' => automaticRules([['type' => 'option', 'option_type_id' => $color->option_type_id, 'tokens' => ['white']]])])->assertSessionHasNoErrors();
    $this->post($base, [...collectionPayload(''), 'slug' => 'size', 'translations' => ['vi' => ['name' => 'Size']], 'rules' => automaticRules([['type' => 'option', 'option_type_id' => $size->option_type_id, 'tokens' => [$size->filter_token, 'XXS']]])])->assertSessionHasNoErrors();
    $this->post($base, [...collectionPayload(''), 'slug' => 'xxs', 'translations' => ['vi' => ['name' => 'XXS']], 'rules' => automaticRules([['type' => 'option', 'option_type_id' => $size->option_type_id, 'tokens' => ['XXS']]])])->assertSessionHasNoErrors();
    [$byColor, $bySize, $onlySpare] = ProductCollection::query()->orderBy('id')->get()->all();
    $options = app(OptionTypeService::class);
    $save = fn (OptionValue $value, array $changes) => T::seed(fn () => $options->saveValue($value->type, [
        'code' => $value->code, 'group' => $value->group, 'hex' => $value->hex, 'family' => $value->family, 'position' => $value->position, 'translations' => [], ...$changes,
    ], $value));
    $tokens = fn (ProductCollection $collection): array => $collection->fresh()->rules['conditions'][0]['tokens'];

    $save($color, ['family' => 'black']);
    $save($size, ['code' => 'SMALL']);

    expect($tokens($byColor))->toBe(['black'])
        ->and($byColor->products()->pluck('product_code')->all())->toBe(['TOKEN01'])
        ->and($tokens($bySize))->toBe(['SMALL', 'XXS'])
        ->and($bySize->products()->pluck('product_code')->all())->toBe(['TOKEN01']);

    expect(fn () => T::seed(fn () => $options->deleteValue($spare)))->toThrow(ValidationException::class);
    $this->assertDatabaseHas('option_values', ['id' => $spare->id]);
    $this->assertDatabaseHas('collections', ['id' => $onlySpare->id]);

    $onlySpare->delete();
    T::seed(fn () => $options->deleteValue(OptionValue::query()->findOrFail($spare->id)));
    expect($tokens($bySize))->toBe(['SMALL']);
});

it('CatalogLookup trả cặp ảnh bìa của bộ sưu tập đang hiển thị; ẩn hoặc chưa có ảnh thì không có mặt; trang dùng ảnh làm mới khi catalog đổi', function () {
    $media = fn (string $name): int => Media::query()->create(['disk' => 'public', 'path' => "media/{$name}.jpg", 'folder' => '', 'original_name' => "{$name}.jpg", 'mime_type' => 'image/jpeg', 'size_bytes' => 1, 'width' => 1, 'height' => 1, 'checksum' => hash('sha256', $name)])->id;
    [$wide, $tall] = [$media('wide'), $media('tall')];
    $create = fn (string $slug, array $attributes): int => T::seed(fn () => ProductCollection::query()->create(['slug' => $slug, 'status' => 'active', 'position' => 0, ...$attributes])->id);
    $both = $create('both', ['image_media_id' => $wide, 'image_mobile_media_id' => $tall]);
    $desktop = $create('desktop', ['image_media_id' => $wide]);
    $hidden = $create('hidden', ['image_media_id' => $wide, 'status' => 'hidden']);
    $plain = $create('plain', []);

    expect(app(CatalogLookup::class)->collectionCovers([$both, $desktop, $hidden, $plain]))
        ->toBe([$both => ['desktop' => $wide, 'mobile' => $tall], $desktop => ['desktop' => $wide]])
        ->and(app(CatalogLookup::class)->collectionCovers([]))->toBe([])
        ->and(app(PageCacheTags::class)->tags(50))->toContain(PageCacheTags::CATALOG_TAXONOMY);
});
