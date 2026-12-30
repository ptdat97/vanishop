<?php

declare(strict_types=1);

namespace Modules\Catalog\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Modules\Catalog\Application\Categories\CategoryTreeQuery;
use Modules\Catalog\Application\Products\StorefrontProductQuery;
use Modules\Catalog\Application\Search\FacetSettings;
use Modules\Catalog\Application\Search\SearchSynonyms;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\Data\ProductFilters;
use Modules\Catalog\Contracts\Data\ProductSearchQuery;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Catalog\Domain\ColorFamily;
use Modules\Catalog\Domain\OptionDisplayType;
use Modules\Catalog\Domain\ProductStatus;
use Modules\Catalog\Persistence\Models\Attribute;
use Modules\Catalog\Persistence\Models\AttributeValue;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\OptionType;
use Modules\Catalog\Persistence\Models\OptionValue;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Catalog\Persistence\Models\SlugRedirect;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Support\StoreLocale;

/**
 * Hiện thực CatalogReader cho storefront (native và Storefront API). Ghi tag cache trang (ADR-051) cho dữ liệu trả ra:
 * sản phẩm `product:{id}`, trang danh sách theo danh mục/bộ sưu tập/thương hiệu, `catalog:listing` cho danh sách không cố
 * định, `catalog:taxonomy` cho mọi thứ hiển thị tên danh mục/thương hiệu/thuộc tính.
 */
final class StorefrontCatalog implements CatalogReader
{
    public function __construct(
        private readonly CategoryTreeQuery $categories,
        private readonly StorefrontProductQuery $products,
        private readonly FacetSettings $facetSettings,
        private readonly PageCacheTags $pageTags,
        private readonly SearchSynonyms $synonyms,
    ) {}

    public function categoryTree(string $locale): array
    {
        $this->pageTags->add(PageCacheTags::CATALOG_TAXONOMY);

        return $this->present($this->categories->tree(activeOnly: true, locale: $locale));
    }

    public function category(string $slug, string $locale): ?array
    {
        $category = $this->find($this->categoryTree($locale), $slug);
        if ($category !== null) {
            $this->pageTags->add('category:'.$category['id']);
        }

        return $category;
    }

    public function searchProducts(ProductFilters $filters, string $locale): array
    {
        $query = $this->toSearchQuery($filters, $locale);
        $result = $this->products->list($query, $locale);
        $this->pageTags->products(array_column($result['items'], 'id'));
        // Loại tuỳ chọn và thuộc tính lọc được: một lần đọc cho cả số đếm (`facets`) và cấu hình bộ lọc (`filters`).
        $optionTypes = $this->facetSettings->optionTypes();
        $attributes = $this->facetSettings->attributes();
        $facets = [
            'attributes' => $this->attributeFacets($attributes, $result['facets']['attribute_values'], $locale),
            'brands' => $this->brandFacets($result['facets']['brands'] ?? []),
            'options' => $this->optionFacets($optionTypes, $result['facets']['options'] ?? [], $locale),
            'price' => $result['facets']['price'] ?? null,
        ];

        return [
            'items' => $result['items'],
            'total' => $result['total'],
            'page' => $query->page,
            'per_page' => $query->limit(),
            'facets' => $facets,
            'filters' => $this->filters($facets, $optionTypes, $attributes, $locale),
        ];
    }

    public function suggestions(string $text, string $locale, int $now, int $products = 5): array
    {
        $needle = self::fold($text);
        if (mb_strlen($needle) < 2) {
            return ['products' => [], 'categories' => [], 'brands' => []];
        }

        // Tên danh mục/thương hiệu so khớp bằng PHP (bỏ dấu tiếng Việt), nên đọc cả danh sách nhưng chỉ các cột cần (L139).
        $query = $this->toSearchQuery(new ProductFilters(now: $now, text: $text, perPage: max(1, min(10, $products))), $locale);
        $needles = [$needle, ...$this->synonyms->alternatives($text)];
        $matches = fn (?string $name): bool => array_any($needles, fn (string $needle): bool => str_contains(self::fold((string) $name), $needle));
        $brands = Brand::query()->with('translations')->where('status', Brand::ACTIVE)->orderBy('position')->orderBy('slug')->get(['id', 'slug', 'logo_media_id', 'status', 'position'])
            ->filter(fn (Brand $brand): bool => $matches($brand->name))->take(3)->values();
        $logos = $this->logoUrls($brands);

        return [
            'products' => $this->products->suggestions($query, $locale),
            'categories' => array_slice(array_values(array_filter($this->categories->activeNames($locale), fn (array $category): bool => $matches($category['name']))), 0, 3),
            'brands' => $brands->map(fn (Brand $brand): array => ['slug' => $brand->slug, 'name' => $brand->name, 'logo_url' => $logos[$brand->logo_media_id ?? 0] ?? null])->all(),
        ];
    }

    public function brands(): array
    {
        $this->pageTags->add(PageCacheTags::CATALOG_TAXONOMY);

        $brands = Brand::query()->with('translations')->where('status', Brand::ACTIVE)->orderBy('position')->orderBy('slug')->get();
        $this->logoUrls($brands); // nạp logo của mọi thương hiệu một lượt, `brandView` đọc lại từ bộ nhớ của request

        return $brands->map(fn (Brand $brand): array => $this->brandView($brand))->all();
    }

    public function brand(string $slug): ?array
    {
        $brand = Brand::query()->with('translations')->where('slug', $slug)->where('status', Brand::ACTIVE)->first();
        $this->pageTags->add(PageCacheTags::CATALOG_TAXONOMY, ...($brand === null ? [] : ['brand:'.$brand->id]));
        if ($brand !== null) {
            $this->products->rememberBrand($brand);
        }

        return $brand === null ? null : [...$this->brandView($brand), 'meta_title' => $brand->meta_title, 'meta_description' => $brand->meta_description];
    }

    public function productIds(ProductFilters $filters, string $locale): array
    {
        return $this->products->ids($this->toSearchQuery($filters, $locale));
    }

    public function productsByIds(array $productIds, string $locale, int $now): array
    {
        $this->pageTags->add(PageCacheTags::CATALOG_TAXONOMY);
        $this->pageTags->products($productIds);

        return $this->products->byIds($productIds, $locale, $now);
    }

    public function slugRedirect(string $subject, string $slug, string $locale): ?string
    {
        // Slug riêng của bản dịch ở ngôn ngữ đang xem trước, rồi slug gốc (L44).
        $redirect = SlugRedirect::query()->where('subject', $subject)->where('slug', $slug)->whereIn('locale', [$locale, ''])->orderByDesc('locale')->first();
        $model = match ($redirect?->subject) {
            Product::SLUG_SUBJECT => Product::query()->with('translations')->find($redirect->subject_id),
            Category::SLUG_SUBJECT => Category::query()->with('translations')->find($redirect->subject_id),
            Brand::SLUG_SUBJECT => Brand::query()->find($redirect->subject_id),
            default => null,
        };

        return match (true) {
            $model instanceof Brand => (string) $model->slug,
            $model instanceof Product, $model instanceof Category => $model->slugFor($locale),
            default => null,
        };
    }

    public function discontinuedProduct(string $slug, string $locale): ?array
    {
        $product = Product::query()->with('translations')->whereLocalizedSlug($slug, $locale)->where('status', ProductStatus::Archived->value)->orderByDesc('id')->first();
        if ($product === null) {
            return null;
        }
        $categoryId = $product->primary_category_id ?? $product->categories()->orderBy('categories.id')->value('categories.id');
        $category = $categoryId === null ? null : Category::query()->with('translations')->where('status', 'active')->find($categoryId);

        return ['name' => (string) $product->translate('name', $locale), 'category_slug' => $category?->slugFor($locale)];
    }

    public function productDetail(string $slug, string $locale, int $now): ?array
    {
        $detail = $this->products->detail($slug, $locale, $now);
        $this->pageTags->add(PageCacheTags::CATALOG_TAXONOMY);
        if ($detail !== null) {
            $this->pageTags->products([(int) $detail['id']]);
        }

        return $detail;
    }

    public function sellableVariants(array $variantIds, string $locale, int $now): array
    {
        return $variantIds === [] ? [] : $this->products->sellable($variantIds, $locale, $now);
    }

    /**
     * Chuẩn hoá để so khớp tên: chữ thường, bỏ dấu tiếng Việt (đ → d).
     */
    private static function fold(string $value): string
    {
        return Str::lower(Str::ascii(trim($value)));
    }

    /**
     * Slug/mã không tồn tại trong phạm vi → lọc ra rỗng (không âm thầm bỏ bộ lọc).
     */
    private function toSearchQuery(ProductFilters $filters, string $locale): ProductSearchQuery
    {
        $categoryId = $filters->categorySlug === null ? null
            : ($this->find($this->categories->loadedActive($locale) ?? [], $filters->categorySlug)['id']
                ?? Category::query()->whereLocalizedSlug($filters->categorySlug, $locale)->where('status', 'active')->orderBy('id')->value('id') ?? -1);
        $collectionId = $filters->collectionSlug === null ? null
            : (ProductCollection::query()->wherePublishedSlug($filters->collectionSlug, $locale)->value('id') ?? -1);

        $brandIds = $filters->brandSlugs === [] ? []
            : (Brand::query()->whereIn('slug', $filters->brandSlugs)->where('status', Brand::ACTIVE)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all() ?: [-1]);

        $attributeValueIds = [];
        foreach ($filters->attributes as $code => $valueCodes) {
            $attribute = Attribute::query()->with('values')->where('code', $code)->where('kind', 'spec')->first();
            $ids = $attribute?->values->whereIn('code', $valueCodes)->pluck('id')->all() ?? [];
            $attributeValueIds[$attribute->id ?? -1] = $ids === [] ? [-1] : $ids;
        }

        $this->tagListing($categoryId, $collectionId, $brandIds);

        return new ProductSearchQuery(
            brandIds: $brandIds,
            now: $filters->now,
            text: $filters->text,
            categoryId: $categoryId,
            collectionId: $collectionId,
            attributeValueIds: $attributeValueIds,
            sort: in_array($filters->sort, ProductSearchQuery::SORTS, true) ? $filters->sort : ProductSearchQuery::SORT_NEWEST,
            page: $filters->page,
            perPage: $filters->perPage,
            priceMin: $filters->priceMin,
            priceMax: $filters->priceMax,
            options: $this->optionFilters($filters->options),
        );
    }

    /**
     * Tag cache trang cho phạm vi danh sách: sản phẩm mới vào danh mục/bộ sưu tập/thương hiệu làm danh sách đó hết hiệu
     * lực; không theo phạm vi nào (mới nhất, tìm kiếm, tất cả) thì theo mọi thay đổi sản phẩm (`catalog:listing`).
     *
     * @param  list<int>  $brandIds
     */
    private function tagListing(?int $categoryId, ?int $collectionId, array $brandIds): void
    {
        $scopes = [
            ...($categoryId !== null && $categoryId > 0 ? ['category:'.$categoryId] : []),
            ...($collectionId !== null && $collectionId > 0 ? ['collection:'.$collectionId] : []),
            ...array_map(fn (int $id): string => 'brand:'.$id, array_filter($brandIds, fn (int $id): bool => $id > 0)),
        ];
        $this->pageTags->add(PageCacheTags::CATALOG_TAXONOMY, ...($scopes === [] ? [PageCacheTags::CATALOG_LISTING] : $scopes));
    }

    /**
     * Bộ lọc để hiển thị theo cấu hình Admin (§3.5-1): đúng thứ tự, bỏ facet tắt hoặc không có giá trị trong kết quả.
     * `param` là khoá query của Storefront API / trang danh sách (`brand`, `opt.<mã>` = `opt[<mã>]`, `attr.<mã>` = `attr[<mã>]`).
     *
     * @param  array{attributes: list<array<string, mixed>>, brands: list<array<string, mixed>>, options: list<array{code: string, name: string, display_type: string, values: list<array{value: string, label: string, count: int, swatch?: string}>}>, price: array{min: int, max: int}|null}  $facets
     * @param  Collection<int, OptionType>  $types
     * @param  Collection<int, Attribute>  $specs
     * @return list<array{key: string, param: string, label: string, display: string, options: list<array{value: string, label: string, count: int, swatch?: string}>, range?: array{min: int, max: int}}>
     */
    private function filters(array $facets, Collection $types, Collection $specs, string $locale): array
    {
        $attributes = collect($facets['attributes'])->keyBy('code');
        $optionTypes = collect($facets['options'])->keyBy('code');
        $filters = [];
        foreach ($this->facetSettings->configured($locale, $types, $specs) as $facet) {
            if (! $facet['enabled']) {
                continue;
            }
            if ($facet['type'] === 'price') {
                // Khoảng giá: không có lựa chọn rời, client hiện hai ô nhập (`price_min`, `price_max`) trong `range`.
                if ($facets['price'] !== null && $facets['price']['min'] < $facets['price']['max']) {
                    $filters[] = ['key' => 'price', 'param' => 'price', 'label' => $facet['label'], 'display' => 'range', 'options' => [], 'range' => $facets['price']];
                }

                continue;
            }
            [$param, $options] = match ($facet['type']) {
                'brand' => ['brand', array_map(fn (array $brand): array => ['value' => (string) $brand['slug'], 'label' => (string) $brand['name'], 'count' => (int) $brand['count']], $facets['brands'])],
                'option' => ["opt.{$facet['code']}", $optionTypes[$facet['code']]['values'] ?? []],
                default => ["attr.{$facet['code']}", array_map(fn (array $value): array => ['value' => (string) $value['code'], 'label' => (string) ($value['label'] ?? $value['code']), 'count' => (int) $value['count']], $attributes[$facet['code']]['values'] ?? [])],
            };
            if ($options !== []) {
                $filters[] = ['key' => $facet['key'], 'param' => $param, 'label' => $facet['label'], 'display' => $facet['display'], 'options' => $options];
            }
        }

        return $filters;
    }

    /**
     * Mã lọc theo loại tuỳ chọn từ query: bỏ mã rỗng/quá dài và trùng. Loại không tồn tại vẫn giữ → không sản phẩm nào khớp
     * (không âm thầm bỏ bộ lọc).
     *
     * @param  array<string, list<string>>  $options
     * @return array<string, list<string>>
     */
    private function optionFilters(array $options): array
    {
        $clean = [];
        foreach ($options as $typeCode => $tokens) {
            $tokens = array_values(array_unique(array_filter(array_map('strval', $tokens), fn (string $token): bool => $token !== '' && mb_strlen($token) <= 32)));
            if ($tokens !== [] && mb_strlen((string) $typeCode) <= 32) {
                $clean[(string) $typeCode] = $tokens;
            }
        }

        return $clean;
    }

    /**
     * Facet theo loại tuỳ chọn lọc được (ADR-045), theo thứ tự loại. Loại ô màu: lựa chọn là nhóm màu (nhãn theo ngôn ngữ,
     * màu đại diện), theo thứ tự nhóm màu; loại khác: mã giá trị, nhãn là tên giá trị, theo thứ tự nhóm → vị trí giá trị.
     *
     * @param  Collection<int, OptionType>  $types  loại tuỳ chọn lọc được ({@see FacetSettings::optionTypes()})
     * @param  array<string, array<string, int>>  $counts  mã loại => mã lọc => số sản phẩm
     * @return list<array{code: string, name: string, display_type: string, values: list<array{value: string, label: string, count: int, swatch?: string}>}>
     */
    private function optionFacets(Collection $types, array $counts, string $locale): array
    {
        $types = $types->filter(fn (OptionType $type): bool => isset($counts[$type->code]));
        // Ô màu lọc theo nhóm màu: chỉ loại khác mới cần giá trị tuỳ chọn.
        $types->filter(fn (OptionType $type): bool => $type->display_type !== OptionDisplayType::Swatch)
            ->load(['values' => fn (Builder $query) => $query->orderBy('group')->orderBy('position'), 'values.translations']);
        $facets = [];
        foreach ($types as $type) {
            $typeCounts = $counts[$type->code] ?? [];
            if ($type->display_type === OptionDisplayType::Swatch) {
                $values = [];
                foreach (ColorFamily::cases() as $family) {
                    if (isset($typeCounts[$family->value])) {
                        $values[] = ['value' => $family->value, 'label' => __("catalog::labels.color_family.{$family->value}", [], $locale), 'count' => (int) $typeCounts[$family->value], 'swatch' => $family->swatch()];
                    }
                }
            } else {
                $values = $type->values->filter(fn (OptionValue $value): bool => isset($typeCounts[$value->code]))->unique('code')
                    ->map(fn (OptionValue $value): array => ['value' => $value->code, 'label' => (string) ($value->label($locale) ?: $value->code), 'count' => (int) $typeCounts[$value->code]])
                    ->values()->all();
            }
            if ($values !== []) {
                $facets[] = ['code' => $type->code, 'name' => (string) ($type->translate('name', $locale) ?? $type->code), 'display_type' => $type->display_type->value, 'values' => $values];
            }
        }

        return $facets;
    }

    /**
     * @param  Collection<int, Attribute>  $attributes  thuộc tính lọc được đã đọc ({@see FacetSettings::attributes()})
     * @param  array<int, int>  $counts
     * @return list<array<string, mixed>>
     */
    private function attributeFacets(Collection $attributes, array $counts, string $locale): array
    {
        if ($counts === []) {
            return [];
        }

        $known = $attributes->keyBy('id');
        $values = AttributeValue::query()->with('translations')->whereIn('id', array_keys($counts))->orderBy('position')->get();
        foreach ($values as $value) {
            if ($known->has($value->attribute_id)) {
                $value->setRelation('attribute', $known->get($value->attribute_id));
            }
        }

        return $values->loadMissing('attribute.translations')
            ->groupBy('attribute_id')
            ->map(fn (mixed $values): array => [
                'code' => $values->first()->attribute->code,
                'name' => $values->first()->attribute->translate('name', $locale),
                'values' => $values->map(fn (AttributeValue $value): array => [
                    'code' => $value->code,
                    'label' => $value->translate('label', $locale),
                    'count' => $counts[$value->id] ?? 0,
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array<string, mixed>>
     */
    private function present(array $nodes): array
    {
        return array_map(fn (array $node): array => [
            'id' => $node['id'],
            'slug' => $node['slug'],
            'slugs' => $node['slugs'],
            'locales' => $node['locales'],
            'name' => $node['name'],
            ...RichText::description($node['description']),
            'meta_title' => $node['meta_title'] ?? null,
            'meta_description' => $node['meta_description'] ?? null,
            'image_url' => $node['image_url'],
            ...(isset($node['responsive_image']) ? ['responsive_image' => $node['responsive_image']] : []),
            'children' => $this->present($node['children']),
        ], $nodes);
    }

    /**
     * Tìm danh mục trong cây; kèm `breadcrumb` = đường từ gốc tới chính nó (cùng dạng breadcrumb của PDP).
     *
     * @param  list<array<string, mixed>>  $nodes
     * @param  list<array{id: int, slug: string, name: string}>  $trail
     * @return array<string, mixed>|null
     */
    private function find(array $nodes, string $slug, array $trail = []): ?array
    {
        foreach ($nodes as $node) {
            $path = [...$trail, ['id' => $node['id'], 'slug' => $node['slug'], 'name' => $node['name']]];
            // Slug theo ngôn ngữ hoặc slug gốc (link cũ/chưa có slug riêng — trang chuyển hướng 301 sang slug riêng).
            if ($node['slug'] === $slug || ($node['slugs'][StoreLocale::default()] ?? null) === $slug) {
                return [...$node, 'breadcrumb' => $path];
            }
            $found = $this->find($node['children'], $slug, $path);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * @return array{id: int, code: string, slug: string, name: string, description: ?string, description_html?: string, logo_url: ?string, logo_srcset: string}
     */
    private function brandView(Brand $brand): array
    {
        return [
            'id' => $brand->id,
            'code' => $brand->code,
            'slug' => $brand->slug,
            'name' => $brand->name,
            ...RichText::description($brand->description),
            // Logo từ Thư viện ảnh (bản thu nhỏ 400px).
            'logo_url' => $brand->logo_media_id === null ? null : app(MediaUrls::class)->url($brand->logo_media_id, 400),
            'logo_srcset' => app(MediaUrls::class)->srcset($brand->logo_media_id),
        ];
    }

    /**
     * @param  Collection<int, Brand>  $brands
     * @return array<int, string> media id => URL logo 400px
     */
    private function logoUrls(Collection $brands): array
    {
        $ids = array_values(array_map('intval', $brands->pluck('logo_media_id')->filter()->all()));

        return $ids === [] ? [] : app(MediaUrls::class)->urls($ids, 400);
    }

    /**
     * @param  array<int, int>  $counts  brand id => số sản phẩm
     * @return list<array{slug: string, name: string, count: int}>
     */
    private function brandFacets(array $counts): array
    {
        if ($counts === []) {
            return [];
        }

        return collect($this->products->brandsByIds(array_keys($counts)))
            ->filter(fn (Brand $brand): bool => $brand->status === Brand::ACTIVE)
            ->sortBy([['position', 'asc'], ['slug', 'asc']])
            ->map(fn (Brand $brand): array => ['slug' => $brand->slug, 'name' => $brand->name, 'count' => $counts[$brand->id] ?? 0])
            ->values()->all();
    }
}
