<?php

declare(strict_types=1);

namespace Modules\Storefront\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Khối có thẻ sản phẩm (StorefrontBlock) khai báo trước sản phẩm sẽ hiện (§6b L66): Core gom id của mọi khối trên trang,
 * dựng thẻ **một lần** (giá, tồn, tuỳ chọn, ảnh, enricher `product_card`) rồi mới gọi `resolve()`; trong `resolve()`
 * `ProductCards::forIds()` / `forFilters()` lấy thẻ đã dựng, không truy vấn lại.
 *
 * Chỉ là gợi ý để gộp truy vấn: id khai báo thiếu thì `resolve()` vẫn nhận đủ thẻ (dựng thêm phần thiếu), khai báo thừa
 * chỉ tốn công dựng. Lấy id theo bộ lọc bằng `ProductCards::productIds()` — `forFilters()` cùng bộ lọc dùng lại kết quả.
 */
#[PluginApi]
interface PrefetchesProductCards
{
    /**
     * @param  array<string, mixed>  $config  cùng cấu hình `resolve()` nhận
     * @return list<int> id sản phẩm `resolve()` sẽ cần thẻ
     */
    public function productIds(array $config, string $locale): array;
}
