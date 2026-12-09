<?php

declare(strict_types=1);

namespace Modules\Checkout\Contracts;

use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Shared\Contracts\PluginApi;

/**
 * Extension point (tag `vani.totals.calculators`). Priority: subtotal 100, promotion 200, plugin 300–399,
 * shipping 500, fees 600 (FeeProvider), guard 790 (kẹp giảm giá theo thành tiền và trần giảm), tax 800. Chỉ tính, không ghi DB, không I/O mạng.
 */
#[PluginApi]
interface TotalsCalculator
{
    /** Tag extension point: plugin đóng góp qua `contribute(TotalsCalculator::TAG, …)`. */
    public const string TAG = 'vani.totals.calculators';

    public function code(): string;

    public function priority(): int;

    public function calculate(TotalsContext $context): TotalsContext;
}
