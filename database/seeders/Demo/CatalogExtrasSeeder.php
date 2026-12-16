<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Collections\CollectionService;
use Modules\Catalog\Application\Media\MediaManager;
use Modules\Catalog\Application\Products\ProductInput;
use Modules\Catalog\Application\Products\ProductLinkService;
use Modules\Catalog\Application\Products\ProductService;
use Modules\Catalog\Application\Search\FacetSettings;
use Modules\Catalog\Application\Taxonomy\TaxonomyService;
use Modules\Catalog\Persistence\Models\Attribute;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\LinkType;
use Modules\Catalog\Persistence\Models\MediaFolder;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\StoreLocale;

/**
 * Phần catalog ngoài sản phẩm/danh mục: thuộc tính (bảng thông số, bộ lọc, thuộc tính nội bộ), thương hiệu thứ hai, sản
 * phẩm liên kết hai kiểu (phối cùng: một chiều; kiểu tương tự: hai chiều), bộ sưu tập tự gom theo luật, thứ tự bộ lọc,
 * thư mục trong Thư viện ảnh. Chạy sau CatalogSeeder và VariantShowcaseSeeder; chỉ thêm phần chưa có.
 */
final class CatalogExtrasSeeder extends Seeder
{
    /** mã => [tên, loại, kiểu nhập, lọc được, giá trị]. */
    private const ATTRIBUTES = [
        'fabric' => ['Thành phần vải', 'spec', 'select', true, ['silk' => 'Lụa satin', 'linen' => 'Linen', 'wool' => 'Len pha', 'tweed' => 'Dạ tweed', 'cotton' => 'Cotton']],
        'occasion' => ['Dịp mặc', 'spec', 'multiselect', true, ['work' => 'Đi làm', 'party' => 'Dự tiệc', 'casual' => 'Dạo phố', 'travel' => 'Du lịch']],
        'fit' => ['Phom dáng', 'spec', 'select', true, ['slim' => 'Ôm', 'regular' => 'Vừa', 'relaxed' => 'Suông rộng']],
        'care' => ['Hướng dẫn giặt', 'spec', 'text', false, []],
        'lined' => ['Có lớp lót', 'spec', 'boolean', false, []],
        'workshop' => ['Xưởng may', 'internal', 'text', false, []],
    ];

    /** Danh mục chính => [dịp mặc, phom dáng, danh mục phối cùng]. */
    private const STYLE = [
        'dam' => [['party', 'work'], 'slim', 'ao'],
        'ao' => [['work', 'casual'], 'regular', 'chan-vay'],
        'chan-vay' => [['work'], 'slim', 'ao'],
        'quan' => [['work', 'travel'], 'relaxed', 'ao'],
        'set-do' => [['casual', 'travel'], 'relaxed', 'dam'],
    ];

    public function __construct(
        private readonly TaxonomyService $taxonomy,
        private readonly ProductService $products,
        private readonly ProductLinkService $links,
        private readonly CollectionService $collections,
        private readonly FacetSettings $facets,
        private readonly MediaManager $media,
        private readonly Settings $settings,
    ) {}

    public function run(): void
    {
        $this->seedAttributes();
        $this->seedBrand();
        $this->seedLinks();
        $this->seedRuleCollection();
        $this->seedFacets();
        $this->seedMediaFolders();
    }

    private function seedAttributes(): void
    {
        $locale = StoreLocale::default();
        $position = 0;
        foreach (self::ATTRIBUTES as $code => [$name, $kind, $inputType, $filterable, $values]) {
            if (! Attribute::query()->where('code', $code)->exists()) {
                $this->taxonomy->saveAttribute([
                    'code' => $code, 'kind' => $kind, 'input_type' => $inputType, 'is_filterable' => $filterable, 'position' => $position,
                    'translations' => [$locale => ['name' => $name]],
                    'values' => array_map(fn (string $value, string $label): array => ['code' => $value, 'translations' => [$locale => ['label' => $label]]], array_keys($values), $values),
                ]);
            }
            $position++;
        }

        $attributes = Attribute::query()->with('values')->whereIn('code', array_keys(self::ATTRIBUTES))->get()->keyBy('code');
        $value = fn (string $attribute, string $code): ?int => $attributes[$attribute]->values->firstWhere('code', $code)?->id;
        foreach (Product::query()->where('product_code', 'like', 'VS-%')->whereDoesntHave('attributeValues')->with('translations')->orderBy('id')->get() as $product) {
            [$occasions, $fit] = self::STYLE[$this->categorySlug($product)] ?? self::STYLE['dam'];
            $fabric = self::fabricFor((string) $product->translate('name', $locale));
            $this->update($product, attributes: array_filter([
                $attributes['fabric']->id => $value('fabric', $fabric),
                $attributes['occasion']->id => array_values(array_filter(array_map(fn (string $code): ?int => $value('occasion', $code), $occasions))),
                $attributes['fit']->id => $value('fit', $fit),
                $attributes['care']->id => in_array($fabric, ['silk', 'wool', 'tweed'], true) ? 'Giặt khô hoặc giặt tay nước lạnh, phơi trong bóng râm.' : 'Giặt máy nhẹ dưới 30°C, không dùng thuốc tẩy.',
                $attributes['lined']->id => in_array($fabric, ['silk', 'tweed'], true),
                $attributes['workshop']->id => crc32($product->product_code) % 2 === 0 ? 'Xưởng Gò Vấp' : 'Xưởng Tân Bình',
            ], fn (mixed $item): bool => $item !== null && $item !== []));
        }
    }

    /** Thương hiệu thứ hai (gán cho hai sản phẩm minh hoạ bộ chọn) để trang Thương hiệu và bộ lọc có lựa chọn. */
    private function seedBrand(): void
    {
        if (Brand::query()->where('slug', 'vani-basic')->exists()) {
            return;
        }
        $brand = $this->taxonomy->saveBrand(['code' => 'VB', 'slug' => 'vani-basic', 'name' => 'Vani Basic', 'status' => 'active', 'position' => 1,
            'description' => '<p>Dòng cơ bản mặc mỗi ngày: màu trung tính, nhiều chất liệu, dễ phối.</p>']);
        foreach (Product::query()->whereIn('product_code', [VariantShowcaseSeeder::PRODUCT_CODE, VariantShowcaseSeeder::THREE_AXIS_CODE])->get() as $product) {
            $this->update($product, brandId: $brand->id);
        }
    }

    private function seedLinks(): void
    {
        $locale = StoreLocale::default();
        $types = [];
        foreach (['mix-match' => 'Phối cùng', 'similar-style' => 'Kiểu dáng tương tự'] as $code => $name) {
            $types[$code] = LinkType::query()->where('code', $code)->first()
                ?? $this->taxonomy->saveLinkType(['code' => $code, 'is_active' => true, 'position' => count($types), 'translations' => [$locale => ['name' => $name]]]);
        }
        if (DB::table('product_link_groups')->whereIn('link_type_id', [$types['mix-match']->id, $types['similar-style']->id])->exists()) {
            return;
        }

        $byCategory = Product::query()->where('product_code', 'like', 'VS-%')->orderBy('id')->get()->groupBy(fn (Product $product): string => $this->categorySlug($product));
        foreach ($byCategory as $slug => $products) {
            $mates = $byCategory->get(self::STYLE[$slug][2] ?? 'ao', collect())->pluck('product_code')->take(3)->all();
            foreach ($products->take(4) as $product) {
                if ($mates !== []) {
                    $this->links->link($product, $types['mix-match'], $mates, oneWay: true);
                }
            }
            $similar = $products->take(4)->pluck('product_code')->all();
            if (count($similar) > 1) {
                $this->links->link($products->first(), $types['similar-style'], array_slice($similar, 1), oneWay: false);
            }
        }
    }

    /** Bộ sưu tập tự gom: sản phẩm mới xếp vào danh mục "Đầm" / "Set đồ" tự vào, không phải chọn tay. */
    private function seedRuleCollection(): void
    {
        $categoryIds = Category::query()->whereIn('slug', ['dam', 'set-do'])->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        if ($categoryIds === [] || ProductCollection::query()->where('slug', 'mac-dep-mot-mon')->exists()) {
            return;
        }
        $this->collections->save([
            'slug' => 'mac-dep-mot-mon', 'status' => 'active', 'position' => 2, 'image_media_id' => DemoCatalog::covers(1, 5)[0] ?? null,
            'rules' => ['match' => 'all', 'conditions' => [['type' => 'category', 'ids' => $categoryIds]], 'in_stock_only' => false, 'include' => '', 'exclude' => ''],
            'translations' => [StoreLocale::default() => ['name' => 'Mặc đẹp một món', 'description' => 'Đầm và set phối sẵn — mặc là đi, không cần nghĩ.']],
        ], []);
    }

    private function seedFacets(): void
    {
        if ($this->settings->get('core', FacetSettings::SETTING) !== null) {
            return; // cửa hàng đã tự sắp bộ lọc
        }
        $locale = StoreLocale::default();
        $order = array_flip(['price', 'opt:color', 'opt:size', 'attr:fabric', 'attr:occasion', 'attr:fit', 'brand']);
        $facets = collect($this->facets->configured($locale))->sortBy(fn (array $facet): int => $order[$facet['key']] ?? 99)
            // "Chất liệu" (trục SKU của một sản phẩm) tắt: "Thành phần vải" đã lọc được toàn cửa hàng.
            ->map(fn (array $facet): array => ['key' => $facet['key'], 'enabled' => $facet['key'] !== 'opt:material', 'display' => $facet['display']]);
        $this->facets->save($facets->values()->all(), $locale);
    }

    private function seedMediaFolders(): void
    {
        if (MediaFolder::query()->exists()) {
            return;
        }
        $this->media->createFolder('', 'Banner');
        $products = $this->media->createFolder('', 'Sản phẩm');
        $vani = $this->media->createFolder($products, 'Vani Studio');
        $ids = DB::table('mediables')->join('products', 'products.id', '=', 'mediables.mediable_id')
            ->where('mediables.mediable_type', (new Product)->getMorphClass())->where('products.product_code', 'like', 'VS-%')
            ->distinct()->pluck('mediables.media_id')->map(fn (mixed $id): int => (int) $id)->all();
        if ($ids !== []) {
            $this->media->move($ids, $vani);
        }
    }

    /** @param  array<int, mixed>|null  $attributes */
    private function update(Product $product, ?array $attributes = null, ?int $brandId = null): void
    {
        $input = $this->products->inputFor($product);
        $this->products->update($product, new ProductInput(...[...get_object_vars($input), 'attributes' => $attributes ?? $input->attributes, 'brandId' => $brandId ?? $input->brandId]), $product->lock_version);
    }

    private function categorySlug(Product $product): string
    {
        return (string) Category::query()->whereKey($product->primary_category_id)->value('slug');
    }

    private static function fabricFor(string $name): string
    {
        $name = mb_strtolower($name);

        return match (true) {
            str_contains($name, 'linen') => 'linen',
            str_contains($name, 'len') || str_contains($name, 'cardigan') => 'wool',
            str_contains($name, 'dạ') || str_contains($name, 'blazer') || str_contains($name, 'vest') => 'tweed',
            str_contains($name, 'lụa') || str_contains($name, 'satin') || str_contains($name, 'maxi') => 'silk',
            default => 'cotton',
        };
    }
}
