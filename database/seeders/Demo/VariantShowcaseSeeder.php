<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Modules\Catalog\Application\Products\ProductInput;
use Modules\Catalog\Application\Products\ProductOptions;
use Modules\Catalog\Application\Products\ProductService;
use Modules\Catalog\Application\Products\VariantImages;
use Modules\Catalog\Application\Search\ProductListingProjector;
use Modules\Catalog\Application\Taxonomy\OptionTypeService;
use Modules\Catalog\Contracts\CatalogImporter;
use Modules\Catalog\Contracts\Data\ProductImport;
use Modules\Catalog\Domain\ProductStatus;
use Modules\Catalog\Domain\VariantStatus;
use Modules\Catalog\Events\ProductUpdated;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\Mediable;
use Modules\Catalog\Persistence\Models\OptionType;
use Modules\Catalog\Persistence\Models\OptionValue;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Inventory\Contracts\StockImporter;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Pricing\Contracts\PriceImporter;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Support\StoreLocale;

/**
 * Hai sản phẩm minh hoạ bộ chọn biến thể của trang sản phẩm. Khi mở trang, gallery hiện ảnh chung; chọn đủ thuộc tính
 * sẽ hiện ảnh riêng theo SKU nếu có.
 *
 * Hai trục Màu × Size (`/san-pham/dam-lua-nhieu-mau-demo-bo-chon`):
 * - `Đen / M` hết hàng → gạch ngang, chọn vào thì nút mua khoá "Hết hàng";
 * - `Be / S` còn 2 → "Sắp hết hàng";
 * - `Xanh navy / XL` ngừng bán → khi đang chọn XL, ô navy nét đứt (không có tổ hợp), chọn navy thì bỏ size XL;
 * - size XL giá cao hơn → giá đổi theo SKU.
 *
 * Ba trục Màu (ô màu) × Size (nút) × Chất liệu (danh sách thả xuống, loại tuỳ chọn `material` — tạo nếu chưa có)
 * (`/san-pham/dam-suong-ba-truc-demo-bo-chon`):
 * - không có `Hồng phấn / L / Lụa` (tổ hợp không tạo);
 * - `Ngà / M / Lụa` hết hàng, `Hồng phấn / S / Cotton` còn 2 và dùng ảnh chung;
 * - `Hồng phấn / S / Lụa` có ảnh riêng để thử đổi gallery;
 * - Lụa giá cao hơn Cotton.
 *
 * Mã sản phẩm tiền tố `DEMO-` (không phải `VS-`): nội dung demo khác (lookbook, bộ sưu tập, đơn — DemoCatalog) không lấy
 * các sản phẩm này. Chạy sau OrderSeeder để đơn demo không trừ tồn của các SKU này. Chạy lại không tạo trùng (tồn chỉ ghi khi chưa có).
 */
final class VariantShowcaseSeeder extends Seeder
{
    public const PRODUCT_CODE = 'DEMO-BO-CHON';

    public const SLUG = 'dam-lua-nhieu-mau-demo-bo-chon';

    private const COLORS = [
        ['code' => 'BLK', 'name' => 'Đen', 'hex' => '#111111', 'family' => 'black'],
        ['code' => 'BEI', 'name' => 'Be', 'hex' => '#D8C3A5', 'family' => 'beige'],
        ['code' => 'NAV', 'name' => 'Xanh navy', 'hex' => '#1F2A44', 'family' => 'blue'],
    ];

    private const SIZES = ['S', 'M', 'L', 'XL'];

    public const THREE_AXIS_CODE = 'DEMO-BA-TRUC';

    public const THREE_AXIS_SLUG = 'dam-suong-ba-truc-demo-bo-chon';

    /** Trục của sản phẩm ba trục: màu (ô màu), size, chất liệu (danh sách thả xuống). */
    private const THREE_AXIS_COLORS = [
        ['code' => 'IVR', 'name' => 'Ngà', 'hex' => '#F4EFE6', 'family' => 'white'],
        ['code' => 'ROS', 'name' => 'Hồng phấn', 'hex' => '#E8B4B8', 'family' => 'pink'],
    ];

    private const THREE_AXIS_SIZES = ['S', 'M', 'L'];

    /** Chất liệu: mã => [tên, giá]. */
    private const MATERIALS = ['COTTON' => ['Cotton', 590_000], 'SILK' => ['Lụa', 890_000]];

    private const MATERIAL_TYPE = 'material';

    /** Tổ hợp không tạo / tồn khác mặc định của sản phẩm ba trục (màu-size-chất liệu). */
    private const THREE_AXIS_MISSING = 'ROS-L-SILK';

    private const THREE_AXIS_SHARED_GALLERY_SKU = 'DEMO-BA-TRUC-ROS-S-COTTON';

    private const THREE_AXIS_OWN_GALLERY_SKU = 'DEMO-BA-TRUC-ROS-S-SILK';

    private const THREE_AXIS_STOCK_EXCEPTIONS = ['IVR-M-SILK' => 0, 'ROS-S-COTTON' => 2];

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
        private readonly ProductService $products,
        private readonly ProductOptions $options,
        private readonly OptionTypeService $optionTypes,
        private readonly VariantImages $images,
    ) {}

    public function run(CurrentContext $context): void
    {
        $context->runAs(ContextScope::system('variant showcase seeder'), function (): void {
            $groups = $this->photos->groups((string) (config('vanishop.demo.images') ?: __DIR__.'/photos'));
            $this->colorAndSize($groups);
            $this->threeAxes($groups);
        });
    }

    /**
     * @param  list<array{key: string, files: list<string>}>  $groups
     */
    private function colorAndSize(array $groups): void
    {
        // Mỗi màu một nhóm ảnh (ít nhóm hơn số màu: chỉ dùng số màu có ảnh, tối thiểu hai).
        if (self::renamedInAdmin(self::PRODUCT_CODE, self::SLUG)) {
            return;
        }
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

        $this->seedCommonImages($result->productId);
        $skus = [];
        foreach ($result->skus as $sku) {
            $skus[$sku] = self::combination($sku);
        }
        $this->discontinue(array_search(self::DISCONTINUED, $skus, true));
        $selling = array_filter($skus, fn (string $combination): bool => $combination !== self::DISCONTINUED);

        $this->prices->setBasePrices(array_map(fn (string $combination): array => ['amount' => str_ends_with($combination, '-XL') ? self::PRICE_XL : self::PRICE], $selling));
        $this->seedStock(array_map(fn (string $combination): int => self::STOCK_EXCEPTIONS[$combination] ?? self::STOCK, $selling));
    }

    /**
     * Sản phẩm ba trục dựng bằng các service Admin (importer chỉ nhận Màu × Size).
     *
     * @param  list<array{key: string, files: list<string>}>  $groups
     */
    private function threeAxes(array $groups): void
    {
        if (self::renamedInAdmin(self::THREE_AXIS_CODE, self::THREE_AXIS_SLUG)) {
            return;
        }
        $product = Product::query()->withoutGlobalScopes()->where('product_code', self::THREE_AXIS_CODE)->first()
            ?? $this->createThreeAxisProduct($groups);
        $this->seedCommonImages($product->id, removeDemoCopy: true);

        $selling = [];
        foreach ($product->variants()->pluck('sku') as $sku) {
            $selling[(string) $sku] = Str::after((string) $sku, self::THREE_AXIS_CODE.'-');
        }
        $this->prices->setBasePrices(array_map(fn (string $combination): array => ['amount' => self::MATERIALS[Str::afterLast($combination, '-')][1]], $selling));
        $this->seedStock(array_map(fn (string $combination): int => self::THREE_AXIS_STOCK_EXCEPTIONS[$combination] ?? self::STOCK, $selling));
    }

    private function seedCommonImages(int $productId, bool $removeDemoCopy = false): void
    {
        DB::transaction(function () use ($productId, $removeDemoCopy): void {
            $product = Product::query()->lockForUpdate()->findOrFail($productId);
            if ($product->commonImages()->exists()) {
                return;
            }

            $variants = $product->variants()->with('gallery.media')->orderBy('id')->get()->keyBy('sku');
            $covers = $variants->map(fn (Variant $variant): ?int => $variant->gallery->first(fn (Mediable $item): bool => ! $item->media->isVideo())?->media_id)
                ->filter()->unique()->values()->take(VariantImages::MAX_IMAGES);
            if ($covers->isEmpty()) {
                return;
            }

            foreach ($covers as $position => $mediaId) {
                $product->commonImages()->create(['media_id' => $mediaId, 'role' => 'gallery', 'position' => $position]);
            }
            if ($removeDemoCopy) {
                $shared = $variants->get(self::THREE_AXIS_SHARED_GALLERY_SKU);
                $own = $variants->get(self::THREE_AXIS_OWN_GALLERY_SKU);
                // Chỉ gỡ bộ ảnh được seed giống SKU cùng màu; giữ ảnh riêng đã chỉnh trong Admin.
                if ($shared && $own && $shared->gallery->isNotEmpty() && $shared->gallery->pluck('media_id')->all() === $own->gallery->pluck('media_id')->all()) {
                    $shared->gallery()->delete();
                }
            }
            ProductUpdated::dispatch($product->id, $product->product_code);
        });
    }

    /**
     * Sản phẩm demo đã bị đổi mã trong Admin (slug vẫn của demo): chạy lại seed không tạo lại (trùng slug) và không sửa
     * sản phẩm người dùng đã chỉnh.
     */
    private static function renamedInAdmin(string $productCode, string $slug): bool
    {
        $product = Product::query()->withoutGlobalScopes()->where('slug', $slug)->first(['product_code']);

        return $product !== null && $product->product_code !== $productCode;
    }

    /**
     * @param  list<array{key: string, files: list<string>}>  $groups
     */
    private function createThreeAxisProduct(array $groups): Product
    {
        $locale = StoreLocale::default();
        // Danh mục chính "Đầm" (tạo bởi sản phẩm hai trục), thêm "Hàng mới về".
        $bySlug = Category::query()->whereIn('slug', ['dam', CatalogSeeder::NEW_ARRIVALS])->pluck('id', 'slug');
        $categoryIds = array_values(array_map(intval(...), array_filter([$bySlug['dam'] ?? null, $bySlug[CatalogSeeder::NEW_ARRIVALS] ?? null])));
        $product = $this->products->create(new ProductInput(
            productCode: self::THREE_AXIS_CODE,
            slug: self::THREE_AXIS_SLUG,
            status: ProductStatus::Active,
            translations: [$locale => [
                'name' => 'Đầm suông ba trục (demo bộ chọn)',
                'description' => 'Sản phẩm minh hoạ bộ chọn ba trục. Chọn Hồng phấn / S / Cotton để xem ảnh chung, rồi đổi sang Lụa để xem ảnh riêng. Ngà / M / Lụa hết hàng và không có tổ hợp Hồng phấn / L / Lụa. Dữ liệu demo.',
            ]],
            categoryIds: $categoryIds,
            primaryCategoryId: $categoryIds[0] ?? null,
            brandId: Brand::query()->where('slug', CatalogSeeder::BRAND['slug'])->value('id'),
        ));

        $colorType = OptionType::query()->where('code', OptionType::COLOR)->firstOrFail();
        $sizeType = OptionType::query()->where('code', OptionType::SIZE)->firstOrFail();
        $materialType = OptionType::query()->where('code', self::MATERIAL_TYPE)->first() ?? $this->optionTypes->saveType([
            'code' => self::MATERIAL_TYPE, 'display_type' => 'dropdown', 'is_filterable' => true, 'position' => (int) OptionType::query()->max('position') + 1,
            'translations' => [$locale => ['name' => 'Chất liệu']],
        ]);
        $colors = array_map(fn (array $color, int $position): int => $this->value($colorType, $color['code'], $position, $color['name'], $color['hex'], $color['family'])->id, self::THREE_AXIS_COLORS, array_keys(self::THREE_AXIS_COLORS));
        $sizes = array_map(fn (string $code, int $position): int => $this->value($sizeType, $code, $position, null, null, null, 'alpha')->id, self::THREE_AXIS_SIZES, array_keys(self::THREE_AXIS_SIZES));
        $materials = array_map(fn (string $code, int $position): int => $this->value($materialType, $code, $position, self::MATERIALS[$code][0], null, null)->id, array_keys(self::MATERIALS), array_keys(array_keys(self::MATERIALS)));
        $this->options->syncAxes($product, [
            ['option_type_id' => $colorType->id, 'value_ids' => $colors],
            ['option_type_id' => $sizeType->id, 'value_ids' => $sizes],
            ['option_type_id' => $materialType->id, 'value_ids' => $materials],
        ]);

        $firstOfColor = [];
        foreach (self::THREE_AXIS_COLORS as $c => $color) {
            foreach (self::THREE_AXIS_SIZES as $s => $size) {
                foreach (array_keys(self::MATERIALS) as $m => $material) {
                    if ("{$color['code']}-{$size}-{$material}" === self::THREE_AXIS_MISSING) {
                        continue;
                    }
                    $variant = $this->options->createVariant($product, [$colors[$c], $sizes[$s], $materials[$m]]);
                    $firstOfColor[$c] ??= $variant;
                }
            }
        }

        // Ảnh theo màu: nhóm ảnh sau các nhóm của sản phẩm hai trục; tải cho SKU đầu của màu rồi áp cho SKU cùng màu.
        $resizer = new ImageResizer((int) config('vanishop.demo.image_max', 1600));
        $temporary = storage_path('app/tmp/demo-three-axis-'.Str::lower((string) Str::ulid()));
        try {
            foreach ($firstOfColor as $c => $variant) {
                $group = $groups[(count(self::COLORS) + $c) % max(1, count($groups))] ?? null;
                if ($group === null) {
                    continue;
                }
                $files = array_map(
                    fn (string $file, int $position): UploadedFile => new UploadedFile($resizer->toTemporary($file, $temporary, "three-axis-{$c}-{$position}"), "three-axis-{$c}-{$position}.jpg", null, null, true),
                    array_slice($group['files'], 0, VariantImages::MAX_IMAGES),
                    array_keys(array_slice($group['files'], 0, VariantImages::MAX_IMAGES)),
                );
                $this->images->addFiles($product, $variant, $files);
                $this->images->copyToSiblings($product, $variant, $colorType->id);
            }
        } finally {
            File::deleteDirectory($temporary);
        }
        $this->listing->project($product->id);

        return $product;
    }

    /** Giá trị tuỳ chọn theo mã (chưa có thì tạo). */
    private function value(OptionType $type, string $code, int $position, ?string $name, ?string $hex, ?string $family, ?string $group = null): OptionValue
    {
        return OptionValue::query()->where('option_type_id', $type->id)->where('code', $code)->first()
            ?? $this->optionTypes->saveValue($type, [
                'code' => $code, 'group' => $group, 'hex' => $hex, 'family' => $family, 'position' => $position,
                'translations' => $name === null ? [] : [StoreLocale::default() => ['name' => $name]],
            ]);
    }

    /** `DEMO-BO-CHON-BLK-M` → `BLK-M`. */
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
