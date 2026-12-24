<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

use Modules\Shared\Domain\Money\ExchangeRate;

/**
 * Tỷ giá sang tiền tệ cửa hàng (ADR-061 §5): chỉ cho báo cáo và gợi ý giá, không dùng để tính giá bán.
 */
interface ExchangeRates
{
    /** Tỷ giá đang hiệu lực; chưa nhập, hoặc chính là tiền tệ cửa hàng → null. */
    public function current(string $currencyCode): ?ExchangeRate;
}
