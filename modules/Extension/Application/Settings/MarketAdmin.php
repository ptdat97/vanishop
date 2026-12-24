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
            'locale' => $market->defaultLocale,
            'locale_label' => (string) config("vanishop.locale.labels.{$market->defaultLocale}", $market->defaultLocale),
            'locale_supported' => StoreLocale::isSupported($market->defaultLocale),
            'countries' => $market->countries,
            'country_names' => array_map(fn (string $code): string => Countries::name($code), $market->countries),
            'is_default' => $market->isDefault,
            'is_active' => $market->isActive,
            // Khách mở trang ở ngôn ngữ này mà chưa chọn nước thì vào thị trường nào (ADR-061 §2).
            'is_locale_default' => $this->markets->forLocale($market->defaultLocale)->code === $market->code,
            'can_prefer' => $market->isActive && $market->defaultLocale !== StoreLocale::default(),
            'needs_rate' => $market->currencyCode !== StoreCurrency::code(),
            'rates' => $market->currencyCode === StoreCurrency::code() ? [] : $this->history($market->currencyCode),
        ], $this->markets->all());
    }

    public function create(string $currency, string $locale): void
    {
        DB::transaction(function () use ($currency, $locale): void {
            $code = $this->setup->create($currency, $locale);
            $this->audit->record('settings.market_created', 'market', $code, ['currency' => $currency, 'locale' => $locale]);
        });
    }

    /**
     * @param  list<string>  $countries
     */
    public function save(string $code, array $countries, bool $active, ?string $currency, ?string $locale): void
    {
        DB::transaction(function () use ($code, $countries, $active, $currency, $locale): void {
            $this->setup->save($code, $countries, $active, $currency, $locale);
            $this->audit->record('settings.market_updated', 'market', $code, array_filter(['countries' => $countries, 'active' => $active, 'currency' => $currency, 'locale' => $locale], fn (mixed $value): bool => $value !== null));
        });
    }

    public function prefer(string $code): void
    {
        DB::transaction(function () use ($code): void {
            $this->setup->prefer($code);
            $this->audit->record('settings.market_preferred', 'market', $code);
        });
    }

    public function delete(string $code): void
    {
        DB::transaction(function () use ($code): void {
            $market = array_find($this->markets->all(), fn (Market $market): bool => $market->code === $code);
            $this->setup->delete($code);
            $this->audit->record('settings.market_deleted', 'market', $code, ['currency' => $market?->currencyCode, 'countries' => $market?->countries]);
        });
    }

    /** `$amount`: số đơn vị tiền tệ cửa hàng đổi được cho 1 đơn vị tiền tệ của thị trường, dạng "18.9". */
    public function addRate(string $marketCode, string $amount): void
    {
        $market = array_find($this->markets->all(), fn (Market $market): bool => $market->code === $marketCode && $market->currencyCode !== StoreCurrency::code());
        abort_if($market === null, 404);

        DB::transaction(function () use ($market, $amount): void {
            $previous = $this->rates->current($market->currencyCode);
            $rate = ExchangeRate::fromDecimal($market->currencyCode, StoreCurrency::code(), $amount);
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
            'amount' => $this->rateText($row['rate']),
            'effective_at' => StoreClock::format($row['effective_at'], 'datetime'),
        ], $this->setup->rateHistory($currency));
    }

    /** Đủ chữ số lẻ của tỷ giá ("18,9 ₫"): làm tròn theo tiền tệ cửa hàng thì tỷ giá nhỏ hiện sai. */
    private function rateText(ExchangeRate $rate): string
    {
        $rules = $this->money->rules($rate->quote->code);
        [$integer, $fraction] = [...explode('.', $rate->decimal()), ''];

        return $this->money->number((int) $integer).($fraction === '' ? '' : $rules['decimalSeparator'].$fraction).' '.$rules['symbol'];
    }
}
