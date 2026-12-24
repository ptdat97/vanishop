<?php

declare(strict_types=1);

namespace Modules\Shared\Application;

use Modules\Shared\Contracts\Data\Market;
use Modules\Shared\Contracts\Markets;
use Modules\Shared\Contracts\StoreCountries;
use Modules\Shared\Support\Countries;

final readonly class MarketStoreCountries implements StoreCountries
{
    public function __construct(private Markets $markets) {}

    public function all(): array
    {
        $markets = $this->markets->all();
        usort($markets, fn (Market $a, Market $b): int => $b->isDefault <=> $a->isDefault);

        $countries = [];
        foreach ($markets as $market) {
            foreach ($market->countries as $code) {
                $countries[] = ['code' => $code, 'name' => Countries::name($code), 'currency' => $market->currencyCode];
            }
        }

        return $countries;
    }
}
