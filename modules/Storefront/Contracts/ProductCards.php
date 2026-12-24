<?php

declare(strict_types=1);

namespace Modules\Storefront\Contracts;

use Modules\Catalog\Contracts\Data\ProductFilters;
use Modules\Shared\Contracts\PluginApi;

/**
 * Service contract (0.3.43): thẻ sản phẩm cho storefront theo danh sách id product — cùng dạng một item của lưới sản phẩm
 * (`id`, `slug`, `name`, `brand`, `image_url`, `colors`, `price`, `price_hidden`, `in_stock`, `availability_status`, `extensions`). Dùng cho khối/trang của plugin
 * cần hiện sản phẩm đã chọn sẵn (bán chạy, đã xem, lookbook…). Chỉ sản phẩm đang hiển thị; giữ thứ tự id truyền vào.
 */
#[PluginApi]
interface ProductCards
{
    public const int MAX_IDS = 60;

    /**
     * @param  list<int>  $productIds  tối đa MAX_IDS (phần thừa bị bỏ)
     * @return list<array<string, mixed>>
     */
    public function forIds(array $productIds, string $locale): array;

    /**
     * Thẻ sản phẩm theo bộ lọc (0.5.100: danh mục, bộ sưu tập, thương hiệu, sắp xếp, `perPage` tối đa MAX_IDS) — cho khối
     * "sản phẩm mới / theo danh mục…". Chỉ tìm id rồi dựng thẻ: không đếm tổng, không facet. Ẩn giá thì bỏ lọc/sắp xếp theo giá.
     *
     * @return list<array<string, mixed>>
     */
    public function forFilters(ProductFilters $filters, string $locale): array;

    /**
     * Id sản phẩm `forFilters()` sẽ hiện, theo đúng thứ tự (0.5.125) — cho `PrefetchesProductCards::productIds()`. Khi
     * trang đang dựng thẻ theo lô, `forFilters()` cùng bộ lọc dùng lại kết quả này.
     *
     * @return list<int>
     */
    public function productIds(ProductFilters $filters, string $locale): array;
}
