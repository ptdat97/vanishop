<?php

declare(strict_types=1);

namespace Modules\Catalog\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Events\ProductArchived;
use Modules\Catalog\Events\ProductListingProjected;
use Modules\Catalog\Events\ProductUpdated;
use Modules\Inventory\Events\AvailabilityChanged;
use Modules\Pricing\Events\PriceChanged;
use Modules\Shared\Contracts\PageCacheInvalidator;
use Modules\Shared\Contracts\PageCacheTags;

/**
 * Event của sản phẩm → tag cache trang cần xoá (ADR-051 §4), gom theo lô:
 *
 * | Event | Tag |
 * |---|---|
 * | `ProductListingProjected`, `ProductUpdated`, `ProductArchived`, `PriceChanged` | `product:{id}`, `category:{id}` (gồm cha), `collection:{id}`, `brand:{id}` chứa sản phẩm, `catalog:listing` |
 * | `AvailabilityChanged` | `stock:{id}` (nơi dựa vào số tồn); `product:{id}` (trang sản phẩm và mọi thẻ) khi nhãn còn hàng có thể đổi |
 *
 * Có `product:{id}` thì kèm `catalog:products` (trang quá nhiều sản phẩm dùng tag này thay cho từng sản phẩm). Nhóm sản
 * phẩm **vừa rời** (danh mục, bộ sưu tập, thương hiệu cũ): ProductListingProjector xoá, vì read model ở đây đã là nhóm mới.
 * Thay đổi giá và tồn kho ít tag xoá ngay sau commit; thay đổi hàng loạt vẫn gom theo lô.
 *
 * Danh mục, thương hiệu, bộ sưu tập, thuộc tính, tuỳ chọn đổi → `catalog:taxonomy` (model event, CatalogServiceProvider).
 */
final class QueuePageCacheInvalidation
{
    public function __construct(private readonly PageCacheInvalidator $invalidator) {}

    public function handle(ProductListingProjected|ProductUpdated|ProductArchived|PriceChanged|AvailabilityChanged $event): void
    {
        match (true) {
            $event instanceof ProductListingProjected => $this->listingChanged($event->productIds),
            $event instanceof ProductUpdated, $event instanceof ProductArchived => $this->listingChanged([$event->productId]),
            $event instanceof PriceChanged => $this->listingChanged($this->productsOf($event->variantIds), immediate: true),
            $event instanceof AvailabilityChanged => $this->stockChanged($event),
        };
    }

    /**
     * @param  list<int>  $productIds
     */
    private function listingChanged(array $productIds, bool $immediate = false): void
    {
        if ($productIds === []) {
            return;
        }
        $scopes = DB::table('product_facet_values')->whereIn('product_id', $productIds)->whereIn('facet', ['category', 'collection'])
            ->distinct()->get(['facet', 'token'])->map(fn (object $row): string => $row->facet.':'.$row->token)->all();
        $brands = DB::table('product_listing')->whereIn('product_id', $productIds)->whereNotNull('brand_id')->distinct()
            ->pluck('brand_id')->map(fn (mixed $id): string => 'brand:'.$id)->all();

        $this->invalidateTags([PageCacheTags::CATALOG_LISTING, ...$this->productTags($productIds), ...$scopes, ...$brands], $immediate);
    }

    /**
     * Hầu hết đơn hàng không đổi nhãn còn hàng/sắp hết/hết hàng: trang giữ nguyên, chỉ nơi dựa vào số tồn phải dựng lại.
     */
    private function stockChanged(AvailabilityChanged $event): void
    {
        $visible = $this->productsOf(array_values(array_diff($event->variantIds, $event->plentiful)));
        $products = $event->plentiful === [] ? $visible : $this->productsOf($event->variantIds);

        $this->invalidateTags([...$this->productTags($visible), ...array_map(fn (int $id): string => PageCacheTags::STOCK.$id, $products)], immediate: true);
    }

    /**
     * @param  list<string>  $tags
     */
    private function invalidateTags(array $tags, bool $immediate = false): void
    {
        $tags = array_values(array_unique($tags));
        $limit = (int) config('vanishop.storefront.page_cache.immediate_max_tags', 200);
        if ($immediate && count($tags) <= $limit) {
            $this->invalidator->invalidateNow(...$tags);

            return;
        }

        $this->invalidator->invalidate(...$tags);
    }

    /**
     * @param  list<int>  $variantIds
     * @return list<int>
     */
    private function productsOf(array $variantIds): array
    {
        return $variantIds === [] ? [] : DB::table('variants')->whereIn('id', $variantIds)->distinct()->pluck('product_id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * @param  list<int>  $productIds
     * @return list<string>
     */
    private function productTags(array $productIds): array
    {
        return $productIds === [] ? [] : [PageCacheTags::CATALOG_PRODUCTS, ...array_map(fn (int $id): string => 'product:'.$id, $productIds)];
    }
}
