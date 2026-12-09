<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Service contract (0.5.182): ngưỡng "sắp hết hàng" — số bán được (ATS) ≤ ngưỡng. Một nguồn duy nhất cho Admin, trạng thái
 * `low_stock` của Storefront API và plugin hiển thị khan hiếm.
 */
#[PluginApi(PluginApi::EXPERIMENTAL)]
interface LowStockThresholds
{
    /** Ngưỡng chung của cửa hàng (`core`/`inventory.low_stock_threshold`); Admin dùng ngưỡng này. */
    public function storeDefault(): int;

    /**
     * Ngưỡng cho khách xem một sản phẩm: ngưỡng chung qua hook `vani.inventory.low_stock_threshold` (plugin đặt ngưỡng
     * riêng theo danh mục…). Không âm.
     *
     * @param  list<array{id?: int, slug?: string}>  $categories  danh mục của sản phẩm, từ gốc tới danh mục chính
     */
    public function forProduct(int $productId, array $categories = []): int;
}
