<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Modules\Catalog\Application\Categories\CategoryInput;
use Modules\Catalog\Application\Categories\CategoryService;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Application\Products\ProductCustoms;
use Modules\Catalog\Application\Products\ProductInput;
use Modules\Catalog\Application\Products\ProductOptions;
use Modules\Catalog\Application\Products\ProductService;
use Modules\Catalog\Application\Products\VariantComponentEditor;
use Modules\Catalog\Application\Products\VariantImages;
use Modules\Catalog\Application\Taxonomy\OptionTypeService;
use Modules\Catalog\Application\Taxonomy\TaxonomyService;
use Modules\Catalog\Domain\CategoryStatus;
use Modules\Catalog\Domain\ProductStatus;
use Modules\Catalog\Persistence\Models\Attribute;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\OptionType;
use Modules\Catalog\Persistence\Models\OptionValue;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Inventory\Application\StockCountImporter;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Pricing\Application\BasePriceImporter;
use Modules\Pricing\Application\PriceListService;
use Modules\Pricing\Application\SetPrices;
use Modules\Pricing\Persistence\Models\PriceList;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Support\Countries;
use Modules\Shared\Support\StoreLocale;

/**
 * Catalog demo từ {@see DemoProducts}: danh mục, thương hiệu, thuộc tính, trục tuỳ chọn, sản phẩm kèm ảnh, giá niêm yết, bảng giá
 * sale, tồn đầu kỳ ở kho online và cửa hàng, rồi các set bán một SKU ghép từ chính những món đó.
 *
 * Chạy lại an toàn: sản phẩm đã có thì giữ nguyên, chỉ gắn lại ảnh chung khi thiếu.
 */
final class CatalogSeeder extends Seeder
{
    public const NEW_ARRIVALS = 'hang-moi-ve';

    public const SALE_LIST = 'sale';

    /** Danh mục con của "Nữ": slug => tên. */
    public const CATEGORIES = ['dam' => 'Đầm', 'ao' => 'Áo', 'chan-vay' => 'Chân váy', 'quan' => 'Quần', 'set-do' => 'Set đồ', 'phu-kien' => 'Phụ kiện'];

    private const BRANDS = [
        'vani-studio' => ['VS', 'Vani Studio', '<p>Thiết kế nữ tính, chỉn chu cho công sở và những buổi hẹn.</p>'],
        'vani-basic' => ['VB', 'Vani Basic', '<p>Dòng cơ bản mặc mỗi ngày: màu trung tính, dễ phối.</p>'],
    ];

    /** mã => [tên, loại, kiểu nhập, lọc được, giá trị]. */
    private const ATTRIBUTES = [
        'fabric' => ['Thành phần vải', 'spec', 'select', true, ['silk' => 'Lụa', 'linen' => 'Linen', 'cotton' => 'Cotton', 'knit' => 'Dệt kim', 'crepe' => 'Crepe', 'chiffon' => 'Voan', 'organza' => 'Organza', 'tweed' => 'Tweed', 'twill' => 'Kaki twill', 'denim' => 'Jean']],
        'occasion' => ['Dịp mặc', 'spec', 'multiselect', true, ['work' => 'Đi làm', 'party' => 'Dự tiệc', 'casual' => 'Dạo phố', 'travel' => 'Du lịch']],
        'fit' => ['Phom dáng', 'spec', 'select', true, ['slim' => 'Ôm', 'regular' => 'Vừa', 'relaxed' => 'Suông rộng']],
        'care' => ['Hướng dẫn giặt', 'spec', 'text', false, []],
        'lined' => ['Có lớp lót', 'spec', 'boolean', false, []],
        'workshop' => ['Xưởng may', 'internal', 'text', false, []],
    ];

    /** Tồn mặc định ở kho online, xoay theo SKU. */
    private const STOCK = [26, 32, 22, 38, 28];

    /** @var array<string, int> */
    private array $categoryIds = [];

    /** @var array<string, int> */
    private array $brandIds = [];

    public function __construct(
        private readonly PhotoLibrary $photos,
        private readonly CategoryService $categories,
        private readonly TaxonomyService $taxonomy,
        private readonly OptionTypeService $optionTypes,
        private readonly ProductService $products,
        private readonly ProductOptions $options,
        private readonly VariantImages $images,
        private readonly MediaLibrary $media,
        private readonly VariantComponentEditor $components,
        private readonly SetPrices $setPrices,
        private readonly BasePriceImporter $prices,
        private readonly PriceListService $priceLists,
        private readonly StockCountImporter $stock,
    ) {}

    public function run(CurrentContext $context): void
    {
        $context->runAs(ContextScope::system('demo catalog seeder'), function (): void {
            DemoClock::at(DemoClock::daysAgo(60, 8), $this->seedTaxonomy(...));
            foreach (DemoProducts::all() as $code => $data) {
                DemoClock::at(DemoClock::daysAgo($data['age'] ?? 60, 9), fn () => $this->seedProduct($code, $data));
            }
            DemoClock::at(DemoClock::daysAgo(59, 10), $this->seedSaleList(...));
            foreach (DemoProducts::sets() as $code => $set) {
                $this->seedSet($code, $set);
            }
        });
    }

    private function seedTaxonomy(): void
    {
        $locale = StoreLocale::default();
        $category = function (string $slug, string $name, ?int $parent, int $position, ?string $description = null) use ($locale): void {
            if (! Category::query()->where('slug', $slug)->exists()) {
                $this->categories->create(new CategoryInput($slug, CategoryStatus::Active, [$locale => array_filter(['name' => $name, 'description' => $description])], $parent, $position));
            }
            $this->categoryIds[$slug] = (int) Category::query()->where('slug', $slug)->value('id');
        };
        $category(self::NEW_ARRIVALS, 'Hàng mới về', null, 0);
        $category('nu', 'Nữ', null, 1, 'Đầm, áo, chân váy, quần và các set phối sẵn.');
        foreach (array_keys(self::CATEGORIES) as $position => $slug) {
            $category($slug, self::CATEGORIES[$slug], $this->categoryIds['nu'], $position);
        }

        foreach (array_keys(self::BRANDS) as $position => $slug) {
            [$code, $name, $description] = self::BRANDS[$slug];
            $this->brandIds[$slug] = (int) (Brand::query()->where('slug', $slug)->value('id')
                ?? $this->taxonomy->saveBrand(['code' => $code, 'slug' => $slug, 'name' => $name, 'status' => 'active', 'position' => $position, 'description' => $description])->id);
        }

        foreach (array_keys(self::ATTRIBUTES) as $position => $code) {
            [$name, $kind, $inputType, $filterable, $values] = self::ATTRIBUTES[$code];
            if (! Attribute::query()->where('code', $code)->exists()) {
                $this->taxonomy->saveAttribute([
                    'code' => $code, 'kind' => $kind, 'input_type' => $inputType, 'is_filterable' => $filterable, 'position' => $position, 'translations' => [$locale => ['name' => $name]],
                    'values' => array_map(fn (string $value, string $label): array => ['code' => $value, 'translations' => [$locale => ['label' => $label]]], array_keys($values), $values),
                ]);
            }
        }
        if (! OptionType::query()->where('code', 'material')->exists()) {
            $this->optionTypes->saveType(['code' => 'material', 'display_type' => 'dropdown', 'is_filterable' => true, 'position' => (int) OptionType::query()->max('position') + 1,
                'translations' => [$locale => ['name' => 'Chất liệu']]]);
        }
    }

    /** @param  array<string, mixed>  $data  một phần tử của DemoProducts::all() */
    private function seedProduct(string $code, array $data): void
    {
        $frames = $data['photos'] ?? array_values($data['colors'])[0] ?? [];
        if ($this->restoreImages($code, $frames)) {
            return;
        }
        $status = $data['status'] ?? 'active';
        $product = $this->createProduct($code, $data['name'], $data['text'], $data['category'], $data['brand'], $frames, $this->attributes($code, $data), $status, isset($data['age']));

        if ($data['sizes'] === []) {
            $this->options->createVariant($product, [], ['sku' => $code, 'weight_gram' => $data['weight']]);
        } else {
            $this->createMatrix($product, $code, $data);
        }

        $prices = $levels = [];
        foreach ($product->variants()->orderBy('id')->get() as $index => $variant) {
            $key = substr($variant->sku, strlen($code) + 1);
            $material = DemoProducts::MATERIALS[substr($key, -3)][1] ?? 0;
            $prices[$variant->sku] = ['amount' => $data['price'] + (str_ends_with($key, '-XL') ? $data['xl_extra'] ?? 0 : 0) + (isset($data['materials']) ? $material : 0)];
            $levels[$variant->sku] = $data['levels'][$key] ?? $data['stock'] ?? self::STOCK[$index % count(self::STOCK)];
        }
        $this->prices->setBasePrices($prices);
        $this->stock->setOnHand($levels, $this->onlineLocation(), 'Tồn đầu kỳ (demo)');
        if ($status === 'active') {
            $this->stock->setOnHand(array_map(fn (int $quantity): int => min($quantity, 4), $levels), StoreSeeder::STORE_CODE, 'Tồn đầu kỳ (demo)');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createMatrix(Product $product, string $code, array $data): void
    {
        $types = OptionType::query()->whereIn('code', [OptionType::COLOR, OptionType::SIZE, 'material'])->get()->keyBy('code');
        $axes = [
            [$types[OptionType::COLOR], array_map(fn (string $color): OptionValue => $this->color($types[OptionType::COLOR], $color), array_keys($data['colors']))],
            [$types[OptionType::SIZE], array_map(fn (string $size): OptionValue => $this->value($types[OptionType::SIZE], $size, ['group' => 'alpha', 'position' => (int) array_search($size, ['S', 'M', 'L', 'XL'], true)]), $data['sizes'])],
        ];
        if (isset($data['materials'])) {
            $axes[] = [$types['material'], array_map(fn (string $material): OptionValue => $this->value($types['material'], $material, ['name' => DemoProducts::MATERIALS[$material][0]]), $data['materials'])];
        }
        $this->options->syncAxes($product, array_map(fn (array $axis): array => ['option_type_id' => $axis[0]->id, 'value_ids' => array_column($axis[1], 'id')], $axes));

        $combinations = [[]];
        foreach ($axes as [, $values]) {
            $combinations = array_merge(...array_map(fn (array $row): array => array_map(fn (OptionValue $value): array => [...$row, $value], $values), $combinations));
        }
        $variants = [];
        foreach ($combinations as $values) {
            $key = implode('-', array_map(fn (OptionValue $value): string => $value->code, $values));
            if (! in_array($key, $data['skip'] ?? [], true)) {
                $variants[$key] = $this->options->createVariant($product, array_column($values, 'id'), [
                    'sku' => "{$code}-{$key}", 'barcode' => '893'.substr(sprintf('%010u', crc32("{$code}-{$key}")), 0, 10), 'weight_gram' => $data['weight'],
                    'status' => in_array($key, $data['inactive'] ?? [], true) ? 'inactive' : 'active',
                ]);
            }
        }
        // Nhiều màu: mỗi màu một bộ ảnh riêng trên SKU; một màu dùng ảnh chung của sản phẩm.
        if (count($data['colors']) > 1) {
            foreach ($data['colors'] as $color => $frames) {
                $ids = array_map(fn (Variant $variant): int => $variant->id, array_values(array_filter($variants, fn (string $key): bool => str_starts_with($key, "{$color}-") && ! in_array($key, $data['shared_gallery'] ?? [], true), ARRAY_FILTER_USE_KEY)));
                $this->images->attachToVariants($product, $ids, $this->mediaIds($frames));
            }
        }
    }

    /** @param  array<string, mixed>  $set  một phần tử của DemoProducts::sets() */
    private function seedSet(string $code, array $set): void
    {
        if ($this->restoreImages($code, $set['photos'])) {
            return;
        }
        // Tạo ở quá khứ để đơn cũ có set; giá của món đã có từ trước.
        DemoClock::at(DemoClock::daysAgo(58, 9), function () use ($code, $set): void {
            $occasions = ['fabric' => null, 'occasions' => ['casual', 'travel'], 'fit' => 'regular'];
            $product = $this->createProduct($code, $set['name'], $set['text'], 'set-do', 'vani-studio', $set['photos'], $this->attributes($code, $occasions), 'active', true);
            $size = OptionType::query()->where('code', OptionType::SIZE)->sole();
            $values = array_map(fn (string $value): OptionValue => $this->value($size, $value), $set['sizes']);
            $this->options->syncAxes($product, [['option_type_id' => $size->id, 'value_ids' => array_column($values, 'id')]]);

            $sets = [];
            foreach ($values as $value) {
                $variant = $this->options->createVariant($product, [$value->id], ['sku' => "{$code}-{$value->code}"]);
                foreach ($set['items'] as $item => $quantity) {
                    $sku = $item === DemoProducts::SINGLE_SKU ? $item : "{$item}-{$value->code}";
                    $sets[$variant->id][(int) Variant::query()->where('sku', $sku)->valueOrFail('id')] = $quantity;
                }
            }
            $this->components->replaceAll($product->id, $sets, $set['discount']);
            if ($set['discount'] === null) {
                $this->prices->setBasePrices($product->variants()->pluck('sku')->mapWithKeys(fn (string $sku): array => [$sku => ['amount' => $set['price']]])->all());
            } else {
                $this->setPrices->refresh(array_keys($sets));
            }
        });
    }

    /**
     * @param  list<string>  $frames
     * @param  array<int, mixed>  $attributes
     */
    private function createProduct(string $code, string $name, string $text, string $category, string $brand, array $frames, array $attributes, string $status, bool $new): Product
    {
        return $this->products->create(new ProductInput(
            productCode: $code, slug: DemoProducts::slug($code, $name),
            status: $status === 'scheduled' ? ProductStatus::Active : ProductStatus::from($status),
            translations: [StoreLocale::default() => ['name' => $name, 'description' => "<p>{$text}</p>"]],
            publishedFrom: $status === 'scheduled' ? DemoClock::daysAgo(-75)->toDateTimeImmutable() : null,
            categoryIds: array_values(array_filter([$this->categoryIds[$category], $new && $status === 'active' ? $this->categoryIds[self::NEW_ARRIVALS] : null])),
            primaryCategoryId: $this->categoryIds[$category],
            attributes: $attributes,
            brandId: $this->brandIds[$brand],
            trackInventory: true,
            commonMediaIds: $this->mediaIds($frames),
            customs: new ProductCustoms(null, Countries::store(), null),
        ));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, mixed>
     */
    private function attributes(string $code, array $data): array
    {
        $attributes = Attribute::query()->with('values')->whereIn('code', array_keys(self::ATTRIBUTES))->get()->keyBy('code');
        $value = fn (string $attribute, ?string $key): ?int => $attributes[$attribute]->values->firstWhere('code', $key)?->id;
        $delicate = in_array($data['fabric'], ['silk', 'organza', 'tweed', 'chiffon', 'knit'], true);

        return array_filter([
            $attributes['fabric']->id => $value('fabric', $data['fabric']),
            $attributes['occasion']->id => array_map(fn (string $occasion): ?int => $value('occasion', $occasion), $data['occasions']),
            $attributes['fit']->id => $value('fit', $data['fit']),
            $attributes['care']->id => $delicate ? 'Giặt tay nước lạnh hoặc giặt khô, phơi trong bóng râm.' : 'Giặt máy nhẹ dưới 30°C, không dùng thuốc tẩy.',
            $attributes['lined']->id => in_array($data['fabric'], ['silk', 'organza', 'chiffon', 'tweed'], true),
            $attributes['workshop']->id => crc32($code) % 2 === 0 ? 'Xưởng Gò Vấp' : 'Xưởng Tân Bình',
        ], fn (mixed $item): bool => $item !== null && $item !== []);
    }

    /** Bảng giá sale đang chạy: thẻ sản phẩm hiện giá gạch. */
    private function seedSaleList(): void
    {
        if (PriceList::query()->where('code', self::SALE_LIST)->exists()) {
            return;
        }
        $list = $this->priceLists->save(['code' => self::SALE_LIST, 'name' => 'Sale cuối mùa', 'type' => 'sale', 'priority' => 10, 'starts_at' => null, 'ends_at' => null, 'status' => 'active']);
        $rows = [];
        foreach (array_filter(DemoProducts::all(), fn (array $data): bool => isset($data['sale'])) as $code => $data) {
            foreach (Variant::query()->whereRelation('product', 'product_code', $code)->pluck('id') as $id) {
                $rows[] = ['variant_id' => (int) $id, 'amount' => $data['sale'], 'compare_at_amount' => null];
            }
        }
        $this->priceLists->setPrices($list, $rows);
    }

    /**
     * @param  list<string>  $frames
     * @return bool sản phẩm đã có (giữ nguyên; thiếu ảnh chung thì gắn lại)
     */
    private function restoreImages(string $code, array $frames): bool
    {
        $product = Product::query()->where('product_code', $code)->first();
        if ($product === null) {
            return false;
        }
        if (! $product->commonImages()->exists()) {
            $this->products->update($product, new ProductInput(...[...get_object_vars($this->products->inputFor($product)), 'commonMediaIds' => $this->mediaIds($frames)]), $product->lock_version);
        }

        return true;
    }

    /**
     * @param  list<string>  $frames
     * @return list<int>
     */
    private function mediaIds(array $frames): array
    {
        return array_map(function (string $frame): int {
            $file = $this->photos->path($frame);

            return $this->media->store(new UploadedFile($file, $frame.'.jpg', null, null, true))->id;
        }, $frames);
    }

    private function color(OptionType $type, string $code): OptionValue
    {
        [$name, $hex, $family] = DemoProducts::COLORS[$code];

        return $this->value($type, $code, ['name' => $name, 'hex' => $hex, 'family' => $family, 'position' => (int) array_search($code, array_keys(DemoProducts::COLORS), true)]);
    }

    /** @param  array{name?: string, hex?: string, family?: string, group?: string, position?: int}  $data */
    private function value(OptionType $type, string $code, array $data = []): OptionValue
    {
        return OptionValue::query()->where('option_type_id', $type->id)->where('code', $code)->first()
            ?? $this->optionTypes->saveValue($type, [
                'code' => $code, 'group' => $data['group'] ?? null, 'hex' => $data['hex'] ?? null, 'family' => $data['family'] ?? null,
                'position' => $data['position'] ?? (int) OptionValue::query()->where('option_type_id', $type->id)->count(),
                'translations' => isset($data['name']) ? [StoreLocale::default() => ['name' => $data['name']]] : [],
            ]);
    }

    private function onlineLocation(): string
    {
        return (string) Location::query()->where('status', 'active')->where('ships_online_orders', true)->where('stock_authority', Location::AUTHORITY_VANISHOP)
            ->orderByDesc('priority')->orderBy('id')->valueOrFail('code');
    }
}
