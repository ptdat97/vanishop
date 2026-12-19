<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Application\Products\VariantComponentEditor;
use Modules\Catalog\Application\Products\VariantUsages;
use Modules\Catalog\Contracts\VariantComponents;
use Modules\Catalog\Events\ProductUpdated;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/../../../Inventory/Tests/Feature/InventoryTestHelpers.php';

beforeEach(function () {
    $brand = Brand::factory()->create();
    [$this->top] = P::variants(T::product($brand->id), ['M']);
    [$this->skirt] = P::variants(T::product($brand->id), ['M']);
    [$this->set, $this->setL] = P::variants(T::product($brand->id), ['M', 'L']);
    $this->save = fn (int $variantId, array $components) => T::seed(fn () => app(VariantComponentEditor::class)->replace($variantId, $components));
    $this->rejected = function (int $variantId, array $components, string $key, array $replace = []): void {
        expect(fn () => ($this->save)($variantId, $components))->toThrow(ValidationException::class, __("catalog::messages.{$key}", $replace));
    };
});

it('lưu món của set theo thứ tự, thay cả danh sách, ghi nhật ký và báo sản phẩm đổi', function () {
    Event::fake([ProductUpdated::class]);
    ($this->save)($this->set->id, [$this->skirt->id => 1, $this->top->id => 2]);

    $components = app(VariantComponents::class)->of([$this->set->id, $this->top->id]);
    expect(array_keys($components))->toBe([$this->set->id])
        ->and(array_map(fn (mixed $component) => [$component->variantId, $component->quantity, $component->active], $components[$this->set->id]))
        ->toBe([[$this->skirt->id, 1, true], [$this->top->id, 2, true]])
        ->and(app(VariantComponents::class)->setsContaining([$this->top->id]))->toBe([$this->set->id])
        ->and(DB::table('audit_logs')->where('action', 'catalog.variant.components_changed')->count())->toBe(1);
    Event::assertDispatched(ProductUpdated::class, fn (ProductUpdated $event): bool => $event->productId === $this->set->product_id);

    ($this->save)($this->set->id, []);
    expect(app(VariantComponents::class)->of([$this->set->id]))->toBe([]);
});

it('từ chối set lồng set (cả hai chiều), SKU cùng sản phẩm, số lượng sai, SKU không tồn tại', function () {
    ($this->save)($this->set->id, [$this->top->id => 1]);

    ($this->rejected)($this->skirt->id, [$this->set->id => 1], 'set_component_is_set', ['sku' => $this->set->sku]);
    ($this->rejected)($this->top->id, [$this->skirt->id => 1], 'set_is_component', ['sku' => $this->top->sku]);
    ($this->rejected)($this->set->id, [$this->setL->id => 1], 'set_component_same_product', ['sku' => $this->setL->sku]);
    ($this->rejected)($this->set->id, [$this->skirt->id => 0], 'set_component_quantity', ['sku' => $this->skirt->sku, 'max' => 99]);
    ($this->rejected)($this->set->id, [999_999 => 1], 'set_component_missing');

    expect(app(VariantComponents::class)->of([$this->set->id])[$this->set->id])->toHaveCount(1);
});

it('SKU đã có tồn không chuyển thành set; SKU đang là món của set không xoá được', function () {
    I::stock(I::location(), $this->setL->id, 3);
    ($this->rejected)($this->setL->id, [$this->top->id => 1], 'set_has_stock', ['sku' => $this->setL->sku]);

    ($this->save)($this->set->id, [$this->top->id => 1]);
    expect(app(VariantUsages::class)->usedBy([$this->top->id, $this->skirt->id]))->toBe(['set_component' => [$this->top->id]]);
});
