<?php

use Illuminate\Support\Facades\Cache;
use Modules\Catalog\Application\Products\ProductInput;
use Modules\Catalog\Application\Products\ProductService;
use Modules\Catalog\Domain\ProductStatus;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Application\PageCache\BatchedPageCacheInvalidator;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| "Set gồm" ở trang sản phẩm và Storefront API (ADR-059, đợt 3).
*/
beforeEach(function () {
    ['s' => $this->topS, 'm' => $this->topM, 'brand' => $brand, 'location' => $location] = C::store();
    $this->skirtProduct = T::product($brand->id, ['name' => 'Chân váy xoè']);
    [$this->skirt] = P::variants($this->skirtProduct, ['F']);
    I::stock($location, $this->skirt->id, 10);
    ['S' => $this->setS, 'M' => $this->setM] = C::sets($brand, [
        'S' => [$this->topS->id => 1, $this->skirt->id => 2],
        'M' => [$this->topM->id => 1, $this->skirt->id => 2],
    ]);
    $this->set = Product::query()->findOrFail($this->setS->product_id);
    $this->page = "/san-pham/{$this->set->slug}";
    $this->hide = fn (Product $product) => T::seed(fn () => app(ProductService::class)->changeStatus($product->id, ProductStatus::Draft));
});

it('Storefront API: mỗi SKU của set kèm các món; món của sản phẩm đang ẩn không có slug; SKU thường rỗng', function () {
    ($this->hide)($this->skirtProduct);
    $variants = collect($this->getJson("/api/storefront/v1/products/{$this->set->slug}")->assertOk()->json('data.variants'))->keyBy('sku');

    expect($variants[$this->setM->sku]['components'])->toHaveCount(2)
        ->and($variants[$this->setM->sku]['components'][0])->toMatchArray(['sku' => $this->topM->sku, 'name' => 'Đầm lụa', 'slug' => $this->topM->product->slug, 'quantity' => 1])
        ->and($variants[$this->setM->sku]['components'][1])->toMatchArray(['sku' => $this->skirt->sku, 'name' => 'Chân váy xoè', 'slug' => null, 'quantity' => 2])
        ->and($variants[$this->setM->sku]['price']['amount']['amount'])->toBe(400_000)
        ->and($variants[$this->setM->sku]['availability'])->toBe('in_stock');

    $single = $this->getJson("/api/storefront/v1/products/{$this->topS->product->slug}")->assertOk()->json('data.variants');
    expect(array_column($single, 'components'))->toBe([[], []]);
});

it('trang sản phẩm: danh sách món theo biến thể; chưa chọn cỡ thì ẩn cỡ của món; sản phẩm thường không có khối này', function () {
    $this->get("{$this->page}?sku={$this->setM->sku}")->assertOk()
        ->assertSee(__('theme::product.set_contents'))
        ->assertSee('Chân váy xoè')->assertSee('× 2')
        ->assertSee('data-set-variant="'.$this->setS->id.'"  hidden', false)
        ->assertDontSee('data-set-contents  data-unselected', false);
    $this->get($this->page)->assertOk()->assertSee('data-set-contents  data-unselected', false);

    $this->get("/san-pham/{$this->topS->product->slug}")->assertOk()->assertDontSee('data-set-contents', false);
});

it('cache trang set làm mới khi món đổi tên', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->getTimestamp(), 3600);
    $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    $this->get($this->page);
    $this->get($this->page)->assertHeader('X-Vani-Cache', 'HIT');

    $product = $this->skirtProduct->fresh();
    T::seed(fn () => app(ProductService::class)->update($product, new ProductInput(
        productCode: $product->product_code, slug: $product->slug, status: ProductStatus::Active, translations: ['vi' => ['name' => 'Chân váy chữ A']], brandId: $product->brand_id,
    ), $product->lock_version));
    $this->artisan('vani:page-cache:invalidate')->assertSuccessful();

    $this->get($this->page)->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Chân váy chữ A');
});
