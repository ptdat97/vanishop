<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Collections\CollectionRules;
use Modules\Catalog\Application\Search\ListingCacheVersion;
use Modules\Catalog\Application\Search\ProductListingProjector;
use Modules\Catalog\Contracts\ListingAvailability;
use Modules\Catalog\Contracts\ListPrices;
use Modules\Shared\Support\StoreCurrency;

/**
 * Ghi giá niêm yết thấp nhất (Pricing), "còn hàng" (Inventory) vào read model `product_listing` và giá bán thấp nhất theo tiền
 * tệ (Pricing) vào `product_listing_prices` — bản sao chỉ để lọc và
 * sắp xếp trang danh sách. Không tăng `lock_version`: không phải thao tác sửa sản phẩm, không được làm form sản phẩm đang
 * mở báo "bản ghi đã đổi". Sản phẩm chưa có dòng read model (chưa dựng) thì bỏ qua — ProductListingProjector giữ nguyên các
 * cột này khi dựng lại. Giá bán / "còn hàng" đổi thì bộ sưu tập tự động có điều kiện khoảng giá / "chỉ còn hàng" tính
 * lại cho đúng các sản phẩm đó.
 */
final class ProductListPrices implements ListingAvailability, ListPrices
{
    public function setMinimums(array $minimumByProduct): void
    {
        $this->write('list_price_min', $minimumByProduct, fn (?int $value): ?int => $value);
    }

    public function setSaleMinimums(array $minimumByProduct, string $currencyCode): void
    {
        if ($minimumByProduct === []) {
            return;
        }
        $listed = DB::table('product_listing')->whereIn('product_id', array_keys($minimumByProduct))->pluck('product_id')->map(fn (mixed $id): int => (int) $id)->all();
        $current = DB::table('product_listing_prices')->where('currency_code', $currencyCode)->whereIn('product_id', $listed)->pluck('sale_price_min', 'product_id');
        $rows = [];
        $removed = [];
        foreach ($listed as $productId) {
            $value = $minimumByProduct[$productId];
            if ($value === null) {
                if ($current->has($productId)) {
                    $removed[] = $productId;
                }
            } elseif (! $current->has($productId) || (int) $current->get($productId) !== $value) {
                $rows[] = ['product_id' => $productId, 'currency_code' => $currencyCode, 'sale_price_min' => $value];
            }
        }
        if ($rows === [] && $removed === []) {
            return;
        }
        if ($rows !== []) {
            DB::table('product_listing_prices')->upsert($rows, ['product_id', 'currency_code'], ['sale_price_min']);
        }
        if ($removed !== []) {
            DB::table('product_listing_prices')->where('currency_code', $currencyCode)->whereIn('product_id', $removed)->delete();
        }
        app(ListingCacheVersion::class)->bump();
        if ($currencyCode === StoreCurrency::code()) {
            $this->refreshCollections([...array_column($rows, 'product_id'), ...$removed], 'price');
        }
    }

    public function setInStock(array $inStockByProduct): void
    {
        $this->refreshCollections($this->write('in_stock', $inStockByProduct, fn (bool $value): bool => $value), 'stock');
    }

    /**
     * Bộ sưu tập tự động có điều kiện dùng cột vừa đổi tính lại cho đúng các sản phẩm đó.
     *
     * @param  list<int>  $changed
     * @param  string  $field  trường theo {@see CollectionRules::fields()}
     */
    private function refreshCollections(array $changed, string $field): void
    {
        if ($changed === []) {
            return;
        }
        $touched = app(CollectionRules::class)->refreshChanged(array_fill_keys($changed, [$field]));
        app(ProductListingProjector::class)->projectLater($touched); // ghi lại facet bộ sưu tập của sản phẩm vào/ra
    }

    /**
     * @param  array<int, mixed>  $byProduct
     * @return list<int> sản phẩm có giá trị đổi
     */
    private function write(string $column, array $byProduct, \Closure $cast): array
    {
        if ($byProduct === []) {
            return [];
        }
        $current = DB::table('product_listing')->whereIn('product_id', array_keys($byProduct))->pluck($column, 'product_id');
        $changed = [];
        foreach ($byProduct as $productId => $value) {
            if (! $current->has($productId)) {
                continue;
            }
            $before = $current->get($productId);
            $value = $cast($value);
            if (($before === null ? null : (is_bool($value) ? (bool) $before : (int) $before)) !== $value) {
                DB::table('product_listing')->where('product_id', $productId)->update([$column => $value]);
                $changed[] = (int) $productId;
            }
        }
        if ($changed !== []) {
            app(ListingCacheVersion::class)->bump(); // cache số đếm/facet của trang danh sách hết hiệu lực
        }

        return $changed;
    }
}
