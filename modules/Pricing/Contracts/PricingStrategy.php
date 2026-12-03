<?php

declare(strict_types=1);

namespace Modules\Pricing\Contracts;

use Modules\Pricing\Contracts\Data\PricingContext;
use Modules\Pricing\Contracts\Data\ResolvedPrice;
use Modules\Shared\Contracts\PluginApi;

/**
 * Extension point: cách chọn giá của variant (tag vani.pricing.strategies). Mặc định: price_list_priority.
 */
#[PluginApi]
interface PricingStrategy
{
    /** Tag extension point: plugin đóng góp qua `contribute(PricingStrategy::TAG, …)`. */
    public const string TAG = 'vani.pricing.strategies';

    public function code(): string;

    /**
     * @param  list<int>  $variantIds
     * @return array<int, ResolvedPrice> variant id => giá (variant không có giá thì không có mặt)
     */
    public function resolve(array $variantIds, PricingContext $context): array;
}
