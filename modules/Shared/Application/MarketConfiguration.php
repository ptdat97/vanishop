<?php

declare(strict_types=1);

namespace Modules\Shared\Application;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Contracts\ExchangeRates;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Contracts\PageCacheInvalidator;
use Modules\Shared\Domain\Money\Currency;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\RuleViolation;
use Modules\Shared\Persistence\Models\MarketRecord;
use Modules\Shared\Support\Countries;
use Modules\Shared\Support\StoreCurrency;
use Modules\Shared\Support\StoreLocale;

final class MarketConfiguration implements ExchangeRates, MarketSetup
{
    private const int SORT_STEP = 10;

    public function __construct(private readonly MarketDirectory $markets, private readonly PageCacheInvalidator $pageCache) {}

    public function create(string $currencyCode, string $locale): string
    {
        $this->assertForeignCurrency($currencyCode);
        $this->assertLocale($locale);

        return DB::transaction(function () use ($currencyCode, $locale): string {
            $rows = $this->lock();
            $base = strtolower($currencyCode);
            for ($code = $base, $next = 2; $rows->has($code); $next++) {
                $code = "{$base}-{$next}";
            }
            MarketRecord::query()->create([
                'code' => $code, 'currency_code' => $currencyCode, 'default_locale' => $locale,
                'is_default' => false, 'is_active' => false, 'sort_order' => (int) $rows->max('sort_order') + self::SORT_STEP,
            ]);
            $this->changed();

            return $code;
        });
    }

    public function save(string $code, array $countries, bool $active, ?string $currencyCode = null, ?string $locale = null): void
    {
        $countries = array_values(array_unique(array_map(strtoupper(...), $countries)));
        $unknown = array_values(array_diff($countries, Countries::codes()));
        if ($unknown !== []) {
            throw RuleViolation::of('market.unknown_country', __('shared::texts.markets.unknown_country', ['countries' => implode(', ', $unknown)]));
        }

        DB::transaction(function () use ($code, $countries, $active, $currencyCode, $locale): void {
            $market = $this->editable($this->lock(), $code);
            $taken = DB::table('market_countries')->whereIn('country_code', $countries)->where('market_id', '!=', $market->id)->orderBy('country_code')->pluck('country_code')->all();
            if ($taken !== []) {
                throw RuleViolation::of('market.country_taken', __('shared::texts.markets.country_taken', ['countries' => implode(', ', array_map(fn (mixed $country): string => Countries::name((string) $country), $taken))]));
            }
            if ($currencyCode !== null && $currencyCode !== $market->currency_code) {
                $this->assertForeignCurrency($currencyCode);
                if ($market->is_active) {
                    throw RuleViolation::of('market.currency_locked', __('shared::texts.markets.currency_locked'));
                }
                $market->currency_code = $currencyCode;
            }
            if ($locale !== null && $locale !== $market->default_locale) {
                $this->assertLocale($locale);
                $market->default_locale = $locale;
            }
            if ($active) {
                $this->assertReady($market, $countries);
            }

            DB::table('market_countries')->where('market_id', $market->id)->delete();
            DB::table('market_countries')->insert(array_map(fn (string $country): array => ['country_code' => $country, 'market_id' => $market->id], $countries));
            $market->is_active = $active;
            $market->save();
            $this->changed();
        });
    }

    public function prefer(string $code): void
    {
        DB::transaction(function () use ($code): void {
            $rows = $this->lock();
            $chosen = $this->editable($rows, $code);
            $others = $rows->reject(fn (MarketRecord $row): bool => $row->is_default || $row->id === $chosen->id)->sortBy([['sort_order', 'asc'], ['id', 'asc']]);
            foreach ([$chosen, ...$others->values()->all()] as $index => $row) {
                $row->update(['sort_order' => ($index + 1) * self::SORT_STEP]);
            }
            $this->changed();
        });
    }

    public function delete(string $code): void
    {
        DB::transaction(function () use ($code): void {
            $market = $this->editable($this->lock(), $code);
            if ($market->is_active) {
                throw RuleViolation::of('market.delete_active', __('shared::texts.markets.delete_active'));
            }
            DB::table('market_countries')->where('market_id', $market->id)->delete();
            $market->delete();
            $this->changed();
        });
    }

    public function addRate(ExchangeRate $rate): void
    {
        if ($rate->quote->code !== StoreCurrency::code()) {
            throw RuleViolation::of('market.rate_currency', __('shared::texts.markets.rate_currency', ['currency' => StoreCurrency::code()]));
        }
        DB::table('exchange_rates')->insert([
            'base_code' => $rate->base->code, 'quote_code' => $rate->quote->code, 'rate_micros' => $rate->rateMicros,
            'effective_at' => now(), 'created_at' => now(),
        ]);
    }

    public function rateHistory(string $currencyCode, int $limit = 10): array
    {
        return DB::table('exchange_rates')->where('base_code', $currencyCode)->where('quote_code', StoreCurrency::code())
            ->orderByDesc('effective_at')->orderByDesc('id')->limit($limit)->get()
            ->map(fn (object $row): array => ['rate' => $this->rate($row), 'effective_at' => Carbon::parse($row->effective_at)])
            ->values()->all();
    }

    public function current(string $currencyCode): ?ExchangeRate
    {
        $row = DB::table('exchange_rates')->where('base_code', $currencyCode)->where('quote_code', StoreCurrency::code())
            ->where('effective_at', '<=', now())->orderByDesc('effective_at')->orderByDesc('id')->first();

        return $row === null ? null : $this->rate($row);
    }

    private function rate(object $row): ExchangeRate
    {
        return new ExchangeRate(Currency::of($row->base_code), Currency::of($row->quote_code), (int) $row->rate_micros);
    }

    /**
     * Khoá mọi thị trường: hai người cùng lưu thì người sau thấy nước, mã và thứ tự người trước vừa ghi.
     *
     * @return Collection<string, MarketRecord>
     */
    private function lock(): Collection
    {
        return MarketRecord::query()->orderBy('id')->lockForUpdate()->get()->keyBy('code');
    }

    /**
     * @param  Collection<string, MarketRecord>  $rows
     */
    private function editable(Collection $rows, string $code): MarketRecord
    {
        $market = $rows->get($code);
        if ($market === null || $market->is_default) {
            throw RuleViolation::of('market.not_editable', __('shared::texts.markets.not_editable'));
        }

        return $market;
    }

    private function changed(): void
    {
        $this->markets->changed();
        $this->pageCache->invalidate(MarketDirectory::PAGE_TAG);
    }

    /** Thuế, hải quan, cổng thanh toán và phí giao nhận ra đơn quốc tế bằng tiền tệ khác tiền tệ cửa hàng (ADR-061 §1). */
    private function assertForeignCurrency(string $currencyCode): void
    {
        if (! in_array($currencyCode, Currency::codes(), true) || $currencyCode === StoreCurrency::code()) {
            throw RuleViolation::of('market.currency_invalid', __('shared::texts.markets.currency_invalid', ['currency' => StoreCurrency::code()]));
        }
    }

    private function assertLocale(string $locale): void
    {
        if (! StoreLocale::isSupported($locale)) {
            throw RuleViolation::of('market.locale_unsupported', __('shared::texts.markets.locale_unsupported', ['locale' => $locale]));
        }
    }

    /**
     * @param  list<string>  $countries
     */
    private function assertReady(MarketRecord $market, array $countries): void
    {
        if ($countries === []) {
            throw RuleViolation::of('market.country_required', __('shared::texts.markets.country_required'));
        }
        $this->assertLocale($market->default_locale ?? StoreLocale::default());
        $currency = $market->currency_code ?? StoreCurrency::code();
        if ($currency !== StoreCurrency::code() && $this->current($currency) === null) {
            throw RuleViolation::of('market.rate_required', __('shared::texts.markets.rate_required', ['currency' => $currency]));
        }
    }
}
