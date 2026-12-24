<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Search;

use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Collections\CollectionRules;
use Modules\Catalog\Domain\VariantStatus;
use Modules\Catalog\Events\ProductListingProjected;
use Modules\Shared\Contracts\PageCacheInvalidator;

/**
 * Ghi read model của trang danh sách (db-refactor §4.3): `product_listing` (một dòng mỗi sản phẩm — trạng thái, khung giờ,
 * thương hiệu, ngày tạo) và `product_facet_values` (danh mục gồm danh mục cha, bộ sưu tập, giá trị thuộc tính, mã lọc của
 * giá trị tuỳ chọn trên SKU đang bán). Use case của Catalog gọi `project()` trong transaction của mình; `deferring()` gom
 * nhiều lần gọi (ma trận SKU, nhập file) thành một lần dựng cuối.
 *
 * Không đụng `list_price_min`, `product_listing_prices` (Pricing ghi qua ListPrices) và `in_stock` (Inventory ghi qua
 * ListingAvailability): dựng lại giữ nguyên các cột này. Sau khi dựng phát `ProductListingProjected` (sau commit) để Inventory tính lại `in_stock`.
 */
final class ProductListingProjector
{
    private const int CHUNK = 500;

    /** @var array<int, true>|null id chờ dựng khi đang trong deferring() */
    private ?array $pending = null;

    /**
     * @param  int|list<int>  $productIds
     */
    public function project(int|array $productIds): void
    {
        $ids = array_values(array_unique(array_map('intval', (array) $productIds)));
        if ($ids === []) {
            return;
        }
        if ($this->pending !== null) {
            $this->pending += array_fill_keys($ids, true);

            return;
        }
        $scopes = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $scopes += array_fill_keys(DB::transaction(fn (): array => $this->rebuild($chunk), 3), true);
        }
        app(ListingCacheVersion::class)->bump();
        // Trang của nhóm sản phẩm vừa rời (phân trang, số đếm, bộ lọc đổi); nhóm mới do listener của event bên dưới xoá.
        app(PageCacheInvalidator::class)->invalidate(...array_map('strval', array_keys($scopes)));
        event(new ProductListingProjected($ids));
    }

    /**
     * Như `project()` cho thay đổi có thể chạm rất nhiều sản phẩm: tối đa một lô dựng ngay (trong transaction hiện tại),
     * nhiều hơn thì đẩy RebuildProductListingJob theo lô sau commit — trang danh sách cập nhật trễ vài giây.
     *
     * @param  list<int>  $productIds
     */
    public function projectLater(array $productIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $productIds)));
        if (count($ids) <= self::CHUNK) {
            $this->project($ids);

            return;
        }
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            RebuildProductListingJob::dispatch($chunk)->afterCommit();
        }
    }

    /**
     * Chạy `$work`, gom mọi `project()` bên trong thành một lần dựng khi `$work` xong (lồng nhau: lớp ngoài cùng dựng).
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function deferring(Closure $work): mixed
    {
        if ($this->pending !== null) {
            return $work();
        }
        $this->pending = [];
        try {
            $result = $work();
            $ids = array_keys($this->pending);
        } finally {
            $this->pending = null;
        }
        $this->project($ids);

        return $result;
    }

    /**
     * Sản phẩm có SKU mang giá trị của một loại tuỳ chọn (đổi mã/kiểu hiển thị của loại).
     *
     * @return list<int>
     */
    public function productsUsingOptionType(int $optionTypeId): array
    {
        return DB::table('product_options')->where('option_type_id', $optionTypeId)->distinct()->pluck('product_id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * @return list<int>
     */
    public function productsUsingOptionValue(int $optionValueId): array
    {
        return DB::table('variant_option_values')->join('variants', 'variants.id', '=', 'variant_option_values.variant_id')
            ->where('variant_option_values.option_value_id', $optionValueId)->distinct()->pluck('variants.product_id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * Sản phẩm gắn trực tiếp với danh mục (hoặc cây con) — facet danh mục lưu cả danh mục cha nên đổi cây phải dựng lại.
     *
     * @param  list<int>  $categoryIds
     * @return list<int>
     */
    public function productsInCategories(array $categoryIds): array
    {
        return $categoryIds === [] ? [] : DB::table('category_product')->whereIn('category_id', $categoryIds)->distinct()->pluck('product_id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * Read model của các sản phẩm trước khi dựng lại: trường mà điều kiện bộ sưu tập đọc, và bộ sưu tập đang chứa.
     *
     * @param  list<int>  $productIds
     * @return array<int, array{listing: array{status: string, brand_id: int|null, created_at: string|null}, facets: array<string, list<string>>, collections: list<string>}>
     */
    private function snapshot(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        $snapshot = [];
        foreach (DB::table('product_listing')->whereIn('product_id', $productIds)->get(['product_id', 'status', 'brand_id', 'created_at']) as $row) {
            $snapshot[(int) $row->product_id] = ['listing' => $this->listingFields($row), 'facets' => [], 'collections' => []];
        }
        foreach (DB::table('product_facet_values')->whereIn('product_id', $productIds)->get(['product_id', 'facet', 'token']) as $row) {
            if (! isset($snapshot[(int) $row->product_id])) {
                continue;
            }
            if ($row->facet === 'collection') {
                $snapshot[(int) $row->product_id]['collections'][] = (string) $row->token;
            } else {
                $snapshot[(int) $row->product_id]['facets'][(string) $row->facet][] = (string) $row->token;
            }
        }

        return $snapshot;
    }

    /**
     * Tag cache trang của danh mục (gồm cha), bộ sưu tập, thương hiệu đang chứa sản phẩm trước khi dựng lại.
     *
     * @param  array<int, array{listing: array{status: string, brand_id: int|null, created_at: string|null}, facets: array<string, list<string>>, collections: list<string>}>  $before
     * @return list<string>
     */
    private function pageScopes(array $before): array
    {
        $tags = [];
        foreach ($before as $product) {
            if ($product['listing']['brand_id'] !== null) {
                $tags['brand:'.$product['listing']['brand_id']] = true;
            }
            foreach ($product['facets']['category'] ?? [] as $id) {
                $tags['category:'.$id] = true;
            }
            foreach ($product['collections'] as $id) {
                $tags['collection:'.$id] = true;
            }
        }

        return array_keys($tags);
    }

    /**
     * Trường đổi theo sản phẩm, theo cách gọi của {@see CollectionRules::fields()}: sản phẩm chưa có dòng hoặc đổi trạng thái
     * → mọi bộ sưu tập xét lại; còn lại so thương hiệu, ngày tạo và từng nhóm facet.
     *
     * @param  array<int, array{listing: array{status: string, brand_id: int|null, created_at: string|null}, facets: array<string, list<string>>, collections: list<string>}>  $before
     * @param  Collection<int, \stdClass>  $products
     * @param  array<string, array{facet: string, token: string, product_id: int}>  $rows
     * @return array<int, list<string>>
     */
    private function changedFields(array $before, Collection $products, array $rows): array
    {
        $after = [];
        foreach ($rows as $row) {
            $after[$row['product_id']][$row['facet']][] = $row['token'];
        }
        $changed = [];
        foreach ($products as $product) {
            $id = (int) $product->id;
            $old = $before[$id] ?? null;
            $now = $this->listingFields($product);
            if ($old === null || $old['listing']['status'] !== $now['status']) {
                $changed[$id] = [CollectionRules::ANY_FIELD];

                continue;
            }
            $fields = [];
            if ($old['listing']['brand_id'] !== $now['brand_id']) {
                $fields[] = 'brand';
            }
            if ($old['listing']['created_at'] !== $now['created_at']) {
                $fields[] = 'created_at';
            }
            $facets = $after[$id] ?? [];
            foreach (array_unique([...array_keys($old['facets']), ...array_keys($facets)]) as $facet) {
                $oldTokens = $old['facets'][$facet] ?? [];
                $newTokens = $facets[$facet] ?? [];
                sort($oldTokens);
                sort($newTokens);
                if ($oldTokens !== $newTokens) {
                    $fields[] = (string) $facet;
                }
            }
            $changed[$id] = $fields;
        }

        return $changed;
    }

    /**
     * @return array{status: string, brand_id: int|null, created_at: string|null}
     */
    private function listingFields(object $row): array
    {
        return [
            'status' => (string) $row->status,
            'brand_id' => $row->brand_id === null ? null : (int) $row->brand_id,
            'created_at' => $row->created_at === null ? null : Carbon::parse($row->created_at)->toDateTimeString(),
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return list<string> tag cache trang của nhóm chứa sản phẩm trước khi dựng lại
     */
    private function rebuild(array $ids): array
    {
        $products = DB::table('products')->whereIn('id', $ids)->get(['id', 'status', 'published_from', 'published_to', 'brand_id', 'created_at']);
        $found = $products->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $before = $this->snapshot($ids);
        $scopes = $this->pageScopes($before);

        DB::table('product_facet_values')->whereIn('product_id', $ids)->delete();
        if (($gone = array_diff($ids, $found)) !== []) {
            DB::table('product_listing')->whereIn('product_id', $gone)->delete();
        }
        if ($found === []) {
            return $scopes;
        }

        $now = now();
        DB::table('product_listing')->upsert($products->map(fn (object $product): array => [
            'product_id' => (int) $product->id,
            'status' => (string) $product->status,
            'published_from' => $product->published_from,
            'published_to' => $product->published_to,
            'brand_id' => $product->brand_id === null ? null : (int) $product->brand_id,
            'created_at' => $product->created_at ?? $now,
        ])->all(), ['product_id'], ['status', 'published_from', 'published_to', 'brand_id', 'created_at']);

        $rows = [];
        $add = function (string $facet, string $token, int $productId) use (&$rows): void {
            $rows["{$facet}\0{$token}\0{$productId}"] = ['facet' => $facet, 'token' => $token, 'product_id' => $productId];
        };
        foreach (DB::table('category_product')->join('categories', 'categories.id', '=', 'category_product.category_id')
            ->whereIn('category_product.product_id', $found)->get(['category_product.product_id', 'categories.path']) as $row) {
            foreach (array_filter(explode('/', (string) $row->path)) as $categoryId) {
                $add('category', $categoryId, (int) $row->product_id);
            }
        }
        foreach (DB::table('product_attribute_values')->whereIn('product_id', $found)->whereNotNull('attribute_value_id')
            ->get(['product_id', 'attribute_id', 'attribute_value_id']) as $row) {
            $add("attribute:{$row->attribute_id}", (string) $row->attribute_value_id, (int) $row->product_id);
        }
        foreach (DB::table('variants')
            ->join('variant_option_values as vov', 'vov.variant_id', '=', 'variants.id')
            ->join('option_values as ov', 'ov.id', '=', 'vov.option_value_id')
            ->join('option_types as ot', 'ot.id', '=', 'vov.option_type_id')
            ->whereIn('variants.product_id', $found)->where('variants.status', VariantStatus::Active->value)
            ->whereNotNull('ov.filter_token')->where('ov.filter_token', '!=', '')
            ->distinct()->get(['variants.product_id', 'ot.code', 'ov.filter_token']) as $row) {
            $add("option:{$row->code}", (string) $row->filter_token, (int) $row->product_id);
        }
        foreach (array_chunk(array_values($rows), 1000) as $chunk) {
            DB::table('product_facet_values')->insert($chunk);
        }

        // Bộ sưu tập tự động đánh giá trên facet vừa ghi (danh mục, thuộc tính, tuỳ chọn) — nên chạy sau, rồi ghi facet bộ sưu tập.
        // Chỉ bộ sưu tập có điều kiện dùng trường đã đổi của sản phẩm.
        app(CollectionRules::class)->refreshChanged($this->changedFields($before, $products, $rows));
        $collections = [];
        foreach (DB::table('collection_product')->whereIn('product_id', $found)->get(['product_id', 'collection_id']) as $row) {
            $collections[] = ['facet' => 'collection', 'token' => (string) $row->collection_id, 'product_id' => (int) $row->product_id];
        }
        foreach (array_chunk($collections, 1000) as $chunk) {
            DB::table('product_facet_values')->insert($chunk);
        }

        return $scopes;
    }
}
