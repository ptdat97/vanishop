<?php

use Modules\Catalog\Persistence\Models\Variant;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Application\Tax\NoTax;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\TaxCalculator;
use Modules\Pricing\Persistence\Models\Price;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/../../modules/Pricing/Tests/Feature/PricingTestHelpers.php';

/*
| Cửa hàng chọn nhập giá chưa thuế (`TaxCalculator::priceEntryRateBp()` > 0): ô giá bán hiện và nhận giá chưa thuế, dữ liệu
| gửi đi là giá đã gồm thuế; mở lại rồi lưu không cộng thuế lần nữa.
*/

beforeEach(function () {
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage', 'pricing.view', 'pricing.manage']), 'staff');
    $this->app->instance(TaxCalculator::class, new class implements TaxCalculator
    {
        public function code(): string
        {
            return NoTax::CODE;
        }

        public function calculate(TotalsContext $context): array
        {
            return [];
        }

        public function shippingRateBp(TotalsContext $context): int
        {
            return 0;
        }

        public function priceEntryRateBp(): int
        {
            return 1_000;
        }
    });
});

it('form sản phẩm: gõ giá chưa thuế → lưu giá đã gồm thuế; mở lại, lưu việc khác thì giá giữ nguyên', function () {
    $price = '[data-single-variant] input[aria-label="Giá bán (niêm yết)"]';
    $amount = fn (): int => T::seed(fn () => (int) Price::query()->where('variant_id', Variant::query()->where('sku', 'LM-VAT-01')->value('id'))->value('amount'));

    $page = visit('/admin/catalog/products/create');
    $page->type('form input >> nth=0', 'Áo thuế')
        ->type('form > div:last-child input >> nth=0', 'LM-VAT-01')
        ->type('form > div:last-child input >> nth=1', 'ao-thue')
        ->assertSeeIn('[data-single-variant] [data-price-entry-hint] >> nth=0', 'Nhập giá chưa thuế')
        ->type($price, '300000')
        ->assertValue($price, '300.000')
        ->assertSeeIn('[data-single-variant]', 'Khách trả 330.000 ₫')
        ->click('[data-form-save]')
        ->assertSee('Sửa: LM-VAT-01')
        ->assertValue($price, '300.000')
        ->assertNoJavaScriptErrors();
    expect($amount())->toBe(330_000);

    $page->fill('form input >> nth=0', 'Áo thuế đổi tên')
        ->click($price)
        ->click('[data-form-save]')
        ->assertSee('Đã lưu')
        ->assertValue($price, '300.000');
    expect($amount())->toBe(330_000);
});

it('danh sách sản phẩm: sửa nhanh giá cũng nhập giá chưa thuế', function () {
    $product = T::product(null, ['product_code' => 'VAT02']);
    [$variant] = P::variants($product, ['S']);
    P::priceList(['code' => 'base'], [$variant->id => [330_000]]);
    $input = "#base-price-{$product->id}";

    visit('/admin/catalog/products')
        ->click('td button >> text=Sửa')
        ->assertValue($input, '300.000')
        ->clear($input)->type($input, '400000')
        ->assertSee('Khách trả 440.000 ₫')
        ->click("form:has({$input}) button[type=submit]")
        ->assertNotPresent($input)
        ->assertNoJavaScriptErrors();

    expect(T::seed(fn () => (int) Price::query()->where('variant_id', $variant->id)->value('amount')))->toBe(440_000);
});

it('ma trận biến thể: áp giá hàng loạt nhận giá chưa thuế, lưu giá đã gồm thuế', function () {
    $product = T::product(null, ['product_code' => 'VAT03']);
    $variants = P::variants($product);
    P::priceList(['code' => 'base'], [$variants[0]->id => [110_000]]);

    visit("/admin/catalog/products/{$product->id}/edit")
        ->click('[data-open-variants]')
        ->click('[aria-label="Trường cần áp"]')
        ->click('[role="option"] >> text=Giá: Giá bán (niêm yết)')
        ->type('input[aria-label="Giá trị"]', '300000')
        ->assertSee('Khách trả 330.000 ₫')
        ->click('button >> text="Áp dụng"')
        ->assertValue('input[aria-label="Giá bán (niêm yết)"] >> nth=1', '300.000')
        ->click('[role="dialog"] button >> text="Lưu"')
        ->assertSee('Đã lưu')
        ->assertNoJavaScriptErrors();

    expect(T::seed(fn () => Price::query()->whereIn('variant_id', array_column($variants, 'id'))->pluck('amount')->map(fn ($amount): int => (int) $amount)->all()))->toBe([330_000, 330_000]);
});
