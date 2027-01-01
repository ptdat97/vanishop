<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Closure;
use Modules\Cart\Contracts\Data\CartSettings;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\Data\ProductFilters;
use Modules\Catalog\Contracts\Data\ProductSearchQuery;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Catalog\Contracts\VariantFieldProvider;
use Modules\Extension\Contracts\Extensions;
use Modules\Inventory\Contracts\AvailabilityReader;
use Modules\Inventory\Contracts\LowStockThresholds;
use Modules\Pricing\Contracts\CustomerGroupDirectory;
use Modules\Pricing\Contracts\Data\PricingContext;
use Modules\Pricing\Contracts\Data\ResolvedPrice;
use Modules\Pricing\Contracts\PriceResolver;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreCurrency;
use Modules\Storefront\Contracts\CustomerProductPrices;
use Modules\Storefront\Contracts\ProductCards;
use Throwable;

/**
 * Ghép dữ liệu sản phẩm cho storefront từ các module Core qua contract (Catalog + Pricing + Inventory).
 * Storefront chỉ công bố còn/hết hàng và "sắp hết", không lộ số tồn chính xác.
 * Native storefront và Storefront API cùng dùng lớp này (ADR-009). Giá bị ẩn theo `PriceVisibility` → `price: null`,
 * `price_hidden: true` (cả variant); plugin enricher nhận dữ liệu đã ẩn.
 */
final class ProductViews implements CustomerProductPrices, ProductCards
{
    public function __construct(
        private readonly CatalogReader $catalog,
        private readonly PriceResolver $prices,
        private readonly AvailabilityReader $availability,
        private readonly MoneyFormatter $money,
        private readonly Enrichment $enrichment,
        private readonly PriceVisibility $visibility,
        private readonly MediaUrls $media,
        private readonly Settings $settings,
        private readonly Extensions $extensions,
        private readonly CustomerGroupDirectory $groups,
        private readonly ProductCardBatch $batch,
        private readonly LowStockThresholds $lowStock,
        private readonly CurrentContext $context,
        private readonly PageCacheTags $pageTags,
    ) {}

    /** Trần số thẻ dựng trước cho một trang (30 khối × tối đa 24 sản phẩm thì phần vượt dựng khi khối cần). */
    private const int MAX_PREFETCH = 240;

    /**
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, facets: array<string, mixed>, filters: list<array<string, mixed>>, sortable_by_price: bool}
     */
    public function listing(ProductFilters $filters, string $locale, int $now): array
    {
        // Ẩn giá với khách chưa đăng nhập: không lọc/sắp xếp theo giá và không trả khoảng giá (lộ giá gián tiếp).
        $hidden = $this->visibility->hidden();
        $listing = $this->catalog->searchProducts($this->withoutHiddenPrice($filters), $locale);
        $listing['items'] = $this->cards($listing['items'], $now);
        $listing['sortable_by_price'] = ! $hidden;
        if ($hidden) {
            unset($listing['facets']['price']);
            $listing['filters'] = array_values(array_filter($listing['filters'], fn (array $filter): bool => $filter['key'] !== 'price'));
        }

        return $listing;
    }

    public function forFilters(ProductFilters $filters, string $locale): array
    {
        return $this->forIds($this->productIds($filters, $locale), $locale);
    }

    public function productIds(ProductFilters $filters, string $locale): array
    {
        $filters = $this->withoutHiddenPrice($filters);

        return $this->batch->ids($filters, $locale, fn (): array => $this->catalog->productIds($filters, $locale));
    }

    /**
     * Dựng thẻ của mọi khối trên trang một lần (§6b L66): `$declare` trả id các khối sẽ cần (id theo bộ lọc tìm trong
     * lúc này được nhớ), Core dựng thẻ cho cả danh sách, rồi trong `$render` `forIds()`/`forFilters()` lấy thẻ đã dựng —
     * chỉ dựng thêm id chưa khai báo. Dựng trước lỗi thì bỏ qua: khối tự dựng như khi không có lô.
     *
     * @template T
     *
     * @param  Closure(): list<int>  $declare
     * @param  Closure(): T  $render
     * @return T
     */
    public function prefetching(string $locale, Closure $declare, Closure $render): mixed
    {
        return $this->batch->open($locale, function () use ($locale, $declare, $render): mixed {
            $productIds = $declare();
            try {
                $this->fill(array_slice(array_values(array_unique($productIds)), 0, self::MAX_PREFETCH), $locale);
            } catch (Throwable $exception) {
                report($exception);
            }

            return $render();
        });
    }

    /**
     * Ẩn giá với khách chưa đăng nhập: không lọc/sắp xếp theo giá (lộ giá gián tiếp).
     */
    private function withoutHiddenPrice(ProductFilters $filters): ProductFilters
    {
        if (! $this->visibility->hidden() || ($filters->priceMin === null && $filters->priceMax === null
            && ! in_array($filters->sort, [ProductSearchQuery::SORT_PRICE_ASC, ProductSearchQuery::SORT_PRICE_DESC], true))) {
            return $filters;
        }

        return new ProductFilters(
            now: $filters->now, text: $filters->text, categorySlug: $filters->categorySlug, collectionSlug: $filters->collectionSlug,
            attributes: $filters->attributes, sort: str_starts_with($filters->sort, 'price_') ? ProductSearchQuery::SORT_NEWEST : $filters->sort,
            page: $filters->page, perPage: $filters->perPage, brandSlugs: $filters->brandSlugs, options: $filters->options,
        );
    }

    public function forIds(array $productIds, string $locale): array
    {
        $ids = array_slice($productIds, 0, self::MAX_IDS);
        if (! $this->batch->active($locale)) {
            $now = now()->getTimestamp();

            return $this->cards($this->catalog->productsByIds($ids, $locale, $now), $now);
        }
        $this->fill($ids, $locale);

        return $this->batch->cards($ids);
    }

    /**
     * @param  list<int>  $productIds
     */
    private function fill(array $productIds, string $locale): void
    {
        $missing = $this->batch->missing($productIds);
        if ($missing === []) {
            return;
        }
        $now = now()->getTimestamp();
        $this->batch->put($missing, $this->cards($this->catalog->productsByIds($missing, $locale, $now), $now));
    }

    /**
     * Item catalog (có "variant_ids") → thẻ sản phẩm: khoảng giá, còn hàng, phần mở rộng của plugin.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function cards(array $items, int $now): array
    {
        $variantIds = array_merge(...array_map(fn (array $item): array => $item['variant_ids'], $items ?: [['variant_ids' => []]]));
        $resolved = $this->resolve($variantIds, $now);
        $stock = $this->stock(array_keys($resolved));

        $hidden = $this->visibility->hidden();
        // Sản phẩm thiếu ảnh → ảnh thay thế của cửa hàng (`storefront.placeholder_image`), tra một lần cho cả danh sách.
        $placeholder = in_array(null, array_column($items, 'image_url'), true) ? $this->media->image(null, 400) : null;
        $foreign = $this->foreignCurrency();
        $items = array_map(function (array $item) use ($resolved, $stock, $hidden, $placeholder, $foreign): array {
            $priced = array_intersect_key($resolved, array_flip($item['variant_ids']));
            $item['image_url'] ??= $placeholder;
            $item['price'] = $hidden ? null : $this->range(array_values($priced));
            $item['price_hidden'] = $hidden;
            $item['in_stock'] = array_sum(array_intersect_key($stock, array_flip($item['variant_ids']))) > 0;
            // Cùng quy tắc với `inventory.availability_status` của trang chi tiết, trừ mức "sắp hết" (ngưỡng tính theo từng sản phẩm).
            $item['availability_status'] = match (true) {
                $item['variant_ids'] === [] => null,
                $item['in_stock'] => 'in_stock',
                $foreign && $priced === [] => 'not_in_market',
                default => 'out_of_stock',
            };

            return $item;
        }, $items);

        // Enricher thẻ sản phẩm thấy `variant_ids` (0.3.85, vd. nhãn "sắp hết" theo tồn từng variant); bỏ trước khi trả ra.
        return array_map(function (array $item): array {
            unset($item['variant_ids']);

            return $item;
        }, $this->enrichment->apply('product_card', $items));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function detail(string $slug, string $locale, int $now): ?array
    {
        $product = $this->catalog->productDetail($slug, $locale, $now);
        if ($product === null) {
            return null;
        }

        $activeIds = array_map('intval', array_column(array_filter($product['variants'], fn (array $variant): bool => $variant['is_active']), 'id'));
        // Sản phẩm liên kết đọc trước để giá và tồn của mọi SKU trên trang tra một lượt.
        $linked = $this->linkedItems($product['links'] ?? [], $locale, $now);
        $prices = $this->resolve(array_values(array_unique([...$activeIds, ...array_merge(...array_column($linked, 'variant_ids'))])), $now);
        $resolved = array_intersect_key($prices, array_flip($activeIds));
        $stock = array_intersect_key($this->stock(array_keys($prices)), $resolved);
        $lowStock = $this->lowStock->forProduct((int) $product['id'], array_values(array_filter((array) ($product['breadcrumb'] ?? []), 'is_array')));
        // Ngưỡng riêng cao hơn ngưỡng cửa hàng: nhãn đổi cả khi tồn còn trên ngưỡng cửa hàng.
        if ($lowStock > $this->lowStock->storeDefault()) {
            $this->pageTags->add(PageCacheTags::STOCK.(int) $product['id']);
        }
        $hidden = $this->visibility->hidden();

        $foreign = $this->foreignCurrency();

        // SKU ngừng bán: giá và trạng thái hàng không áp dụng → null (không dùng 0). Trạng thái theo mức, không lộ số tồn.
        $product['variants'] = array_map(fn (array $variant): array => [
            ...$variant,
            'price' => $variant['is_active'] && ! $hidden && isset($resolved[$variant['id']]) ? $this->price($resolved[$variant['id']]) : null,
            'availability' => ! $variant['is_active'] ? null : match (true) {
                $foreign && ! isset($resolved[$variant['id']]) => 'not_in_market',
                ($stock[$variant['id']] ?? 0) <= 0 => 'out_of_stock',
                $stock[$variant['id']] <= $lowStock => 'low_stock',
                default => 'in_stock',
            },
        ], $product['variants']);
        $buyable = fn (array $variant): bool => self::variantPurchasable($variant, $hidden);
        // Đúng một SKU mặc định (SKU mua được đầu tiên theo thứ tự màu → size; không có thì SKU đang bán đầu tiên).
        $default = (array_values(array_filter($product['variants'], $buyable))[0] ?? array_values(array_filter($product['variants'], fn (array $variant): bool => $variant['is_active']))[0] ?? null)['id'] ?? null;
        $published = $this->publishedVariantData(array_map('intval', array_column($product['variants'], 'id')));
        $product['variants'] = array_map(fn (array $variant): array => [
            ...$variant, 'is_default' => $variant['id'] === $default,
            // Dữ liệu theo SKU do module/plugin công bố (VariantFieldProvider::storefront, variant-matrix §4).
            'extensions' => (object) ($published[$variant['id']] ?? []),
        ], $product['variants']);

        // Giá trị mua được (ADR-045, mọi trục): có ít nhất một SKU mua được mang giá trị đó — bộ chọn khoá giá trị còn lại.
        $buyableValues = [];
        foreach (array_filter($product['variants'], $buyable) as $variant) {
            foreach ($variant['option_values'] as $optionValue) {
                $buyableValues[$optionValue['option'].':'.$optionValue['value_id']] = true;
            }
        }
        $product['options'] = array_map(fn (array $option): array => [
            ...$option, 'values' => array_map(fn (array $value): array => [...$value, 'available' => isset($buyableValues[$option['code'].':'.$value['id']])], $option['values']),
        ], $product['options']);

        $product['price'] = $hidden ? null : $this->range(array_values($resolved));
        $product['price_hidden'] = $hidden;
        $product['in_stock'] = array_sum($stock) > 0;
        // Trạng thái tổng hợp từ trạng thái từng SKU đang bán (không cộng tồn các kho).
        $statuses = array_column(array_filter($product['variants'], fn (array $variant): bool => $variant['is_active']), 'availability');
        $product['inventory'] = ['availability_status' => match (true) {
            $statuses === [] => null,
            in_array('in_stock', $statuses, true) => 'in_stock',
            in_array('low_stock', $statuses, true) => 'low_stock',
            array_unique($statuses) === ['not_in_market'] => 'not_in_market',
            default => 'out_of_stock',
        }];
        $product['purchase'] = [
            'min_quantity' => 1,
            'max_quantity' => max(1, (int) $this->settings->get('core', CartSettings::MAX_LINE_QUANTITY)),
            'is_purchasable' => array_filter($product['variants'], $buyable) !== [],
        ];
        $product['links'] = $this->links($product['links'] ?? [], $linked, $now);
        unset($product['variant_ids']);

        $product = $this->enrichment->applyOne('product', $product);
        foreach (['description', 'care_instructions'] as $field) {
            if (is_string($product[$field] ?? null) && RichText::isHtml($product[$field])) {
                $html = RichText::sanitize($product[$field]);
                $product[$field.'_html'] = $html;
                $product[$field] = RichText::plain($html);
            }
        }

        return $product;
    }

    /**
     * Id mọi biến thể của trang chi tiết (`variants`).
     *
     * @param  array<string, mixed>  $product
     * @return list<int>
     */
    /**
     * @param  list<int>  $variantIds
     * @return array<int, array<string, array<string, mixed>>> variant id => provider code => dữ liệu
     */
    private function publishedVariantData(array $variantIds): array
    {
        $result = [];
        foreach ($this->extensions->implementations(VariantFieldProvider::TAG, VariantFieldProvider::class) as $code => $provider) {
            $data = $this->extensions->call($provider, fn (): array => $provider->storefront($variantIds), [], 'catalog.variant_fields.storefront');
            foreach ((array) $data as $variantId => $row) {
                if ($row !== [] && in_array((int) $variantId, $variantIds, true)) {
                    $result[(int) $variantId][$code] = $row;
                }
            }
        }

        return $result;
    }

    /** Khách xem bằng tiền tệ khác tiền tệ cửa hàng: SKU chưa có giá là chưa bán ở đó, không phải hết hàng (như dòng giỏ). */
    private function foreignCurrency(): bool
    {
        return $this->context->currencyCode() !== StoreCurrency::code();
    }

    /** @param  array<string, mixed>  $variant */
    public static function variantPurchasable(array $variant, bool $priceHidden): bool
    {
        return $variant['is_active'] && ! in_array($variant['availability'] ?? null, ['out_of_stock', 'not_in_market'], true)
            && ($priceHidden || ($variant['price'] ?? null) !== null);
    }

    /** @param  array<string, string>  $codes  mã trục => mã giá trị */
    public function variantIdForOptions(string $slug, string $locale, int $now, array $codes): ?int
    {
        $product = $this->catalog->productDetail($slug, $locale, $now);
        if ($product === null || count($codes) !== count($product['options'])) {
            return null;
        }

        $selected = [];
        foreach ($product['options'] as $axis) {
            $code = $codes[$axis['code']] ?? null;
            $value = collect((array) $axis['values'])->first(fn (array $value): bool => $value['code'] === $code);
            if ($value === null) {
                return null;
            }
            $selected[$axis['code']] = $value['id'];
        }

        foreach ($product['variants'] as $variant) {
            if ($variant['is_active'] && array_column($variant['option_values'], 'value_id', 'option') === $selected) {
                return $variant['id'];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $product
     * @return list<int>
     */
    public static function variantIds(array $product): array
    {
        return array_map('intval', array_column((array) ($product['variants'] ?? []), 'id'));
    }

    /**
     * Khoảng giá chung theo product (cùng dạng `price` của thẻ) cho trang cache khi ẩn giá — gọi sau khi đã kiểm tra khách
     * được xem giá (`GET /api/storefront/v1/me/prices`). Product không hiển thị hoặc chưa có giá bị bỏ.
     *
     * @param  list<int>  $productIds
     * @return array<int, array<string, mixed>> product id => khoảng giá
     */
    public function priceRanges(array $productIds, string $locale): array
    {
        return $this->rangesForContext($productIds, $locale, new PricingContext(now()->getTimestamp()));
    }

    public function forCustomer(array $productIds, int $customerId, string $locale): array
    {
        $groupId = $this->groups->groupOf($customerId);
        $ranges = $this->rangesForContext($productIds, $locale, new PricingContext(now()->getTimestamp(), $groupId, $customerId));
        $prices = [];
        foreach ($ranges as $productId => $range) {
            $prices[$productId] = ['amount' => (int) $range['min']['amount'], 'formatted' => (string) $range['min']['formatted']];
        }

        return ['group_id' => $groupId, 'prices' => $prices];
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, array<string, mixed>>
     */
    private function rangesForContext(array $productIds, string $locale, PricingContext $context): array
    {
        $items = $this->catalog->productsByIds(array_slice($productIds, 0, self::MAX_IDS), $locale, $context->now);
        $variantIds = array_merge(...array_column($items, 'variant_ids'));
        $resolved = $variantIds === [] ? [] : $this->prices->forVariants($variantIds, $context);

        $ranges = [];
        foreach ($items as $item) {
            $range = $this->range(array_values(array_intersect_key($resolved, array_flip($item['variant_ids']))));
            if ($range !== null) {
                $ranges[(int) $item['id']] = $range;
            }
        }

        return $ranges;
    }

    /**
     * Sản phẩm liên kết đang hiển thị (một lần truy vấn cho mọi loại).
     *
     * @param  list<array{code: string, name: string|null, product_ids: list<int>}>  $links
     * @return list<array<string, mixed>>
     */
    private function linkedItems(array $links, string $locale, int $now): array
    {
        $ids = array_values(array_unique(array_merge(...array_column($links, 'product_ids'))));

        return $ids === [] ? [] : $this->catalog->productsByIds($ids, $locale, $now);
    }

    /**
     * Sản phẩm liên kết → thẻ sản phẩm; loại không còn sản phẩm hiển thị bị bỏ.
     *
     * @param  list<array{code: string, name: string|null, product_ids: list<int>}>  $links
     * @param  list<array<string, mixed>>  $items  {@see self::linkedItems()}
     * @return list<array{code: string, name: string|null, products: list<array<string, mixed>>}>
     */
    private function links(array $links, array $items, int $now): array
    {
        if ($items === []) {
            return [];
        }

        $cards = array_column($this->cards($items, $now), null, 'id');

        $result = [];
        foreach ($links as $link) {
            $products = array_values(array_filter(array_map(fn (int $id): ?array => $cards[$id] ?? null, $link['product_ids'])));
            if ($products !== []) {
                $result[] = ['code' => $link['code'], 'name' => $link['name'], 'products' => $products];
            }
        }

        return $result;
    }

    /**
     * @param  list<int>  $variantIds
     * @return array<int, ResolvedPrice>
     */
    private function resolve(array $variantIds, int $now): array
    {
        return $variantIds === [] ? [] : $this->prices->forVariants($variantIds, new PricingContext($now));
    }

    /**
     * ATS — chỉ cho variant đã có giá (chưa có giá thì không bán được).
     *
     * @param  list<int>  $variantIds
     * @return array<int, int>
     */
    private function stock(array $variantIds): array
    {
        return $variantIds === [] ? [] : $this->availability->forVariants($variantIds);
    }

    /**
     * Khoảng giá của sản phẩm (null nếu chưa có variant nào có giá → storefront không cho mua).
     *
     * @param  list<ResolvedPrice>  $prices
     * @return array<string, mixed>|null
     */
    private function range(array $prices): ?array
    {
        if ($prices === []) {
            return null;
        }

        usort($prices, fn (ResolvedPrice $a, ResolvedPrice $b): int => $a->amount->amount <=> $b->amount->amount);
        $min = $prices[0];
        $max = $prices[count($prices) - 1];

        return [
            'min' => $this->money->toArray($min->amount),
            'max' => $this->money->toArray($max->amount),
            'compare_at' => $min->compareAt === null ? null : $this->money->toArray($min->compareAt),
            'discount_percent' => max(array_map(fn (ResolvedPrice $price): int => $price->discountPercent ?? 0, $prices)) ?: null,
            'price_list_codes' => array_values(array_unique(array_map(fn (ResolvedPrice $price): string => $price->priceListCode, $prices))),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function price(ResolvedPrice $price): array
    {
        return [
            'amount' => $this->money->toArray($price->amount),
            'compare_at' => $price->compareAt === null ? null : $this->money->toArray($price->compareAt),
            'discount_percent' => $price->discountPercent,
        ];
    }
}
