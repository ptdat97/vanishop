<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Service contract: liên kết sản phẩm do nhân viên nhập (mua kèm, tương tự…, ADR-035), đọc theo lô cho giỏ hàng và gợi ý.
 * Trang sản phẩm đã có sẵn liên kết của chính nó trong `CatalogReader::productDetail()`.
 */
#[PluginApi]
interface ProductLinks
{
    /**
     * Chỉ loại liên kết đang bật, theo thứ tự loại; id theo thứ tự nhân viên thêm. Id có thể gồm sản phẩm không hiển thị — lọc
     * bằng `Storefront\Contracts\ProductCards::forIds()` hoặc `CatalogLookup::visible()`.
     *
     * @param  list<int>  $productIds
     * @return array<int, array<string, list<int>>> product id => mã loại liên kết => id sản phẩm liên kết (không có liên kết thì không có mặt)
     */
    public function forProducts(array $productIds): array;
}
