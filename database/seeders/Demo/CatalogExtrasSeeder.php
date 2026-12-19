<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Collections\CollectionService;
use Modules\Catalog\Application\Media\MediaManager;
use Modules\Catalog\Application\Products\ProductLinkService;
use Modules\Catalog\Application\Search\FacetSettings;
use Modules\Catalog\Application\Taxonomy\TaxonomyService;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\LinkType;
use Modules\Catalog\Persistence\Models\MediaFolder;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\StoreLocale;

/**
 * Phần catalog quanh sản phẩm: bộ sưu tập chọn tay và tự gom theo luật, sản phẩm liên kết hai kiểu (phối cùng: một chiều; kiểu tương
 * tự: hai chiều), thứ tự bộ lọc, thư mục trong Thư viện ảnh. Chỉ thêm phần chưa có.
 */
final class CatalogExtrasSeeder extends Seeder
{
    /** slug => [tên, mô tả, mã sản phẩm]. */
    private const COLLECTIONS = [
        'cong-so-thanh-lich' => ['Công sở thanh lịch', 'Đi làm chỉn chu mà vẫn thoải mái.', ['VS-D02', 'VS-D01', 'VS-A04', 'VS-V01', 'VS-S04', 'VS-D05', 'VS-Q02', 'VS-A03']],
        'he-ruc-ro' => ['Hè rực rỡ', 'Linen, voan hoa và sắc xanh cho những chuyến đi.', ['VS-D03', 'VS-S01', 'VS-A01', 'VS-Q01', 'VS-A06', 'VS-V03', 'VS-S02', 'VS-K01']],
    ];

    /** Phối cùng (một chiều): mã => các mã nên mặc kèm, đúng như trong ảnh. */
    private const MIX_MATCH = [
        'VS-A01' => ['VS-Q01', 'VS-Q02', 'VS-K01'], 'VS-A02' => ['VS-Q02', 'VS-V03'], 'VS-A03' => ['VS-Q02', 'VS-V02', 'VS-V03'], 'VS-A04' => ['VS-V01', 'VS-Q02'],
        'VS-A05' => ['VS-V02', 'VS-V01'], 'VS-A06' => ['VS-V03', 'VS-K01'], 'VS-Q01' => ['VS-A01', 'VS-K01'], 'VS-Q02' => ['VS-A03', 'VS-A02', 'VS-A01'],
        'VS-V01' => ['VS-A04', 'VS-A05'], 'VS-V02' => ['VS-A05', 'VS-A03'], 'VS-V03' => ['VS-A06', 'VS-A03', 'VS-K01'], 'VS-K01' => ['VS-A01', 'VS-V03'],
    ];

    /** Kiểu dáng tương tự (hai chiều). */
    private const SIMILAR = [['VS-D02', 'VS-D05', 'VS-D06'], ['VS-D01', 'VS-D04', 'VS-D03'], ['VS-S01', 'VS-S02', 'VS-S03'], ['VS-S04', 'VS-S05']];

    public function __construct(
        private readonly TaxonomyService $taxonomy,
        private readonly ProductLinkService $links,
        private readonly CollectionService $collections,
        private readonly FacetSettings $facets,
        private readonly MediaManager $media,
        private readonly Settings $settings,
    ) {}

    public function run(): void
    {
        $this->seedCollections();
        $this->seedLinks();
        $this->seedFacets();
        $this->seedMediaFolders();
    }

    private function seedCollections(): void
    {
        $locale = StoreLocale::default();
        $images = DemoCatalog::byProduct();
        $position = 0;
        foreach (self::COLLECTIONS as $slug => [$name, $description, $codes]) {
            if (! ProductCollection::query()->where('slug', $slug)->exists()) {
                $this->collections->save(['slug' => $slug, 'status' => 'active', 'position' => $position, 'image_media_id' => $images[$codes[0]][0] ?? null,
                    'translations' => [$locale => ['name' => $name, 'description' => $description]]], $codes);
            }
            $position++;
        }
        // Tự gom: sản phẩm mới xếp vào "Đầm" hoặc "Set đồ" tự vào bộ sưu tập, không phải chọn tay.
        if (! ProductCollection::query()->where('slug', 'mac-dep-mot-mon')->exists()) {
            $categoryIds = Category::query()->whereIn('slug', ['dam', 'set-do'])->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
            $this->collections->save([
                'slug' => 'mac-dep-mot-mon', 'status' => 'active', 'position' => $position, 'image_media_id' => $images['VS-D04'][0] ?? null,
                'rules' => ['match' => 'all', 'conditions' => [['type' => 'category', 'ids' => $categoryIds]], 'in_stock_only' => false, 'include' => '', 'exclude' => ''],
                'translations' => [$locale => ['name' => 'Mặc đẹp một món', 'description' => 'Đầm và set phối sẵn, mặc là đi.']],
            ], []);
        }
    }

    private function seedLinks(): void
    {
        $types = [];
        foreach (['mix-match' => 'Phối cùng', 'similar-style' => 'Kiểu dáng tương tự'] as $code => $name) {
            $types[$code] = LinkType::query()->where('code', $code)->first()
                ?? $this->taxonomy->saveLinkType(['code' => $code, 'is_active' => true, 'position' => count($types), 'translations' => [StoreLocale::default() => ['name' => $name]]]);
        }
        if (DB::table('product_link_groups')->whereIn('link_type_id', [$types['mix-match']->id, $types['similar-style']->id])->exists()) {
            return;
        }
        $products = Product::query()->where('product_code', 'like', 'VS-%')->get()->keyBy('product_code');
        foreach (self::MIX_MATCH as $code => $mates) {
            $this->links->link($products[$code], $types['mix-match'], $mates, oneWay: true);
        }
        foreach (self::SIMILAR as $codes) {
            $this->links->link($products[$codes[0]], $types['similar-style'], array_slice($codes, 1), oneWay: false);
        }
    }

    private function seedFacets(): void
    {
        if ($this->settings->get('core', FacetSettings::SETTING) !== null) {
            return; // cửa hàng đã tự sắp bộ lọc
        }
        $locale = StoreLocale::default();
        $order = array_flip(['price', 'opt:color', 'opt:size', 'attr:fabric', 'attr:occasion', 'attr:fit', 'brand']);
        $facets = collect($this->facets->configured($locale))->sortBy(fn (array $facet): int => $order[$facet['key']] ?? 99)
            // "Chất liệu" (trục SKU của một mẫu) tắt: "Thành phần vải" đã lọc được toàn cửa hàng.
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
}
