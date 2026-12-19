<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use InvalidArgumentException;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\Variant;

/**
 * Danh mục, sản phẩm và ảnh từ catalog dùng cho nội dung demo.
 */
final class DemoCatalog
{
    /**
     * @param  list<string>  $skus
     * @return array<string, int> SKU => id, giữ thứ tự truyền vào
     */
    public static function variantIds(array $skus): array
    {
        $ids = Variant::query()->whereIn('sku', $skus)->pluck('id', 'sku');

        return array_combine($skus, array_map(fn (string $sku): int => (int) ($ids[$sku] ?? throw new InvalidArgumentException("Không có SKU demo {$sku}.")), $skus));
    }

    /** @return list<int> mẫu đang bán, theo thứ tự tạo */
    public static function productIds(): array
    {
        return Product::query()->where('product_code', 'like', 'VS-%')->where('status', 'active')->whereNotIn('product_code', [DemoProducts::SCHEDULED])->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    public static function categoryId(string $slug): ?int
    {
        return Category::query()->where('slug', $slug)->first(['id'])?->id;
    }

    /**
     * @param  list<string>  $codes
     * @return array<string, int>
     */
    public static function activeProductIdsByCode(array $codes): array
    {
        return Product::query()->whereIn('product_code', $codes)->where('status', 'active')->pluck('id', 'product_code')->all();
    }

    /**
     * Mã sản phẩm → id ảnh theo thứ tự, chỉ sản phẩm "Vani Studio" đang bán.
     *
     * @return array<string, list<int>>
     */
    public static function byProduct(): array
    {
        $result = [];
        $products = Product::query()->where('product_code', 'like', 'VS-%')->where('status', 'active')->whereNotIn('product_code', [DemoProducts::SCHEDULED])->with('commonImages')->orderBy('id')->get();
        foreach ($products as $product) {
            $ids = $product->commonImages->pluck('media_id')->all();
            if ($ids !== []) {
                $result[$product->product_code] = $ids;
            }
        }

        return $result;
    }

    /**
     * Ảnh đầu tiên của N sản phẩm đầu.
     *
     * @return list<int>
     */
    public static function covers(int $count, int $offset = 0): array
    {
        return array_slice(array_map(fn (array $ids): int => $ids[0], array_values(self::byProduct())), $offset, $count);
    }
}
