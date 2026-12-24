<?php

declare(strict_types=1);

namespace Modules\Promotion\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Action hoặc rule có số tiền trong cấu hình phải implement (ADR-061): khuyến mãi dùng nó được gắn một tiền tệ và chỉ áp cho
 * đơn bằng tiền tệ đó. Không implement = cấu hình không có số tiền, khuyến mãi áp được cho mọi tiền tệ.
 */
#[PluginApi]
interface MonetaryPromotionConfig
{
    /**
     * @param  array<string, mixed>  $config  cấu hình đã qua `validateConfig()`
     */
    public function usesMoney(array $config): bool;
}
