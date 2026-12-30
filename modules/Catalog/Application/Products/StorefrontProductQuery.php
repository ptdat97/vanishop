<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Media\ImageSizes;
use Modules\Catalog\Application\Media\MediaModels;
use Modules\Catalog\Application\Search\ProductSearch;
use Modules\Catalog\Contracts\Data\DefaultWeight;
use Modules\Catalog\Contracts\Data\ProductSearchQuery;
use Modules\Catalog\Contracts\Data\SellableVariant;
use Modules\Catalog\Contracts\Data\VariantComponent;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Catalog\Domain\AttributeInputType;
use Modules\Catalog\Domain\AttributeKind;
use Modules\Catalog\Domain\OptionDisplayType;
use Modules\Catalog\Domain\PublishWindow;
use Modules\Catalog\Domain\VariantStatus;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\LinkType;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Persistence\Models\Mediable;
use Modules\Catalog\Persistence\Models\OptionType;
use Modules\Catalog\Persistence\Models\OptionValue;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\ProductAttributeValue;
use Modules\Catalog\Persistence\Models\ProductOption;
use Modules\Catalog\Persistence\Models\ProductOptionValue;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Catalog\Persistence\Models\Video;
use Modules\Extension\Facades\Hook;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\Countries;

/**
 * Dữ liệu sản phẩm cho storefront (native và Storefront API dùng chung — ADR-009).
 * Chỉ trả sản phẩm đang hiển thị; thuộc tính internal không bao giờ lộ ra. Scoped: thương hiệu và loại tuỳ chọn của thẻ tra một
 * lần mỗi request (trang chủ nhiều khối sản phẩm dùng chung vài thương hiệu/loại).
 */
final class StorefrontProductQuery
{
    /** @var array<int, Brand> */
    private array $brands = [];

    /** @var array<int, Product> Sản phẩm đã nạp chi tiết, dùng lại khi dựng giỏ trong cùng request. */
    private array $detailedProducts = [];

    /** @var array<int, Product> Sản phẩm đã nạp quan hệ cho thẻ trong request. */
    private array $summaryProducts = [];

    /** @var array<int, Product> Sản phẩm đã nạp tên/slug cho CatalogLookup trong request. */
    private array $lookupProducts = [];

    /** @var array<string, array<string, mixed>|null> */
    private array $detailMemo = [];

    /** @var array<int, OptionType> */
    private array $optionTypes = [];

    /** @var array<int, OptionValue> giá trị tuỳ chọn (kèm bản dịch) đã nạp trong request — các khối sản phẩm dùng chung */
    private array $optionValues = [];

    public function __construct(
        private readonly ProductSearch $search,
        private readonly ProductLinkService $links,
        private readonly VideoDrivers $videos,
        private readonly Settings $settings,
        private readonly MediaModels $mediaModels,
        private readonly MediaUrls $mediaUrls,
        private readonly EloquentVariantComponents $components,
    ) {}

    /**
     * @return array{items: list<array<string, mixed>>, total: int, facets: array<string, mixed>}
     */
    public function list(ProductSearchQuery $query, string $locale): array
    {
        $filtered = Hook::filter('vani.catalog.listing.query', $query);
        $result = $this->search->search($filtered instanceof ProductSearchQuery ? $filtered : $query);

        $products = $this->productsForSummaries($result->productIds)->keyBy('id');

        $items = [];
        foreach ($result->productIds as $id) {
            $product = $products->get($id);
            if ($product !== null) {
                $items[] = $this->summary($product, $locale);
            }
        }

        return ['items' => $items, 'total' => $result->total, 'facets' => $result->facets];
    }

    /**
     * Chỉ id sản phẩm của trang (không đếm, không facet, không nạp sản phẩm) — cùng hook truy vấn với `list`.
     *
     * @return list<int>
     */
    public function ids(ProductSearchQuery $query): array
    {
        $filtered = Hook::filter('vani.catalog.listing.query', $query);

        return $this->search->ids($filtered instanceof ProductSearchQuery ? $filtered : $query);
    }

    /**
     * Gợi ý khi gõ ô tìm kiếm (L139): cùng sản phẩm, thứ tự và ảnh bìa với `list`, nhưng không đếm, không facet và chỉ nạp tên,
     * slug, ảnh bìa. SKU chỉ nạp cho sản phẩm không có ảnh chung.
     *
     * @return list<array{id: int, slug: string, name: string|null, image_url: string|null}>
     */
    public function suggestions(ProductSearchQuery $query, string $locale): array
    {
        $ids = $this->ids($query);
        if ($ids === []) {
            return [];
        }
        $products = Product::query()
            ->with(['translations' => fn (Builder $translations) => $translations->select(['id', 'product_id', 'locale', 'name', 'slug']), 'commonImages'])
            ->whereIn('id', $ids)
            ->get(['id', 'slug'])
            ->keyBy('id');
        // Ảnh bìa là ảnh chung đầu tiên: chỉ tra media của ảnh đó.
        $this->mediaModels->attach($products->map(fn (Product $product): ?Mediable => $product->commonImages->first())->filter());

        $withoutImage = $products->filter(fn (Product $product): bool => $product->commonImages->first()?->media === null);
        if ($withoutImage->isNotEmpty()) {
            $withoutImage->load(self::activeVariants());
            $this->mediaModels->attach($withoutImage->flatMap(fn (Product $product) => $product->variants)->flatMap(fn (Variant $variant) => $variant->gallery));
        }

        $items = [];
        foreach ($ids as $id) {
            $product = $products->get($id);
            if ($product !== null) {
                $cover = $product->commonImages->first()->media ?? self::variantCover($product->variants);
                $items[] = [
                    'id' => (int) $product->id,
                    'slug' => $product->slugFor($locale),
                    'name' => $product->translate('name', $locale),
                    'image_url' => $cover?->url(400, ImageSizes::PRODUCT),
                ];
            }
        }

        return $items;
    }

    /**
     * Sản phẩm đang hiển thị theo id product, giữ thứ tự `$productIds`; id trùng/không hiển thị bị bỏ.
     *
     * @param  list<int>  $productIds
     * @return list<array<string, mixed>>
     */
    public function byIds(array $productIds, string $locale, int $now): array
    {
        $ids = array_values(array_unique(array_filter($productIds, fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $at = new \DateTimeImmutable("@{$now}");
        $products = $this->productsForSummaries($ids)
            ->filter(fn (Product $product): bool => PublishWindow::isVisible($product->status, $product->publishWindow(), $at))
            ->keyBy('id');

        $items = [];
        foreach ($ids as $id) {
            if ($products->has($id)) {
                $items[] = $this->summary($products->get($id), $locale);
            }
        }

        return $items;
    }

    /**
     * Thông tin công khai tối thiểu cho CatalogLookup; model được chia sẻ với các lượt dựng thẻ cùng request.
     *
     * @param  list<int>  $productIds
     * @return list<array{id: int, slug: string, name: string}>
     */
    public function visibleReferences(array $productIds, string $locale): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        $missing = [];
        foreach ($productIds as $productId) {
            if (isset($this->summaryProducts[$productId]) || isset($this->detailedProducts[$productId]) || isset($this->lookupProducts[$productId])) {
                continue;
            }

            $missing[] = $productId;
        }

        if ($missing !== []) {
            foreach (Product::query()->with('translations')->whereIn('id', $missing)->get() as $product) {
                $this->lookupProducts[(int) $product->id] = $product;
            }
        }

        $now = new \DateTimeImmutable;
        $visible = [];
        foreach ($productIds as $productId) {
            $product = $this->summaryProducts[$productId] ?? $this->detailedProducts[$productId] ?? $this->lookupProducts[$productId] ?? null;
            if ($product !== null && PublishWindow::isVisible($product->status, $product->publishWindow(), $now)) {
                $visible[] = ['id' => (int) $product->id, 'slug' => $product->slugFor($locale), 'name' => (string) $product->translate('name', $locale)];
            }
        }

        return $visible;
    }

    /**
     * Dùng lại model dựng thẻ đã nạp trong request, kể cả khi plugin gọi ProductCards sau trang chi tiết.
     * Model chi tiết được clone và giới hạn SKU đang bán để giữ nguyên nội dung của thẻ.
     *
     * @param  list<int>  $productIds
     * @return EloquentCollection<int, Product>
     */
    private function productsForSummaries(array $productIds): EloquentCollection
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        $missing = [];
        foreach ($productIds as $productId) {
            if (isset($this->summaryProducts[$productId])) {
                continue;
            }

            $detailed = $this->detailedProducts[$productId] ?? null;
            $lookup = $this->lookupProducts[$productId] ?? null;
            if ($detailed === null && $lookup !== null) {
                $lookup->loadMissing(self::summaryRelations());
                $this->withReferences(new EloquentCollection([$lookup]));
                $this->summaryProducts[$productId] = $lookup;

                continue;
            }
            if ($detailed === null) {
                $missing[] = $productId;

                continue;
            }

            $summary = clone $detailed;
            $summary->setRelation('variants', $detailed->variants->where('status', VariantStatus::Active)->values());
            $this->summaryProducts[$productId] = $summary;
        }

        if ($missing !== []) {
            $loaded = $this->withReferences(Product::query()->with(self::summaryRelations())->whereIn('id', $missing)->get());
            foreach ($loaded as $product) {
                $this->summaryProducts[(int) $product->id] = $product;
            }
        }

        return new EloquentCollection(array_values(array_filter(array_map(
            fn (int $productId): ?Product => $this->summaryProducts[$productId] ?? null,
            $productIds,
        ))));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function detail(string $slug, string $locale, int $now): ?array
    {
        $memoKey = "{$locale}|{$slug}|{$now}";
        if (array_key_exists($memoKey, $this->detailMemo)) {
            return $this->detailMemo[$memoKey];
        }

        $product = Product::query()
            ->with(['translations', 'brand', 'options.type.translations', 'optionValues.value.translations', 'primaryCategory', 'attributeValues.attribute.translations', 'attributeValues.value.translations', 'videos', 'commonImages',
                // Mọi SKU (cả ngừng bán) cho `variants`; thẻ và tổng hợp chỉ tính SKU đang bán.
                'variants' => fn (Builder $query) => $query->with(['gallery'])])
            ->whereLocalizedSlug($slug, $locale)
            ->first();

        if ($product === null || ! PublishWindow::isVisible($product->status, $product->publishWindow(), new \DateTimeImmutable("@{$now}"))) {
            return $this->detailMemo[$memoKey] = null;
        }

        // Trang chi tiết đọc mới thương hiệu, loại và giá trị tuỳ chọn rồi ghi vào bộ nhớ của request: giá trị của SKU và thẻ sản
        // phẩm (combo, liên kết) ở cùng trang dùng lại.
        $this->brands = array_replace($this->brands, array_filter([(int) $product->brand_id => $product->brand]));
        $this->optionTypes = array_replace($this->optionTypes, $product->options->pluck('type')->filter()->keyBy('id')->all());
        $this->optionValues = array_replace($this->optionValues, $product->optionValues->pluck('value')->filter()->keyBy('id')->all());
        $this->withReferences(new EloquentCollection([$product]));
        $this->detailedProducts[(int) $product->id] = $product;

        return $this->detailMemo[$memoKey] = [
            // Swatch của thẻ (`colors`) thay bằng trục chọn `options` ở trang chi tiết.
            ...$this->summary($product, $locale, includeHover: false, includeColors: false),
            'description' => $product->translate('description', $locale),
            'care_instructions' => $product->translate('care_instructions', $locale),
            'meta_title' => $product->translate('meta_title', $locale),
            'meta_description' => $product->translate('meta_description', $locale),
            // Slug theo từng ngôn ngữ (ADR-038): URL tương ứng của cùng sản phẩm, hreflang.
            'slugs' => $product->slugs(),
            'breadcrumb' => $this->breadcrumb($product->primaryCategory, $locale),
            'attributes' => $this->attributes($product->attributeValues, $locale),
            // Nước xuất xứ (nhãn hàng hoá); null = cửa hàng chưa nhập.
            'origin_country' => $product->origin_country === null ? null : ['code' => $product->origin_country, 'name' => Countries::name($product->origin_country, $locale)],
            ...$this->variantModel($product, $locale),
            'videos' => array_values(array_filter($product->videos->map(fn (Video $video): ?array => $this->videos->view($video))->all())),
            'links' => $this->links($product, $locale),
        ];
    }

    /**
     * Sản phẩm liên kết theo loại đang bật, theo thứ tự loại; chỉ có id product — tầng ghép lọc sản phẩm không hiển thị
     * và dựng thẻ sản phẩm (giá, tồn) bằng `productsByIds`.
     *
     * @return list<array{code: string, name: string|null, product_ids: list<int>}>
     */
    private function links(Product $product, string $locale): array
    {
        $linked = $this->links->linkedProductIds($product->id);
        if ($linked === []) {
            return [];
        }

        return LinkType::query()->with('translations')->whereKey(array_keys($linked))->where('is_active', true)->orderBy('position')->orderBy('id')->get()
            ->map(fn (LinkType $type): array => ['code' => $type->code, 'name' => $type->translate('name', $locale), 'product_ids' => $linked[$type->id]])
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $variantIds
     * @return array<int, SellableVariant>
     */
    public function sellable(array $variantIds, string $locale, int $now): array
    {
        $at = new \DateTimeImmutable("@{$now}");
        $defaultWeight = DefaultWeight::grams($this->settings);
        $variantIds = array_values(array_unique(array_map('intval', $variantIds)));
        $variants = $this->detailedVariants($variantIds);
        $missingVariantIds = array_values(array_diff($variantIds, $variants->modelKeys()));

        if ($missingVariantIds !== []) {
            $variants = new EloquentCollection([
                ...$variants->all(),
                ...Variant::query()
                    // Không nạp `product.options.type`: thứ tự trục chỉ cần `option_type_id`; loại (kèm bản dịch) đã có qua giá trị.
                    ->with(['product.translations', 'product.commonImages.media', 'gallery.media.poster', 'optionValues.type.translations', 'optionValues.translations', 'product.options', 'product.optionValues'])
                    ->whereIn('id', $missingVariantIds)
                    ->where('status', VariantStatus::Active)
                    ->get()
                    ->all(),
            ]);
        }
        $this->attachBrands($variants);

        // Set không nhập khối lượng riêng: cộng từ các món.
        $setWeights = $this->components->weights($variants->filter(fn (Variant $variant): bool => ! ($variant->weight_gram > 0))->modelKeys(), $defaultWeight);

        return $variants
            ->filter(fn (Variant $variant): bool => $variant->status === VariantStatus::Active
                && PublishWindow::isVisible($variant->product->status, $variant->product->publishWindow(), $at))
            ->mapWithKeys(fn (Variant $variant): array => [$variant->id => new SellableVariant(
                id: $variant->id,
                brandId: $variant->product->brand_id,
                productId: $variant->product_id,
                sku: $variant->sku,
                slug: $variant->product->slugFor($locale),
                name: (string) $variant->product->translate('name', $locale),
                imageUrl: ($variant->gallery->first() ?? $variant->product->commonImages->first())?->media->url(400, ImageSizes::PRODUCT),
                brandName: $variant->product->brand?->name,
                // SKU chưa nhập khối lượng → khối lượng mặc định của cửa hàng (tính phí giao, file gửi hãng).
                weightGram: $variant->weight_gram > 0 ? $variant->weight_gram : $setWeights[$variant->id] ?? $defaultWeight,
                options: VariantOptions::present($variant, $locale),
            )])
            ->all();
    }

    /**
     * Dùng lại sản phẩm và biến thể đã nạp ở trang chi tiết để dựng giỏ mà không truy vấn lại các quan hệ.
     *
     * @param  list<int>  $variantIds
     * @return EloquentCollection<int, Variant>
     */
    private function detailedVariants(array $variantIds): EloquentCollection
    {
        $wanted = array_fill_keys($variantIds, true);
        $variants = new EloquentCollection;

        foreach ($this->detailedProducts as $product) {
            $productVariants = $product->variants->filter(fn (Variant $variant): bool => isset($wanted[(int) $variant->id]));
            if ($productVariants->isEmpty()) {
                continue;
            }

            $types = $product->options->mapWithKeys(fn (ProductOption $option): array => [$option->option_type_id => $option->type]);
            $values = $product->optionValues->mapWithKeys(fn (ProductOptionValue $optionValue): array => [$optionValue->option_value_id => $optionValue->value]);

            foreach ($productVariants as $variant) {
                $variant->setRelation('product', $product);
                $optionValues = $variant->optionValues->map(function (OptionValue $optionValue) use ($types, $values): OptionValue {
                    $loaded = $values->get($optionValue->id);
                    if ($loaded === null) {
                        return $optionValue;
                    }

                    $loaded->setRelation('type', $types->get($loaded->option_type_id));

                    return $loaded;
                });
                $optionValues = new EloquentCollection($optionValues->all());
                $optionValues->loadMissing(['type.translations', 'translations']);
                $variant->setRelation('optionValues', $optionValues);
                $variants->push($variant);
            }
        }

        return $variants;
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @return array<int|string, mixed>
     */
    private static function summaryRelations(): array
    {
        // Giá trị tuỳ chọn của SKU và ảnh của gallery gắn sau (withReferences), dùng chung model đã nạp trong request.
        return ['translations', 'options', 'optionValues', 'commonImages', ...self::activeVariants()];
    }

    /**
     * SKU đang bán kèm gallery (chưa gắn media).
     *
     * @return array<string, mixed>
     */
    private static function activeVariants(): array
    {
        return ['variants' => fn (\Illuminate\Contracts\Database\Eloquent\Builder $query) => $query->where('status', 'active')->with(['gallery'])];
    }

    /**
     * Ảnh bìa lấy từ SKU khi sản phẩm không có ảnh chung: ảnh đầu tiên; gallery chỉ có video thì lấy poster đầu tiên có sẵn.
     *
     * @param  Collection<int, Variant>  $variants
     */
    private static function variantCover(Collection $variants): ?Media
    {
        $items = $variants->flatMap(fn (Variant $variant) => $variant->gallery);
        $image = $items->first(fn (Mediable $item): bool => ! $item->media->isVideo());

        return $image === null ? $items->map(fn (Mediable $item): ?Media => $item->media->poster)->filter()->first() : $image->media;
    }

    /**
     * Gắn `brand`, `options.type`, `optionValues.value` (kèm bản dịch) và ảnh của gallery từ bộ nhớ của request (chỉ tra id
     * chưa có): trang chủ nhiều khối sản phẩm không tra lại cùng thương hiệu, loại, giá trị tuỳ chọn và ảnh.
     *
     * @param  EloquentCollection<int, Product>  $products
     * @return EloquentCollection<int, Product>
     */
    private function withReferences(EloquentCollection $products): EloquentCollection
    {
        foreach ($products as $product) {
            $brand = $product->relationLoaded('brand') ? $product->getRelation('brand') : null;
            if ($brand instanceof Brand) {
                $this->brands[$brand->id] = $brand;
            }
        }
        $this->brandsByIds(array_values(array_unique(array_filter($products->pluck('brand_id')->map(fn (mixed $id): int => (int) $id)->all()))));
        $options = $products->flatMap(fn (Product $product) => $product->options);
        $typeIds = array_diff(array_unique($options->pluck('option_type_id')->map(fn (mixed $id): int => (int) $id)->all()), array_keys($this->optionTypes));
        if ($typeIds !== []) {
            $this->optionTypes += OptionType::query()->whereIn('id', $typeIds)->get()->keyBy('id')->all();
        }
        foreach ($products as $product) {
            $product->setRelation('brand', $this->brands[(int) $product->brand_id] ?? null);
        }
        foreach ($options as $option) {
            $option->setRelation('type', $this->optionTypes[(int) $option->option_type_id] ?? null);
        }
        $rows = $products->flatMap(fn (Product $product) => $product->optionValues);
        $valueIds = array_diff(array_unique($rows->pluck('option_value_id')->map(fn (mixed $id): int => (int) $id)->all()), array_keys($this->optionValues));
        if ($valueIds !== []) {
            $this->optionValues += OptionValue::query()->with('translations')->whereIn('id', $valueIds)->get()->keyBy('id')->all();
        }
        foreach ($rows as $row) {
            $row->setRelation('value', $this->optionValues[(int) $row->option_value_id] ?? null);
        }
        $variants = $products->flatMap(fn (Product $product) => $product->variants);
        $this->attachVariantValues($variants);
        $this->mediaModels->attach($products->flatMap(fn (Product $product) => $product->commonImages)->concat($variants->flatMap(fn (Variant $variant) => $variant->gallery)));

        return $products;
    }

    /**
     * @param  list<int>  $brandIds
     * @return array<int, Brand>
     */
    public function brandsByIds(array $brandIds): array
    {
        $brandIds = array_values(array_unique(array_map('intval', $brandIds)));
        $missingIds = array_diff($brandIds, array_keys($this->brands));
        if ($missingIds !== []) {
            $this->brands += Brand::query()->whereIn('id', $missingIds)->get()->keyBy('id')->all();
        }

        return array_intersect_key($this->brands, array_fill_keys($brandIds, true));
    }

    /** Thương hiệu trang đã đọc: thẻ sản phẩm, bộ lọc và menu trong request dùng lại. */
    public function rememberBrand(Brand $brand): void
    {
        $this->brands[$brand->id] = $brand;
    }

    /** @param iterable<Variant> $variants */
    private function attachBrands(iterable $variants): void
    {
        $products = collect($variants)->map(fn (Variant $variant): Product => $variant->product)->unique('id');
        foreach ($products as $product) {
            $brand = $product->relationLoaded('brand') ? $product->getRelation('brand') : null;
            if ($brand instanceof Brand) {
                $this->brands[$brand->id] = $brand;
            }
        }

        $brands = $this->brandsByIds($products->pluck('brand_id')->filter()->map(fn (mixed $id): int => (int) $id)->all());
        foreach ($products as $product) {
            $product->setRelation('brand', $brands[(int) $product->brand_id] ?? null);
        }
    }

    /**
     * Giá trị tuỳ chọn của SKU đọc từ bảng nối, gắn model giá trị (kèm bản dịch) đã nạp trong request. Eager load quan hệ
     * nhiều-nhiều dựng một bản sao giá trị cho từng SKU: 24 thẻ × 20 SKU × 2 trục ≈ 1.000 model — phần lớn thời gian dựng thẻ.
     *
     * @param  Collection<int, Variant>  $variants
     */
    private function attachVariantValues(Collection $variants): void
    {
        if ($variants->isEmpty()) {
            return;
        }
        $rows = DB::table('variant_option_values')->whereIn('variant_id', $variants->pluck('id')->all())->get(['variant_id', 'option_value_id']);
        $valueIds = array_diff(array_unique($rows->pluck('option_value_id')->map(fn (mixed $id): int => (int) $id)->all()), array_keys($this->optionValues));
        if ($valueIds !== []) {
            $this->optionValues += OptionValue::query()->with('translations')->whereIn('id', $valueIds)->get()->keyBy('id')->all();
        }
        $byVariant = $rows->groupBy('variant_id');
        foreach ($variants as $variant) {
            $variant->setRelation('optionValues', new EloquentCollection(
                $byVariant->get($variant->id, collect())->map(fn (object $row): ?OptionValue => $this->optionValues[(int) $row->option_value_id] ?? null)->filter()->values()->all(),
            ));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Product $product, string $locale, bool $includeHover = true, bool $includeColors = true): array
    {
        // Ảnh chung đứng trước ảnh SKU.
        $items = $product->variants->flatMap(fn (Variant $variant) => $variant->gallery);
        $cover = $product->commonImages->first()->media ?? self::variantCover($product->variants);
        $second = $includeHover && $cover !== null
            ? $product->commonImages->concat($items)->first(fn (Mediable $item): bool => $item->media_id !== $cover->id && ! $item->media->isVideo())?->media
            : null;

        return [
            'id' => $product->id,
            'slug' => $product->slugFor($locale),
            // Ngôn ngữ đã dịch (ADR-038): sitemap, hreflang, noindex cho trang chưa dịch.
            'locales' => $product->translatedLocales(),
            'product_code' => $product->product_code,
            'name' => $product->translate('name', $locale),
            'brand' => $product->brand === null ? null : ['id' => $product->brand->id, 'slug' => $product->brand->slug, 'name' => $product->brand->name],
            'image_url' => $cover?->url(400, ImageSizes::PRODUCT),
            // Ảnh responsive (0.3.67): theme ghép `sizes` theo bố cục lưới; null khi ảnh không có bản thu nhỏ.
            'image_srcset' => ($cover?->srcset(ImageSizes::PRODUCT) ?? '') ?: null,
            ...($second === null ? [] : ['hover_image' => [
                'url' => $second->url(400, ImageSizes::PRODUCT),
                'srcset' => $second->srcset(ImageSizes::PRODUCT) ?: null,
            ]]),
            // Swatch của thẻ: giá trị của trục kiểu ô màu (nếu có) mà SKU đang bán dùng (ADR-045).
            ...($includeColors ? ['colors' => $this->swatches($product, $locale)] : []),
            'variant_ids' => $product->variants->where('status', VariantStatus::Active)->pluck('id')->values()->all(),
        ];
    }

    /**
     * Swatch của thẻ sản phẩm: giá trị của trục đầu tiên kiểu ô màu mà SKU (đã nạp) dùng, theo thứ tự của sản phẩm; ảnh của
     * swatch là ảnh đầu tiên của SKU đầu tiên mang giá trị đó. `sku` = SKU đang bán đầu tiên của màu (`?sku=` ở trang chi tiết).
     *
     * @return list<array{code: string, name: string|null, hex: string|null, family: string, image_url: string|null, sku: string|null}>
     */
    private function swatches(Product $product, string $locale): array
    {
        $axis = $product->options->first(fn (ProductOption $option): bool => $option->type->display_type === OptionDisplayType::Swatch);
        if ($axis === null) {
            return [];
        }

        // SKU theo giá trị, lập một lần (thứ tự SKU giữ nguyên) — không lọc lại mọi SKU cho từng màu.
        $variantsByValue = [];
        foreach ($product->variants as $variant) {
            foreach ($variant->optionValues as $value) {
                $variantsByValue[$value->id][] = $variant;
            }
        }

        return $this->axisValues($product, $axis, onlyUsed: false)->map(fn (OptionValue $value): array => [
            'code' => $value->code, 'name' => $value->translate('name', $locale), 'hex' => $value->hex, 'family' => (string) ($value->family ?? 'multi'),
            'image_url' => self::imageUrl(collect($variantsByValue[$value->id] ?? [])->flatMap(fn (Variant $variant) => $variant->gallery), 400),
            'sku' => ($variantsByValue[$value->id][0] ?? null)?->sku,
        ])->values()->all();
    }

    /**
     * Giá trị của một trục theo thứ tự riêng của sản phẩm; `onlyUsed` = chỉ giá trị có SKU (bộ chọn ở trang chi tiết), còn thẻ
     * sản phẩm hiện mọi màu của sản phẩm.
     *
     * @return Collection<int, OptionValue>
     */
    private function axisValues(Product $product, ProductOption $axis, bool $onlyUsed = true): Collection
    {
        $used = $onlyUsed ? $product->variants->flatMap(fn (Variant $variant) => $variant->optionValues)->pluck('id')->unique()->all() : null;

        return $product->optionValues->map(fn (ProductOptionValue $row): OptionValue => $row->value)
            ->filter(fn (OptionValue $value): bool => $value->option_type_id === $axis->option_type_id && ($used === null || in_array($value->id, $used, true)))->values();
    }

    /**
     * @return Collection<int, Variant>
     */
    private function variantsWith(Product $product, int $valueId): Collection
    {
        return $product->variants->filter(fn (Variant $variant): bool => $variant->optionValues->contains('id', $valueId))->values();
    }

    /**
     * Mô hình biến thể của trang chi tiết (options/variants của API thương mại, ADR-045):
     * - `options`: các trục của sản phẩm theo thứ tự (mã loại, tên, `display_type`), giá trị có `id` ổn định, theo thứ tự của sản phẩm.
     * - `variants`: **mọi SKU** (cả ngừng bán: `is_active` = false); `option_values` trỏ giá trị bằng id, không bằng vị trí mảng;
     *   `media` trỏ ảnh riêng hoặc ảnh chung nếu SKU không có ảnh riêng.
     * - `media.gallery`: ảnh chung rồi đến ảnh SKU, mỗi ảnh một lần (`id` = id media).
     *
     * @return array{options: list<array<string, mixed>>, variants: list<array<string, mixed>>, media: array{gallery: list<array<string, mixed>>, common_image_ids?: list<int>}}
     */
    private function variantModel(Product $product, string $locale): array
    {
        $axes = $product->options;
        $types = $axes->mapWithKeys(fn (ProductOption $axis): array => [$axis->option_type_id => $axis->type->code]);
        $positions = $product->optionValues->mapWithKeys(fn (ProductOptionValue $row): array => [$row->option_value_id => $row->position]);
        $ordered = fn (Variant $variant): array => $axes->map(fn (ProductOption $axis): ?OptionValue => $variant->optionValues->first(fn (OptionValue $value): bool => $value->option_type_id === $axis->option_type_id))->filter()->values()->all();
        $variants = $product->variants->sortBy(fn (Variant $variant): string => implode('-', array_map(fn (OptionValue $value): string => sprintf('%05d', $positions[$value->id] ?? 99999), $ordered($variant))))->values();

        $commonIds = $product->commonImages->pluck('media_id')->all();
        $gallery = [];
        $images = $product->commonImages->concat($variants->flatMap(fn (Variant $variant) => $variant->gallery));
        foreach ($images as $image) {
            // Video Thư viện trong gallery (L24): `url` là file gốc, `poster_url`/`thumb_url` từ ảnh poster.
            $gallery[$image->media_id] ??= $image->media->isVideo() ? [
                'id' => $image->media_id, 'kind' => 'video', 'url' => $image->media->url(), 'srcset' => null,
                'poster_url' => $image->media->posterUrl(800, ImageSizes::PRODUCT), 'thumb_url' => $image->media->posterUrl(160, ImageSizes::PRODUCT), 'alt' => $image->alt,
            ] : [
                'id' => $image->media_id, 'kind' => 'image', 'url' => $image->media->url(800, ImageSizes::PRODUCT), 'srcset' => $image->media->srcset(ImageSizes::PRODUCT) ?: null,
                'poster_url' => null, 'thumb_url' => $image->media->url(160, ImageSizes::PRODUCT), 'alt' => $image->alt,
            ];
        }

        // Ảnh nhãn của sản phẩm theo giá trị (ma trận biến thể) — một truy vấn cho mọi trục.
        $labelIds = $product->optionValues->mapWithKeys(fn (ProductOptionValue $row): array => [$row->option_value_id => $row->image_media_id])->filter()->map(fn (mixed $id): int => (int) $id);
        $labelUrls = $this->mediaUrls->urls($labelIds->unique()->values()->all(), 160, ImageSizes::PRODUCT);

        $components = $this->setComponents($variants->modelKeys(), $locale);

        return [
            'options' => $axes->map(fn (ProductOption $axis): array => [
                'code' => $axis->type->code, 'name' => $axis->type->translate('name', $locale) ?? $axis->type->code, 'display_type' => $axis->type->display_type->value,
                'values' => $this->axisValues($product, $axis)->map(fn (OptionValue $value): array => [
                    'id' => $value->id, 'code' => $value->code, 'name' => $value->translate('name', $locale) ?? $value->code,
                    'hex' => $value->hex, 'family' => $value->family, 'group' => $value->group,
                    'image_url' => self::imageUrl($this->variantsWith($product, $value->id)->flatMap(fn (Variant $variant) => $variant->gallery), 400),
                    // Ảnh nhãn: bản thu nhỏ 160px của ảnh sản phẩm (như `thumb_url` của gallery); null → hiện theo `display_type`.
                    'label_image_url' => isset($labelIds[$value->id]) ? $labelUrls[$labelIds[$value->id]] ?? null : null,
                ])->all(),
            ])->values()->all(),
            'variants' => $variants->map(function (Variant $variant) use ($types, $ordered, $commonIds, $components): array {
                $imageIds = $variant->gallery->pluck('media_id')->map(fn (mixed $id): int => (int) $id)->values()->all() ?: $commonIds;

                return [
                    'id' => $variant->id, 'sku' => $variant->sku, 'is_active' => $variant->status === VariantStatus::Active,
                    'option_values' => array_map(fn (OptionValue $value): array => ['option' => $types[$value->option_type_id], 'value_id' => $value->id], $ordered($variant)),
                    'media' => ['primary_image_id' => $imageIds[0] ?? null, 'image_ids' => $imageIds],
                    'components' => $components[$variant->id] ?? [],
                ];
            })->all(),
            'media' => ['gallery' => array_values($gallery)] + ($commonIds === [] ? [] : ['common_image_ids' => $commonIds]),
        ];
    }

    /**
     * Các món của SKU bán theo set (ADR-059), theo thứ tự hiển thị. `slug` null: sản phẩm của món đang ẩn (chỉ bán trong set) —
     * vẫn in tên, không gắn link.
     *
     * @param  list<int>  $variantIds
     * @return array<int, list<array{variant_id: int, product_id: int, sku: string, slug: string|null, name: string, options: list<array{type: string, name: string, code: string, value: string}>, quantity: int, image_url: string|null}>>
     */
    private function setComponents(array $variantIds, string $locale): array
    {
        $sets = $this->components->of($variantIds);
        if ($sets === []) {
            return [];
        }
        $ids = array_values(array_unique(array_map(fn (VariantComponent $component): int => $component->variantId, array_merge(...array_values($sets)))));
        $variants = Variant::query()->with(['product.commonImages.media', 'gallery.media.poster'])->whereKey($ids)->get()->keyBy('id');
        VariantOptions::load($variants);
        $now = new \DateTimeImmutable('@'.now()->getTimestamp());

        return array_map(fn (array $components): array => array_map(function (VariantComponent $component) use ($variants, $locale, $now): array {
            $variant = $variants->get($component->variantId) ?? throw new \LogicException("Không có SKU thành phần {$component->variantId}.");
            $product = $variant->product;

            return [
                'variant_id' => $variant->id, 'product_id' => $product->id, 'sku' => $variant->sku,
                'slug' => PublishWindow::isVisible($product->status, $product->publishWindow(), $now) ? $product->slugFor($locale) : null,
                'name' => (string) $product->translate('name', $locale),
                'options' => VariantOptions::present($variant, $locale), 'quantity' => $component->quantity,
                'image_url' => self::imageUrl($variant->gallery, 160) ?? self::imageUrl($product->commonImages, 160),
            ];
        }, $components), $sets);
    }

    /**
     * @return list<array{slug: string, name: string|null}>
     */
    private function breadcrumb(?Category $category, string $locale): array
    {
        if ($category === null) {
            return [];
        }

        $ancestors = Category::query()->with('translations')->whereIn('id', $category->categoryPath()->ids)->get()->keyBy('id');

        return array_values(array_filter(array_map(
            fn (int $id): ?array => $ancestors->has($id) ? ['id' => $id, 'slug' => $ancestors[$id]->slugFor($locale), 'name' => $ancestors[$id]->translate('name', $locale)] : null,
            $category->categoryPath()->ids,
        )));
    }

    /**
     * Thuộc tính spec: `value` là dữ liệu gốc, `value_label` là câu để in (danh sách nối phẩy, đúng/sai → Có/Không; null khi trống).
     *
     * @param  Collection<int, ProductAttributeValue>  $rows
     * @return list<array{code: string, name: string|null, value: string|bool|list<string|null>|null, value_label: string|null}>
     */
    private function attributes(Collection $rows, string $locale): array
    {
        return $rows
            ->filter(fn (ProductAttributeValue $row): bool => $row->attribute->kind === AttributeKind::Spec)
            ->groupBy('attribute_id')
            ->map(function (Collection $group) use ($locale): array {
                $attribute = $group->first()->attribute;

                $value = match ($attribute->input_type) {
                    AttributeInputType::Multiselect => $group->map(fn (mixed $row) => $row->value?->translate('label', $locale))->values()->all(),
                    AttributeInputType::Select => $group->first()->value?->translate('label', $locale),
                    AttributeInputType::Boolean => (bool) $group->first()->value_bool,
                    AttributeInputType::Text => $group->first()->value_text,
                };

                return ['code' => $attribute->code, 'name' => $attribute->translate('name', $locale), 'value' => $value, 'value_label' => self::attributeLabel($value, $locale), 'position' => $attribute->position];
            })
            ->sortBy('position')
            ->map(fn (array $item): array => ['code' => $item['code'], 'name' => $item['name'], 'value' => $item['value'], 'value_label' => $item['value_label']])
            ->values()
            ->all();
    }

    /** @param  string|bool|list<string|null>|null  $value */
    private static function attributeLabel(string|bool|array|null $value, string $locale): ?string
    {
        $label = match (true) {
            is_bool($value) => (string) __('catalog::labels.attribute_boolean.'.($value ? 'yes' : 'no'), [], $locale),
            is_array($value) => implode(', ', array_filter($value, fn (?string $item): bool => $item !== null && $item !== '')),
            default => (string) $value,
        };

        return $label === '' ? null : $label;
    }

    /**
     * Ảnh đầu tiên của các mục gallery (bỏ qua video), không có thì poster của video đầu tiên có poster (L24).
     *
     * @param  iterable<Mediable>  $items
     */
    private static function imageUrl(iterable $items, int $size): ?string
    {
        $items = collect($items);

        return $items->first(fn (Mediable $item): bool => ! $item->media->isVideo())?->media->url($size, ImageSizes::PRODUCT)
            ?? $items->map(fn (Mediable $item): ?string => $item->media->posterUrl($size, ImageSizes::PRODUCT))->filter()->first();
    }
}
