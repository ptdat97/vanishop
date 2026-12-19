<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Catalog\Application\AdminQueries;
use Modules\Catalog\Application\Products\ProductDuplicator;
use Modules\Catalog\Application\Products\VariantComponentEditor;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\VariantComponents;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/../../../Pricing/Tests/Feature/PricingTestHelpers.php';

/*
| Thẻ "Set gồm các món" ở trang sửa sản phẩm (ADR-059, đợt 3).
*/
beforeEach(function () {
    $brand = Brand::factory()->create();
    $this->topProduct = T::product($brand->id, ['name' => 'Áo lụa']);
    [$this->topM, $this->topL] = P::variants($this->topProduct, ['M', 'L']);
    $this->skirtProduct = T::product($brand->id, ['name' => 'Váy lụa', 'status' => 'draft']);
    [$this->skirt] = P::variants($this->skirtProduct, ['F']);
    $this->setProduct = T::product($brand->id, ['name' => 'Set lụa']);
    [$this->setM, $this->setL] = P::variants($this->setProduct, ['M', 'L']);

    $this->url = "/admin/catalog/products/{$this->setProduct->id}";
    $this->items = [
        ['quantity' => 1, 'picks' => [$this->setM->id => $this->topM->id, $this->setL->id => $this->topL->id]],
        ['quantity' => 2, 'picks' => [$this->setM->id => $this->skirt->id, $this->setL->id => $this->skirt->id]],
    ];
    $this->admin = T::staff(['admin.access', 'catalog.view', 'catalog.manage', 'pricing.manage']);
    $this->recipe = fn (Variant $variant): array => array_column(app(VariantComponents::class)->of([$variant->id])[$variant->id] ?? [], 'quantity', 'variantId');
});

it('lưu món cho mọi SKU của set trong một lần, đọc lại đúng bảng dòng × cột', function () {
    $this->actingAs($this->admin, 'staff')->put("{$this->url}/set", ['items' => $this->items, 'discount_percent' => 10])->assertSessionHasNoErrors();

    expect(($this->recipe)($this->setM))->toBe([$this->topM->id => 1, $this->skirt->id => 2])
        ->and(($this->recipe)($this->setL))->toBe([$this->topL->id => 1, $this->skirt->id => 2])
        ->and(app(VariantComponents::class)->discounts([$this->setM->id, $this->setL->id, $this->topM->id]))->toBe([$this->setM->id => 10, $this->setL->id => 10]);

    $this->get("{$this->url}/edit")->assertInertia(fn (AssertableInertia $page) => $page
        ->count('product.set.rows', 2)
        ->count('product.set.items', 2)
        ->where('product.set.items.0.name', 'Áo lụa')
        ->where("product.set.items.0.picks.{$this->setL->id}", $this->topL->id)
        ->where('product.set.items.1.quantity', 2)
        ->where('product.set.discount_percent', 10)
        ->where('canManagePrices', true));

    $this->put("{$this->url}/set", ['items' => []])->assertSessionHasNoErrors();
    expect(($this->recipe)($this->setM))->toBe([])
        ->and(app(VariantComponents::class)->discounts([$this->setM->id]))->toBe([]);
});

it('SKU đang bán thiếu món hoặc một SKU ở hai món: không lưu SKU nào; SKU ngừng bán được để trống', function () {
    $this->actingAs($this->admin, 'staff');
    $missing = $this->items;
    $missing[0]['picks'][$this->setL->id] = null;
    $this->put("{$this->url}/set", ['items' => $missing])->assertSessionHasErrors(['components' => __('catalog::messages.set_incomplete', ['sku' => $this->setL->sku])]);

    $twice = $this->items;
    $twice[0]['picks'][$this->setM->id] = $this->skirt->id;
    $this->put("{$this->url}/set", ['items' => $twice])->assertSessionHasErrors(['components' => __('catalog::messages.set_component_duplicate', ['sku' => $this->setM->sku])]);
    expect(DB::table('variant_components')->count())->toBe(0);

    Variant::query()->whereKey($this->setL->id)->update(['status' => 'inactive']);
    $missing[1]['picks'][$this->setL->id] = null;
    $this->put("{$this->url}/set", ['items' => $missing])->assertSessionHasNoErrors();
    expect(($this->recipe)($this->setM))->toHaveCount(2)->and(($this->recipe)($this->setL))->toBe([]);
});

it('tìm món: gồm bản nháp, bỏ chính sản phẩm set và các set khác', function () {
    skipOnMysqlSearch();
    T::seed(fn () => app(VariantComponentEditor::class)->replace($this->setM->id, [$this->topM->id => 1]));
    $other = T::product($this->setProduct->brand_id, ['name' => 'Set lụa khác']);
    P::variants($other, ['M']);

    $response = $this->actingAs($this->admin, 'staff')->getJson("/admin/catalog/products/{$other->id}/set/candidates?q=lụa")->assertOk();
    expect(array_column($response->json('data'), 'name'))->toEqualCanonicalizing(['Áo lụa', 'Váy lụa']);

    $top = collect($response->json('data'))->firstWhere('name', 'Áo lụa');
    expect(array_column($top['variants'], 'id'))->toBe([$this->topM->id, $this->topL->id])
        ->and($top['variants'][0]['options'])->toHaveCount(2);
});

it('người không có quyền giá vẫn sửa được món nhưng giữ nguyên cách tính giá; không có quyền sản phẩm thì bị chặn', function () {
    T::seed(fn () => app(VariantComponentEditor::class)->replace($this->setM->id, [$this->topM->id => 1], 15));

    $this->actingAs(T::staff(), 'staff')->put("{$this->url}/set", ['items' => $this->items, 'discount_percent' => 90])->assertSessionHasNoErrors();
    expect(app(VariantComponents::class)->discounts([$this->setM->id, $this->setL->id]))->toBe([$this->setM->id => 15, $this->setL->id => 15]);

    $this->actingAs(T::staff(['admin.access', 'catalog.view']), 'staff');
    $this->put("{$this->url}/set", ['items' => []])->assertForbidden();
    $this->getJson("{$this->url}/set/candidates")->assertForbidden();
});

it('nhân bản sản phẩm set chép các món và cách tính giá', function () {
    T::seed(fn () => app(VariantComponentEditor::class)->replace($this->setM->id, [$this->topM->id => 1, $this->skirt->id => 2], 20));
    $copy = T::seed(fn () => app(ProductDuplicator::class)->duplicate($this->setProduct->fresh(), 'SET-COPY', 'Set lụa mới'));

    $components = app(VariantComponents::class);
    $sets = $components->of($copy->variants()->pluck('id')->all());
    expect($sets)->toHaveCount(1)
        ->and(array_column(array_values($sets)[0], 'quantity', 'variantId'))->toBe([$this->topM->id => 1, $this->skirt->id => 2])
        ->and($components->discounts(array_keys($sets)))->toBe([array_key_first($sets) => 20]);
});

it('khối lượng set cộng từ các món, trừ khi nhập riêng; bộ lọc thiếu khối lượng bỏ qua set', function () {
    Variant::query()->whereKey($this->topM->id)->update(['weight_gram' => 180]);
    Variant::query()->whereKey($this->skirt->id)->update(['weight_gram' => 250]);
    Variant::query()->whereKey($this->setL->id)->update(['weight_gram' => 400]);
    T::seed(fn () => app(VariantComponentEditor::class)->replace($this->setM->id, [$this->topM->id => 1, $this->skirt->id => 2]));
    $weight = fn (): int => app(CatalogReader::class)->sellableVariants([$this->setM->id], 'vi', now()->getTimestamp())[$this->setM->id]->weightGram;

    expect($weight())->toBe(680)
        ->and(app(AdminQueries::class)->missingData([$this->setProduct->id])[$this->setProduct->id])->not->toContain('weight');

    Variant::query()->whereKey($this->setM->id)->update(['weight_gram' => 700]);
    expect($weight())->toBe(700);
});
