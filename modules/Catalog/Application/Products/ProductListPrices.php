<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Collections\CollectionRules;
use Modules\Catalog\Application\Search\ListingCacheVersion;
use Modules\Catalog\Application\Search\ProductListingProjector;
use Modules\Catalog\Contracts\ListingAvailability;
use Modules\Catalog\Contracts\ListPrices;

/**
 * Ghi giá niêm yết thấp nhất (Pricing) và "còn hàng" (Inventory) vào read model `product_listing` — bản sao chỉ để lọc và
 * sắp xếp trang danh sách. Không tăng `lock_version`: không phải thao tác sửa sản phẩm, không được làm form sản phẩm đang
 * mở báo "bản ghi đã đổi". Sản phẩm chưa có dòng read model (chưa dựng) thì bỏ qua — ProductListingProjector giữ nguyên hai
 * cột này khi dựng lại. "Còn hàng" đổi thì bộ sưu tập tự động có "chỉ còn hàng" tính lại cho đúng các sản phẩm đó.
 */
final class ProductListPrices implements ListingAvailability, ListPrices
{
    public function setMinimums(array $minimumByProduct): void
    {
        $this->write('list_price_min', $minimumByProduct, fn (?int $value): ?int => $value);
    }

    public function setInStock(array $inStockByProduct): void
    {
        $changed = $this->write('in_stock', $inStockByProduct, fn (bool $value): bool => $value);
        if ($changed === []) {
            return;
        }
        $touched = app(CollectionRules::class)->refreshProducts($changed, fn (array $rules): bool => CollectionRules::usesStock($rules));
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
