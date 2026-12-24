<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Search\ProductSearch;
use Modules\Catalog\Contracts\Data\ProductSearchQuery;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Pricing\Application\ListPriceSync;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Contracts\MarketSetup;

/*
| ADR-061 §3: giá để lọc và sắp xếp danh sách lưu theo cặp sản phẩm–tiền tệ.
*/

beforeEach(function () {
    app(MarketSetup::class)->save('intl', ['US'], false);
    $this->a = T::product();
    $this->b = T::product();
    $this->c = T::product();
    [$a] = P::variants($this->a, ['S']);
    [$b] = P::variants($this->b, ['S']);
    [$c] = P::variants($this->c, ['S']);
    // Thứ tự giá ngược nhau ở hai tiền tệ; C chưa có giá USD.
    P::priceList(['code' => 'base'], [$a->id => [100_000], $b->id => [200_000], $c->id => [300_000]]);
    $this->usd = P::priceList(['code' => 'base-usd', 'currency_code' => 'USD'], [$a->id => [3_000], $b->id => [1_999]]);
    T::seed(fn () => app(ListPriceSync::class)->all());
    $this->search = fn (?string $currency, array $extra = []) => app(ProductSearch::class)->search(new ProductSearchQuery(...['brandIds' => [], 'now' => now()->getTimestamp(), 'sort' => 'price_asc', 'currencyCode' => $currency, ...$extra]));
});

it('sắp xếp và khoảng giá theo tiền tệ đang xem; sản phẩm chưa có giá ở tiền tệ đó xếp cuối', function () {
    $vnd = ($this->search)(null);
    $usd = ($this->search)('USD');

    expect($vnd->productIds)->toBe([$this->a->id, $this->b->id, $this->c->id])
        ->and($vnd->facets['price'])->toBe(['min' => 100_000, 'max' => 300_000])
        ->and($usd->productIds)->toBe([$this->b->id, $this->a->id, $this->c->id])
        ->and($usd->facets['price'])->toBe(['min' => 1_999, 'max' => 3_000]);
});

it('lọc khoảng giá chỉ xét đúng tiền tệ, số đếm không lẫn cache giữa hai tiền tệ', function () {
    $filter = ['priceMin' => 1_000, 'priceMax' => 2_500];

    expect(($this->search)('USD', $filter)->productIds)->toBe([$this->b->id])
        ->and(($this->search)('USD', $filter)->total)->toBe(1)
        ->and(($this->search)('VND', $filter)->total)->toBe(0)
        ->and(($this->search)('USD', [...$filter, 'sort' => 'price_desc'])->productIds)->toBe([$this->b->id]);
});

it('gỡ giá USD thì sản phẩm mất dòng giá USD, giá VND giữ nguyên', function () {
    DB::table('prices')->where('price_list_id', $this->usd->id)->delete();
    T::seed(fn () => app(ListPriceSync::class)->forProducts([$this->a->id, $this->b->id]));

    expect(DB::table('product_listing_prices')->where('currency_code', 'USD')->count())->toBe(0)
        ->and(DB::table('product_listing_prices')->where('currency_code', 'VND')->count())->toBe(3);
});
