<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Collections;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Domain\ProductStatus;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Shared\Contracts\PageCacheInvalidator;

final class CollectionRules
{
    public function __construct(private readonly PageCacheInvalidator $cache) {}

    /**
     * @param  array{category_ids?: list<int>, brand_ids?: list<int>}  $rules
     * @return array{total: int, products: list<array{code: string, name: string|null}>}
     */
    public function preview(array $rules): array
    {
        $matching = $this->matching($rules);

        return [
            'total' => $matching->count(),
            'products' => $matching->with('translations')->orderBy('products.product_code')->limit(20)->get()
                ->map(fn (Product $product): array => ['code' => $product->product_code, 'name' => $product->translate('name')])->all(),
        ];
    }

    /**
     * @param  array{category_ids?: list<int>, brand_ids?: list<int>}  $rules
     * @return Builder<Product>
     */
    private function matching(array $rules): Builder
    {
        $categories = $rules['category_ids'] ?? [];
        $brands = $rules['brand_ids'] ?? [];

        return Product::query()->where('products.status', ProductStatus::Active->value)
            ->when($categories === [] && $brands === [], fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query->whereRaw('1 = 0'))
            ->when($brands !== [], fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query->whereIntegerInRaw('products.brand_id', $brands))
            ->when($categories !== [], fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query->whereExists(fn (\Illuminate\Contracts\Database\Query\Builder $membership) => $membership
                ->selectRaw('1')->from('category_product')->whereColumn('category_product.product_id', 'products.id')
                ->whereIntegerInRaw('category_product.category_id', $categories)));
    }

    /**
     * @param  list<int>  $productIds
     */
    public function refreshProducts(array $productIds): void
    {
        foreach (ProductCollection::query()->whereNotNull('rules')->orderBy('id')->sharedLock()->get(['id', 'rules']) as $collection) {
            $this->refresh($collection, $productIds);
        }
    }

    /**
     * @param  list<int>|null  $productIds
     * @return list<int>
     */
    public function refresh(ProductCollection $collection, ?array $productIds = null): array
    {
        if ($collection->rules === null) {
            return [];
        }

        $scope = DB::table('collection_product')->where('collection_id', $collection->id)
            ->when($productIds !== null, fn (\Illuminate\Contracts\Database\Query\Builder $pivot) => $pivot->whereIntegerInRaw('product_id', $productIds));
        $before = $scope->pluck('product_id')->map('intval')->all();
        $matching = $this->matching($collection->rules)
            ->when($productIds !== null, fn (Builder $query) => $query->whereIntegerInRaw('products.id', $productIds))
            ->pluck('products.id')->map('intval')->all();

        $removed = array_values(array_diff($before, $matching));
        $added = array_values(array_diff($matching, $before));
        if ($removed !== []) {
            $scope->whereIntegerInRaw('product_id', $removed)->delete();
        }
        foreach (array_chunk($added, 500) as $batch) {
            DB::table('collection_product')->insertOrIgnore(array_map(fn (int $id): array => [
                'collection_id' => $collection->id, 'product_id' => $id, 'position' => 0,
            ], $batch));
        }

        if ($added !== [] || $removed !== []) {
            $this->cache->invalidate('collection:'.$collection->id);
        }

        return [...$added, ...$removed];
    }
}
