<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Products\ProductOptions;
use Modules\Catalog\Application\Products\VariantComponentEditor;
use Modules\Catalog\Contracts\VariantComponents;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\OptionValue;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/../../modules/Inventory/Tests/Feature/InventoryTestHelpers.php';

/*
| Set bán một SKU (ADR-059) trên trình duyệt thật: tạo set có gợi ý SKU theo cỡ ở Admin; "Set gồm" đổi theo cỡ ở trang sản phẩm.
*/
beforeEach(function () {
    $brand = Brand::factory()->create();
    [$this->s, $this->m] = T::seed(fn () => [OptionValue::factory()->size()->create(['code' => 'S', 'position' => 0]), OptionValue::factory()->size()->create(['code' => 'M', 'position' => 1])]);
    $sized = function (string $name) use ($brand): array {
        $product = T::product($brand->id, ['name' => $name]);
        T::optionValues($product, $this->s, $this->m);

        return [$product, T::seed(fn () => array_map(fn (OptionValue $size) => app(ProductOptions::class)->createVariant($product, [$size->id], ['sku' => $product->product_code.'-'.$size->code]), [$this->s, $this->m]))];
    };
    [$this->topProduct, [$this->topS, $this->topM]] = $sized('Áo lụa');
    [$this->setProduct, [$this->setS, $this->setM]] = $sized('Set lụa');
    P::priceList(['code' => 'base'], [$this->topS->id => [300_000], $this->topM->id => [320_000]]);
});

it('Admin: thêm món thì SKU cùng cỡ được điền sẵn, lưu kèm giá tự tính; giá mới hiện ngay', function () {
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage', 'pricing.view', 'pricing.manage']), 'staff');
    $page = visit("/admin/catalog/products/{$this->setProduct->id}/edit")
        ->assertSee('Set gồm các món');

    $page->type('[data-product-set] input[role=combobox]', 'Áo')
        ->click("[role=option]:has-text('Áo lụa')")
        ->assertSeeIn('[data-product-set] table', 'Áo lụa')
        ->assertValue('[data-product-set] input[role=combobox]', '')
        ->assertScript("[...document.querySelectorAll('[data-product-set] tbody [role=combobox]')].map((select) => select.textContent.trim()).join()", $this->s->label().','.$this->m->label())
        ->check('[data-set-automatic-price]')
        ->clear('[data-set-discount]')->type('[data-set-discount]', '10')
        ->click('[data-set-save]')
        ->assertMissing('[data-set-save]')
        ->assertNoJavaScriptErrors();

    $components = app(VariantComponents::class)->of([$this->setS->id, $this->setM->id]);
    expect($components[$this->setS->id][0]->variantId)->toBe($this->topS->id)
        ->and($components[$this->setM->id][0]->variantId)->toBe($this->topM->id)
        ->and(DB::table('prices')->where('variant_id', $this->setM->id)->value('amount'))->toBe(288_000);
});

it('trang sản phẩm: "Set gồm" đổi theo cỡ đang chọn; chưa chọn thì không in cỡ của món', function () {
    $location = I::location();
    foreach ([$this->topS, $this->topM] as $variant) {
        I::stock($location, $variant->id, 5);
    }
    T::seed(fn () => app(VariantComponentEditor::class)->replaceAll($this->setProduct->id, [$this->setS->id => [$this->topS->id => 1], $this->setM->id => [$this->topM->id => 2]], 0));

    $visible = fn (string $selector): string => "[...document.querySelectorAll('{$selector}')].filter((node) => node.checkVisibility()).length";
    $page = visit("/san-pham/{$this->setProduct->slug}")
        ->assertSee('Set gồm')
        ->assertScript($visible('[data-set-variant]'), 1)
        ->assertScript($visible('[data-set-variant] li span.text-xs'), 0);

    $page->click('fieldset[data-option-axis="size"] label:has(input[value="M"])')
        ->assertScript("[...document.querySelectorAll('[data-set-variant]:not([hidden])')].map((list) => list.dataset.setVariant).join()", (string) $this->setM->id)
        ->assertScript($visible('[data-set-variant] li span.text-xs'), 1)
        ->assertSeeIn('[data-set-contents]', '× 2')
        ->assertNoJavaScriptErrors();
});
