<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Modules\Extension\Facades\Hook;
use Modules\Inventory\Contracts\LowStockThresholds;
use Modules\Tenancy\Contracts\Settings;

/**
 * Ngưỡng "sắp hết hàng": số bán được (ATS) ≤ ngưỡng thì Admin tô cảnh báo và storefront báo "sắp hết hàng".
 * Cấu hình cửa hàng `core`/`inventory.low_stock_threshold` (Admin → Cài đặt); chưa đặt → `VANI_LOW_STOCK_THRESHOLD`.
 * Theo sản phẩm (storefront): qua filter `vani.inventory.low_stock_threshold`.
 */
final class LowStockThreshold implements LowStockThresholds
{
    public const string SETTING = 'inventory.low_stock_threshold';

    public const string HOOK = 'vani.inventory.low_stock_threshold';

    public function __construct(private readonly Settings $settings) {}

    public function value(): int
    {
        return $this->storeDefault();
    }

    public function storeDefault(): int
    {
        return max(0, (int) $this->settings->get('core', self::SETTING, (int) config('vanishop.inventory.low_stock_threshold', 3)));
    }

    public function forProduct(int $productId, array $categories = []): int
    {
        return max(0, (int) Hook::filter(self::HOOK, $this->storeDefault(), $productId, $categories));
    }
}
