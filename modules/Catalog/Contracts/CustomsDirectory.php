<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

use Modules\Catalog\Contracts\Data\CustomsData;

/**
 * Dữ liệu hải quan của SKU (ADR-061 §8): Pricing không cho giá ở tiền tệ khác tiền tệ cửa hàng khi SKU vắng mặt ở đây,
 * Ordering chụp vào dòng đơn quốc tế.
 */
interface CustomsDirectory
{
    /**
     * @param  list<int>  $variantIds
     * @return array<int, CustomsData> variant id => dữ liệu; SKU thiếu mã HS, xuất xứ, mô tả hoặc khối lượng thì không có mặt
     */
    public function forVariants(array $variantIds): array;
}
