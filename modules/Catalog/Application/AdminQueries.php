<?php

declare(strict_types=1);

namespace Modules\Catalog\Application;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Products\VariantOptions;
use Modules\Catalog\Application\Search\SearchTextMatch;
use Modules\Catalog\Domain\AttributeKind;
use Modules\Catalog\Domain\OptionDisplayType;
use Modules\Catalog\Domain\ProductStatus;
use Modules\Catalog\Persistence\Models\Attribute;
use Modules\Catalog\Persistence\Models\AttributeValue;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\LinkType;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Persistence\Models\OptionType;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Shared\Contracts\Markets;
use Modules\Shared\Domain\Text\VietnameseText;
use Modules\Shared\Http\ListSort;
use Modules\Shared\Support\StoreLocale;

/**
 * Truy vấn đọc cho màn hình Admin của Catalog — controller không tự truy vấn (R9).
 */
final class AdminQueries
{
    public function mediaByChecksum(string $checksum): ?Media
    {
        return Media::query()->where('checksum', $checksum)->first();
    }

    /**
     * @return Collection<int, ProductCollection>
     */
    public function collections(): Collection
    {
        return ProductCollection::query()->with('translations')->withCount('products')->orderBy('position')->orderBy('slug')->get();
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Media> id => media
     */
    public function mediaByIds(array $ids): Collection
    {
        return Media::query()->whereKey($ids)->get()->keyBy('id');
    }

    /**
     * @return Collection<int, LinkType>
     */
    public function linkTypesWithUsage(): Collection
    {
        return LinkType::query()->with('translations')->withCount('groups')->orderBy('position')->orderBy('code')->get();
    }

    /**
     * @return Collection<int, OptionType>
     */
    public function optionTypes(): Collection
    {
        return OptionType::query()->with(['translations', 'values.translations'])->orderBy('position')->orderBy('code')->get();
    }

    public function linkType(int $id): LinkType
    {
        return LinkType::query()->findOrFail($id);
    }

    /**
     * @return Collection<int, Brand>
     */
    public function brandsWithUsage(): Collection
    {
        return Brand::query()->with('translations')->withCount('products')->orderBy('position')->orderBy('slug')->get();
    }

    /**
     * @return Collection<int, Attribute>
     */
    public function attributesWithUsage(): Collection
    {
        return Attribute::query()->with(['translations'])->withCount('values')->orderBy('position')->orderBy('code')->get();
    }

    public function media(int $id): ?Media
    {
        return Media::query()->find($id);
    }

    /**
     * Danh sách sản phẩm Admin: tìm theo từ khoá (không dấu), trạng thái, bộ lọc `category` (gồm danh mục con), `brand` (id hoặc
     * `none` = chưa có thương hiệu), `collection`, `missing` (một mục của MISSING — stabilization A4), id do bộ lọc plugin trả,
     * sắp xếp.
     *
     * @param  array{category?: int|null, brand?: int|string|null, collection?: int|null, missing?: string|null}  $filters
     * @param  list<int>|null  $pluginIds  null = không lọc theo plugin
     * @return LengthAwarePaginator<int, Product>
     */
    public function products(string $search, ?ProductStatus $status, array $filters, ?array $pluginIds, ?ListSort $sort, int $perPage): LengthAwarePaginator
    {
        return $this->productQuery($search, $status, $filters, $pluginIds)
            ->with(['translations', 'brand.translations', 'commonImages.media'])
            ->withCount('variants')
            ->when($sort, fn (\Illuminate\Contracts\Database\Query\Builder $query) => $sort->apply($query), fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query->orderByDesc('updated_at')->orderByDesc('id'))
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Id mọi sản phẩm khớp bộ lọc của danh sách ("Chọn tất cả kết quả lọc", A5) — tối đa `$limit`.
     *
     * @param  array{category?: int|null, brand?: int|string|null, collection?: int|null, missing?: string|null}  $filters
     * @param  list<int>|null  $pluginIds
     * @return array{ids: list<int>, total: int}
     */
    public function productIds(string $search, ?ProductStatus $status, array $filters, ?array $pluginIds, int $limit): array
    {
        $query = $this->productQuery($search, $status, $filters, $pluginIds);

        return [
            'ids' => (clone $query)->orderByDesc('updated_at')->orderByDesc('id')->limit($limit)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all(),
            'total' => $query->count(),
        ];
    }

    /**
     * @param  array{category?: int|null, brand?: int|string|null, collection?: int|null, missing?: string|null}  $filters
     * @param  list<int>|null  $pluginIds
     * @return Builder<Product>
     */
    private function productQuery(string $search, ?ProductStatus $status, array $filters, ?array $pluginIds): Builder
    {
        $category = $filters['category'] ?? null;
        $brand = $filters['brand'] ?? null;
        $collection = $filters['collection'] ?? null;
        $missing = $filters['missing'] ?? null;

        return Product::query()
            ->when($search !== '', fn (\Illuminate\Contracts\Database\Query\Builder $query) => SearchTextMatch::apply($query, VietnameseText::tokens($search), 'search_text'))
            ->when($status !== null, fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query->where('status', $status))
            ->when($category !== null, fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query->whereIn('id', DB::table('category_product')->whereIn('category_id', $this->categoryWithDescendants((int) $category))->select('product_id')))
            ->when($brand === 'none', fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query->whereNull('brand_id'))
            ->when(is_int($brand), fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query->where('brand_id', $brand))
            ->when($collection !== null, fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query->whereIn('id', DB::table('collection_product')->where('collection_id', $collection)->select('product_id')))
            ->when($missing !== null, fn (\Illuminate\Contracts\Database\Query\Builder $query) => $this->whereMissing($query, (string) $missing))
            ->when($pluginIds !== null, fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query->whereIn('id', $pluginIds));
    }

    /**
     * Dữ liệu Catalog còn thiếu của từng sản phẩm (stabilization A4) — vài truy vấn cho cả trang, không theo từng dòng. Giá thiếu
     * do Pricing báo ở tổng quan giá.
     *
     * @param  list<int>  $productIds
     * @return array<int, list<string>> product id => mục thiếu (khoá của MISSING)
     */
    public function missingData(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        $result = array_fill_keys($productIds, []);
        foreach (array_keys($this->missingLabels()) as $key) {
            $ids = $this->whereMissing(Product::query()->whereKey($productIds), $key)->pluck('id');
            foreach ($ids as $id) {
                $result[(int) $id][] = $key;
            }
        }

        return $result;
    }

    /** Loại dữ liệu thiếu có thể lọc, theo thứ tự ưu tiên khi hiển thị. */
    public const array MISSING = [
        'variants' => 'catalog::texts.admin_queries.no_sku',
        'image' => 'catalog::texts.admin_queries.no_image',
        'category' => 'catalog::texts.admin_queries.no_category',
        'weight' => 'catalog::texts.admin_queries.sku_missing_weight',
        'description' => 'catalog::texts.admin_queries.no_description',
        'origin' => 'catalog::texts.admin_queries.no_origin',
        'attributes' => 'catalog::texts.admin_queries.no_attributes',
        'customs' => 'catalog::texts.admin_queries.no_customs',
    ];

    /**
     * Mục của MISSING đang có nghĩa: dữ liệu hải quan chỉ cần khi cửa hàng chuẩn bị bán bằng tiền tệ khác (ADR-061).
     *
     * @return array<string, string>
     */
    public function missingLabels(): array
    {
        return count(app(Markets::class)->currencies()) > 1 ? self::MISSING : array_diff_key(self::MISSING, ['customs' => true]);
    }

    /**
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    private function whereMissing(Builder $query, string $key): Builder
    {
        $variants = fn () => DB::table('variants')->whereColumn('variants.product_id', 'products.id');

        return match ($key) {
            'variants' => $query->whereNotExists($variants()),
            'image' => $query->doesntHave('commonImages'),
            'category' => $query->whereNotExists(DB::table('category_product')->whereColumn('category_product.product_id', 'products.id')),
            'weight' => $query->whereExists($variants()->where('variants.status', 'active')->where(fn (\Illuminate\Contracts\Database\Query\Builder $weight) => $weight->whereNull('variants.weight_gram')->orWhere('variants.weight_gram', '<=', 0))
                // Set không nhập khối lượng: cộng từ các món.
                ->whereNotExists(DB::table('variant_components')->whereColumn('variant_components.variant_id', 'variants.id'))),
            'description' => $query->whereNotExists(DB::table('product_translations')->whereColumn('product_translations.product_id', 'products.id')
                ->where('product_translations.locale', StoreLocale::default())->whereNotNull('description')->where('description', '!=', '')),
            // Nhãn hàng hoá: xuất xứ; chất liệu, cách giặt là thuộc tính khách xem được.
            'origin' => $query->whereNull('origin_country'),
            'attributes' => $query->whereNotExists(DB::table('product_attribute_values')->join('attributes', 'attributes.id', '=', 'product_attribute_values.attribute_id')
                ->whereColumn('product_attribute_values.product_id', 'products.id')->where('attributes.kind', '!=', AttributeKind::Internal->value)),
            'customs' => $query->where(fn (Builder $customs) => $customs->whereNull('hs_code')->orWhereNull('origin_country')->orWhereNull('customs_description')),
            default => $query,
        };
    }

    /**
     * @return list<int> danh mục và mọi danh mục con cháu
     */
    public function categoryWithDescendants(int $categoryId): array
    {
        $ids = [$categoryId];
        $frontier = [$categoryId];
        while ($frontier !== []) {
            $frontier = array_values(array_diff(Category::query()->whereIn('parent_id', $frontier)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all(), $ids));
            $ids = [...$ids, ...$frontier];
        }

        return $ids;
    }

    /**
     * Sản phẩm chọn được làm món của set: khớp từ khoá (tên, mã, SKU), còn SKU đang bán, không phải chính sản phẩm set, không
     * phải set khác, chưa ngừng bán. Gồm cả bản nháp — món chỉ bán trong set.
     *
     * @return Collection<int, Product>
     */
    public function setCandidates(Product $product, string $search, int $limit): Collection
    {
        return $this->withVariantOptions($this->productQuery($search, null, [], null)
            ->whereKeyNot($product->id)->where('status', '!=', ProductStatus::Archived)
            ->whereExists(DB::table('variants')->whereColumn('variants.product_id', 'products.id')->where('variants.status', 'active'))
            ->whereNotExists(DB::table('variant_components as vc')->join('variants as v', 'v.id', '=', 'vc.variant_id')->whereColumn('v.product_id', 'products.id'))
            ->orderByDesc('updated_at')->orderByDesc('id')->limit($limit)->get());
    }

    /**
     * @param  list<int>  $variantIds
     * @return array<int, int> SKU => sản phẩm
     */
    public function productIdsOfVariants(array $variantIds): array
    {
        return DB::table('variants')->whereIn('id', $variantIds)->pluck('product_id', 'id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * Sản phẩm kèm SKU và tuỳ chọn của SKU (thẻ "Set gồm các món").
     *
     * @param  list<int>  $ids
     * @return Collection<int, Product> id => sản phẩm
     */
    public function productsWithVariants(array $ids): Collection
    {
        return $ids === [] ? new Collection : $this->withVariantOptions(Product::query()->whereKey($ids)->get())->keyBy('id');
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return Collection<int, Product>
     */
    private function withVariantOptions(Collection $products): Collection
    {
        $products->load(['translations', 'variants']);
        VariantOptions::load(new Collection($products->flatMap(fn (Product $product) => $product->variants)->all()));

        return $products;
    }

    public function productExists(int $id): bool
    {
        return Product::query()->whereKey($id)->exists();
    }

    /**
     * @return Collection<int, Attribute>
     */
    public function attributes(): Collection
    {
        return Attribute::query()->with(['translations', 'values.translations'])->orderBy('position')->orderBy('code')->get();
    }

    /**
     * Lựa chọn cho điều kiện bộ sưu tập tự động: thuộc tính có giá trị, tuỳ chọn theo mã lọc (ô màu theo nhóm màu — như
     * khách lọc ở storefront; loại khác theo mã giá trị).
     *
     * @return array{attributes: list<array{id: int, label: string, values: list<array{id: int, label: string}>}>, options: list<array{id: int, label: string, values: list<array{id: string, label: string}>}>}
     */
    public function collectionRuleOptions(): array
    {
        $attributes = $this->attributes()->filter(fn (Attribute $attribute): bool => $attribute->values->isNotEmpty())
            ->map(fn (Attribute $attribute): array => [
                'id' => $attribute->id,
                'label' => (string) ($attribute->translate('name') ?? $attribute->code),
                'values' => $attribute->values->map(fn (AttributeValue $value): array => ['id' => $value->id, 'label' => (string) ($value->translate('label') ?? $value->code)])->values()->all(),
            ])->values()->all();

        $options = [];
        foreach ($this->optionTypes() as $type) {
            $values = [];
            foreach ($type->values as $value) {
                $token = $value->filter_token;
                if ($token === null || $token === '' || isset($values[$token])) {
                    continue;
                }
                $values[$token] = ['id' => $token, 'label' => $type->display_type === OptionDisplayType::Swatch
                    ? __("catalog::labels.color_family.{$token}") : (string) ($value->label() ?: $value->code)];
            }
            if ($values !== []) {
                $options[] = ['id' => $type->id, 'label' => (string) ($type->translate('name') ?? $type->code), 'values' => array_values($values)];
            }
        }

        return ['attributes' => $attributes, 'options' => $options];
    }

    /**
     * @return Collection<int, LinkType>
     */
    public function linkTypes(): Collection
    {
        return LinkType::query()->with('translations')->orderBy('position')->orderBy('code')->get();
    }

    /**
     * @return Collection<int, Brand>
     */
    public function brands(): Collection
    {
        return Brand::query()->with('translations')->orderBy('position')->orderBy('slug')->get(['id', 'slug', 'code', 'status', 'position', 'logo_media_id', 'lock_version']);
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Product> id => sản phẩm
     */
    public function productsByIds(array $ids): Collection
    {
        return Product::query()->with('translations')->whereKey($ids)->get()->keyBy('id');
    }
}
