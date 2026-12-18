<?php

use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Application\Search\ProductListingProjector;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Inventory\Events\AvailabilityChanged;
use Modules\Shared\Application\PageCache\BatchedPageCacheInvalidator;
use Modules\Shared\Application\PageCache\PageCacheTagVersions;
use Modules\Storefront\Application\PageCache\PageCacheStore;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Dữ liệu động trên cache trang (ADR-051): không lưu bản cũ với phiên bản tag mới, sản phẩm rời danh sách, trang nhiều sản
| phẩm, số lượt đọc store mỗi lần render.
*/

beforeEach(function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    ['s' => $this->s, 'brand' => $this->brand] = C::store();
    $this->product = '/san-pham/'.$this->s->product->slug;
    Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->getTimestamp(), 3600);
    $this->runBatch = fn () => $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    ($this->runBatch)();
});

it('tag vừa đổi phiên bản, listener của lô xoá chưa chạy: trang render từ trước không lưu được với phiên bản mới', function () {
    $store = app(PageCacheStore::class);
    $generation = $store->generation();

    app(PageCacheTagVersions::class)->rotate(['product:1']);

    expect($store->put('vani:page:test', 'giá cũ', 200, [], ['product:1'], now()->addHour()->getTimestamp(), $generation))->toBeFalse()
        ->and($store->get('vani:page:test'))->toBeNull();
});

it('sản phẩm chuyển danh mục, thương hiệu hoặc rời bộ sưu tập: xoá cả trang của nhóm cũ', function () {
    $product = $this->s->product;
    $old = T::seed(fn () => Brand::factory()->create());
    DB::table('products')->where('id', $product->id)->update(['brand_id' => $old->id]);
    app(ProductListingProjector::class)->project($product->id);
    DB::table('product_facet_values')->insert([
        ['facet' => 'category', 'token' => '901', 'product_id' => $product->id],
        ['facet' => 'collection', 'token' => '902', 'product_id' => $product->id],
    ]);
    ($this->runBatch)();

    DB::table('products')->where('id', $product->id)->update(['brand_id' => $this->brand->id]);
    app(ProductListingProjector::class)->project($product->id);

    expect(app(BatchedPageCacheInvalidator::class)->pending())
        ->toContain("brand:{$old->id}", "brand:{$this->brand->id}", 'category:901', 'collection:902', "product:{$product->id}");
});

it('trang có quá nhiều sản phẩm (dùng tag thô) vẫn render lại khi tồn của sản phẩm đổi', function () {
    config(['vanishop.storefront.page_cache.max_product_tags' => 0]);
    $this->get($this->product)->assertHeader('X-Vani-Cache', 'MISS');
    $this->get($this->product)->assertHeader('X-Vani-Cache', 'HIT');

    event(new AvailabilityChanged([$this->s->id]));
    ($this->runBatch)();

    $this->get($this->product)->assertHeader('X-Vani-Cache', 'MISS');
});

it('trang MISS đọc khoá thế hệ tối đa hai lần: trước khi render và ngay trước khi lưu', function () {
    $reads = 0;
    Event::listen([CacheHit::class, CacheMissed::class], function (CacheHit|CacheMissed $event) use (&$reads): void {
        $reads += $event->key === 'vani:page-cache:generation' ? 1 : 0;
    });

    $this->get($this->product)->assertHeader('X-Vani-Cache', 'MISS');

    expect($reads)->toBeLessThanOrEqual(2);
});
