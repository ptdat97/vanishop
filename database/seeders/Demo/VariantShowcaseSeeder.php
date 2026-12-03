<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Modules\Catalog\Application\Search\ProductListingProjector;
use Modules\Catalog\Contracts\CatalogImporter;
use Modules\Catalog\Contracts\Data\ProductImport;
use Modules\Catalog\Domain\VariantStatus;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Inventory\Contracts\StockImporter;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Pricing\Contracts\PriceImporter;
use Modules\Shared\Support\StoreLocale;

/**
 * Sản phẩm minh hoạ bộ chọn biến thể của trang sản phẩm (ProductVariantPicker.vue, storefront §4c): Màu × Size, mỗi màu
 * một bộ ảnh riêng (lấy từ các nhóm ảnh demo khác nhau, nên đổi màu thì gallery đổi hẳn) và đủ các trạng thái để bấm thử:
 * - `Đen / M` hết hàng → gạch ngang, chọn vào thì nút mua khoá "Hết hàng";
 * - `Be / S` còn 2 → "Sắp hết hàng";
 * - `Xanh navy / XL` ngừng bán → khi đang chọn XL, ô navy nét đứt (không có tổ hợp), chọn navy thì bỏ size XL;
 * - size XL giá cao hơn → giá đổi theo SKU.
 * Chạy sau OrderSeeder để đơn demo không trừ tồn của các SKU này. Chạy lại không tạo trùng (tồn/giá chỉ ghi khi chưa có).
 */
final class VariantShowcaseSeeder extends Seeder
{
    public const PRODUCT_CODE = 'VS-BO-CHON';

    public const SLUG = 'dam-lua-nhieu-mau-demo-bo-chon';

    private const COLORS = [
        ['code' => 'BLK', 'name' => 'Đen', 'hex' => '#111111', 'family' => 'black'],
        ['code' => 'BEI', 'name' => 'Be', 'hex' => '#D8C3A5', 'family' => 'beige'],
        ['code' => 'NAV', 'name' => 'Xanh navy', 'hex' => '#1F2A44', 'family' => 'blue'],
    ];

    private const SIZES = ['S', 'M', 'L', 'XL'];

    private const PRICE = 690_000;

    private const PRICE_XL = 740_000;

    private const STOCK = 10;

    /** Mã giá trị (màu-size) → tồn khác mặc định. */
    private const STOCK_EXCEPTIONS = ['BLK-M' => 0, 'BEI-S' => 2];

    /** Tổ hợp ngừng bán (không có trên bộ chọn). */
    private const DISCONTINUED = 'NAV-XL';

    public function __construct(
        private readonly PhotoLibrary $photos,
        private readonly CatalogImporter $catalog,
        private readonly PriceImporter $prices,
        private readonly StockImporter $stock,
        private readonly ProductListingProjector $listing,
    ) {}

    public function run(): void
    {
        $groups = $this->photos->groups((string) (config('vanishop.demo.images') ?: __DIR__.'/photos'));
        // Mỗi màu một nhóm ảnh (ít nhóm hơn số màu: chỉ dùng số màu có ảnh, tối thiểu hai).
        $colors = array_slice(self::COLORS, 0, max(2, min(count(self::COLORS), count($groups))));
        $exists = Product::query()->where('product_code', self::PRODUCT_CODE)->exists();
        $resizer = new ImageResizer((int) config('vanishop.demo.image_max', 1600));
        $temporary = storage_path('app/tmp/demo-showcase-'.Str::lower((string) Str::ulid()));

        try {
            $result = $this->catalog->upsertProduct(new ProductImport(
                productCode: self::PRODUCT_CODE,
                slug: self::SLUG,
                translations: [StoreLocale::default() => [
                    'name' => 'Đầm lụa nhiều màu (demo bộ chọn)',
                    'description' => 'Sản phẩm minh hoạ bộ chọn biến thể: đổi màu thì ảnh đổi theo; Đen size M hết hàng, Be size S sắp hết, Xanh navy không có size XL, size XL giá cao hơn. Dữ liệu demo.',
                ]],
                brand: CatalogSeeder::BRAND,
                categories: [['slug' => 'dam', 'name' => CatalogSeeder::CATEGORIES['dam'][0], 'parent_slug' => 'nu'], ['slug' => CatalogSeeder::NEW_ARRIVALS, 'name' => 'Hàng mới về']],
                colors: array_map(fn (array $color, int $index): array => [
                    ...$color,
                    'images' => $exists || ! isset($groups[$index]) ? [] : array_map(
                        fn (string $file, int $position): string => $resizer->toTemporary($file, $temporary, "showcase-{$color['code']}-{$position}"),
                        $groups[$index]['files'],
                        array_keys($groups[$index]['files']),
                    ),
                ], $colors, array_keys($colors)),
                sizes: self::SIZES,
            ));
        } finally {
            File::deleteDirectory($temporary);
        }

        $skus = [];
        foreach ($result->skus as $sku) {
            $skus[$sku] = self::combination($sku);
        }
        $this->discontinue(array_search(self::DISCONTINUED, $skus, true));
        $selling = array_filter($skus, fn (string $combination): bool => $combination !== self::DISCONTINUED);

        $this->prices->setBasePrices(array_map(fn (string $combination): array => ['amount' => str_ends_with($combination, '-XL') ? self::PRICE_XL : self::PRICE], $selling));
        $this->seedStock(array_map(fn (string $combination): int => self::STOCK_EXCEPTIONS[$combination] ?? self::STOCK, $selling));
    }

    /** `VS-BO-CHON-BLK-M` → `BLK-M`. */
    private static function combination(string $sku): string
    {
        return Str::after($sku, self::PRODUCT_CODE.'-');
    }

    private function discontinue(string|false $sku): void
    {
        if ($sku === false) {
            return;
        }
        $variant = Variant::query()->where('sku', $sku)->first();
        if ($variant !== null && $variant->status !== VariantStatus::Inactive) {
            $variant->update(['status' => VariantStatus::Inactive]);
            $this->listing->project((int) $variant->product_id);
        }
    }

    /**
     * Tồn ở kho bán online, chỉ cho SKU chưa có dòng tồn.
     *
     * @param  array<string, int>  $quantities
     */
    private function seedStock(array $quantities): void
    {
        $location = Location::query()->where('status', 'active')->where('ships_online_orders', true)->where('stock_authority', Location::AUTHORITY_VANISHOP)->orderByDesc('priority')->orderBy('id')->first();
        if ($location === null) {
            return;
        }
        $known = DB::table('stock_levels')->join('variants', 'variants.id', '=', 'stock_levels.variant_id')
            ->where('stock_levels.location_id', $location->id)->whereIn('variants.sku', array_keys($quantities))->pluck('variants.sku')->all();
        $missing = array_diff_key($quantities, array_flip($known));
        if ($missing !== []) {
            $this->stock->setOnHand($missing, $location->code, 'Tồn đầu kỳ (demo bộ chọn)');
        }
    }
}
