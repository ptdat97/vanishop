<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

/**
 * Service contract (0.4.4; giá bán 2026-12-16): Pricing ghi giá niêm yết thấp nhất và giá bán thấp nhất của sản phẩm sang
 * Catalog. Giá bán thấp nhất dùng cho lọc/sắp xếp trang danh sách (`ProductSearchQuery::$priceMin/$priceMax`, sort
 * `price_asc`/`price_desc`, khoảng giá của bộ lọc) và điều kiện khoảng giá của bộ sưu tập tự động. Catalog không đọc bảng
 * giá (không phụ thuộc Pricing) — đây là bản sao chỉ dùng cho tìm kiếm: giá hiển thị và giá tính tiền luôn do
 * `PriceResolver` quyết định.
 */
interface ListPrices
{
    /**
     * Ghi giá niêm yết thấp nhất theo sản phẩm. Idempotent; sản phẩm đổi giá được cập nhật vào chỉ mục tìm kiếm.
     *
     * @param  array<int, int|null>  $minimumByProduct  product id => số tiền (đơn vị nhỏ nhất), null = sản phẩm chưa có giá
     */
    public function setMinimums(array $minimumByProduct): void;

    /**
     * Ghi giá bán thấp nhất khách vãng lai thấy lúc này theo sản phẩm (giá `PriceResolver` không khách, gồm bảng giá
     * sale/chiến dịch đang chạy và còn suất; chỉ SKU đang bán). Idempotent. Catalog dùng cho điều kiện khoảng giá của bộ
     * sưu tập tự động; Pricing tính lại khi giá đổi, tại mốc lịch bảng giá và khi suất giá hết/mở lại. Mỗi tiền tệ ghi
     * riêng (ADR-061); điều kiện khoảng giá của bộ sưu tập chỉ xét tiền tệ cửa hàng.
     *
     * @param  array<int, int|null>  $minimumByProduct  product id => số tiền (đơn vị nhỏ nhất), null = không có giá bán
     */
    public function setSaleMinimums(array $minimumByProduct, string $currencyCode): void;
}
