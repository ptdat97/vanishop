<?php

declare(strict_types=1);

namespace Modules\Pricing\Application;

use Modules\Pricing\Contracts\PriceListNames;
use Modules\Pricing\Persistence\Models\PriceList;

final class EloquentPriceListNames implements PriceListNames
{
    public function names(array $codes): array
    {
        return $codes === [] ? [] : PriceList::query()->whereIn('code', $codes)->pluck('name', 'code')
            ->mapWithKeys(fn (mixed $name, mixed $code): array => [(string) $code => (string) $name])->all();
    }
}
