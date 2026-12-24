<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Settings;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Shared\Contracts\Data\Market;
use Modules\Shared\Contracts\ExchangeRates;
use Modules\Shared\Contracts\Markets;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\Countries;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreCurrency;
use Modules\Shared\Support\StoreLocale;

/**
 * Màn hình Thị trường và tỷ giá (ADR-061): dữ liệu hiển thị và lưu có audit.
 */
final class MarketAdmin
{
    public function __construct(
        private readonly Markets $markets,
        private readonly MarketSetup $setup,
        private readonly ExchangeRates $rates,
        private readonly AuditLogger $audit,
        private readonly MoneyFormatter $money,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function present(): array
    {
        return array_map(fn (Market $market): array => [
            'code' => $market->code,
            'currency' => $market->currencyCode,
            'locale' => (string) config("vanishop.locale.labels.{$market->defaultLocale}", $market->defaultLocale),
            'locale_supported' => StoreLocale::isSupported($market->defaultLocale),
            'countries' => $market->countries,
            'country_names' => array_map(fn (string $code): string => Countries::name($code), $market->countries),
            'is_default' => $market->isDefault,
            'is_active' => $market->isActive,
            'needs_rate' => $market->currencyCode !== StoreCurrency::code(),
            'rates' => $market->currencyCode === StoreCurrency::code() ? [] : $this->history($market->currencyCode),
        ], $this->markets->all());
    }

    /**
     * @param  list<string>  $countries
     */
    public function save(string $code, array $countries, bool $active): void
    {
        DB::transaction(function () use ($code, $countries, $active): void {
            $this->setup->save($code, $countries, $active);
            $this->audit->record('settings.market_updated', 'market', $code, ['countries' => $countries, 'active' => $active]);
        });
    }

    /** `$amount`: số tiền của cửa hàng (minor unit) đổi được cho 1 đơn vị tiền tệ của thị trường. */
    public function addRate(string $marketCode, int $amount): void
    {
        $market = array_find($this->markets->all(), fn (Market $market): bool => $market->code === $marketCode && $market->currencyCode !== StoreCurrency::code());
        abort_if($market === null, 404);

        DB::transaction(function () use ($market, $amount): void {
            $previous = $this->rates->current($market->currencyCode);
            $rate = ExchangeRate::perUnit($market->currencyCode, Money::of($amount, StoreCurrency::code()));
            $this->setup->addRate($rate);
            $this->audit->record('settings.exchange_rate_added', 'market', $market->code, ['currency' => $market->currencyCode, 'from_micros' => $previous?->rateMicros, 'to_micros' => $rate->rateMicros]);
        });
    }

    /**
     * @return list<array{amount: string, effective_at: string}>
     */
    private function history(string $currency): array
    {
        return array_map(fn (array $row): array => [
            'amount' => $this->money->format($row['rate']->unitAmount()),
            'effective_at' => StoreClock::format($row['effective_at'], 'datetime'),
        ], $this->setup->rateHistory($currency));
    }
}
