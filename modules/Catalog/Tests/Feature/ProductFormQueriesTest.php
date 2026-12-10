<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Tests\Support\QueryLog;

require_once __DIR__.'/CatalogTestHelpers.php';
require_once __DIR__.'/../../../Pricing/Tests/Feature/PricingTestHelpers.php';

/*
| Form sửa sản phẩm: SKU dùng lại chính sản phẩm đang sửa (trục, vị trí giá trị đã nạp) — không nạp lại sản phẩm cho
| SKU, trục/vị trí giá trị mỗi thứ một lần; thứ tự và nhãn SKU theo thứ tự trục của sản phẩm.
*/

it('form sửa sản phẩm không nạp lại sản phẩm cho SKU, đọc trục một lần; SKU theo thứ tự trục, nhãn màu / size', function () {
    $product = T::product();
    $first = P::variants($product, ['S', 'M']);
    $second = P::variants($product, ['L']);
    $this->actingAs(T::staff(), 'staff');
    $expected = collect([...$first, ...$second])->map(fn (Variant $variant): Variant => $variant->fresh(['optionValues']))
        ->map(fn (Variant $variant): array => ['sku' => $variant->sku, 'values' => $variant->optionValues->sortBy('option_type_id')->pluck('id')->values()->all()]);

    DB::enableQueryLog();
    $response = $this->get("/admin/catalog/products/{$product->id}/edit")->assertOk();
    $queries = QueryLog::queries();
    $count = fn (string $table): int => count(array_filter($queries, fn (string $sql): bool => (bool) preg_match('/^select .* from "'.$table.'"/', $sql)));

    // Sản phẩm: route binding (`where "id" = ?`), không nạp lại theo lô cho SKU (`where "products"."id" in`).
    expect(count(array_filter($queries, fn (string $sql): bool => (bool) preg_match('/^select \* from "products" where "products"."id" in \([^)]*\)$/', $sql))))->toBe(0)
        ->and($count('product_options'))->toBe(1)
        ->and($count('product_option_values'))->toBe(1);

    $response->assertInertia(function (Assert $page) use ($expected): void {
        $variants = $page->toArray()['props']['product']['variants'];
        expect(array_column($variants, 'sku'))->toBe($expected->pluck('sku')->all())
            ->and(array_column($variants, 'values'))->toBe($expected->pluck('values')->all());
        foreach ($variants as $variant) {
            expect($variant['label'])->toMatch('#^.+ / .+$#');
        }
    });
});
