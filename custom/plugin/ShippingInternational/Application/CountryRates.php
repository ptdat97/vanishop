<?php

declare(strict_types=1);

namespace Plugin\ShippingInternational\Application;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Plugin\ShippingInternational\Domain\WeightBands;
use Plugin\ShippingInternational\Persistence\CountryRate;

final class CountryRates
{
    /**
     * @return array<string, CountryRate> mã nước → bảng phí
     */
    public function byCountry(): array
    {
        return CountryRate::query()->get()->keyBy('country_code')->all();
    }

    /** Lưu bảng phí của một nước; `$lockVersion` null = nước chưa có bảng phí. Người khác vừa lưu → lỗi, không ghi đè. */
    public function save(string $country, string $currency, WeightBands $bands, ?int $lockVersion): void
    {
        $values = ['currency_code' => $currency, 'bands' => $bands->bands];
        if ($lockVersion === null) {
            try {
                CountryRate::query()->create(['country_code' => $country, 'lock_version' => 0, ...$values]);

                return;
            } catch (UniqueConstraintViolationException) {
                throw $this->stale();
            }
        }
        $updated = CountryRate::query()->where('country_code', $country)->where('lock_version', $lockVersion)
            ->update([...$values, 'bands' => json_encode($bands->bands, JSON_THROW_ON_ERROR), 'lock_version' => $lockVersion + 1]);
        if ($updated === 0) {
            throw $this->stale();
        }
    }

    private function stale(): ValidationException
    {
        return ValidationException::withMessages(['lock_version' => __('vani-shipping-international::texts.stale')]);
    }
}
