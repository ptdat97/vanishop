<?php

declare(strict_types=1);

namespace Modules\Storefront\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Extension point (tag `vani.storefront.enrichers`, ADR-030): plugin bổ sung dữ liệu cho tài nguyên storefront.
 * Chạy ở Presenter nên native storefront và Storefront API nhận cùng dữ liệu. Kết quả chỉ được gắn dưới
 * `extensions.<tính năng>` của từng phần tử (`storefront.feature` trong manifest, ADR-065); plugin không sửa dữ liệu của Core hay plugin khác.
 *
 * Nhận cả danh sách một lần (batch, tránh N+1). Lỗi → Core bỏ dữ liệu của plugin đó, trang vẫn chạy.
 * Không gọi mạng đồng bộ; đọc dữ liệu riêng của plugin (bảng plg_*, cache).
 */
#[PluginApi]
interface StorefrontEnricher
{
    public const string TAG = 'vani.storefront.enrichers';

    public const array RESOURCES = ['product_card', 'product', 'cart', 'quote', 'order', 'brand', 'category', 'collection', 'store'];

    /**
     * Tài nguyên áp dụng: product_card (phần tử danh sách) | product (PDP) | cart | quote | order | brand | category | collection | store
     * (vỏ cửa hàng `GET /store`, 0.5.195: một phần tử id `store`, dữ liệu theo trang chứ không theo khách).
     * `cart` ở lệnh xem giỏ có `promotion_hints`, `shipping_discount`; `quote` là báo giá thanh toán, một phần tử id `quote`.
     */
    public function resource(): string;

    /**
     * @param  list<array<string, mixed>>  $items  dữ liệu đã trình bày của Core (chỉ đọc), mỗi phần tử có `id`; `product_card`
     *                                             có thêm `variant_ids` (0.3.85 — bỏ trước khi trả ra storefront/API)
     * @return array<int|string, array<string, mixed>> id → dữ liệu của plugin (bỏ qua phần tử không có gì để thêm)
     */
    public function enrich(array $items, string $locale): array;
}
