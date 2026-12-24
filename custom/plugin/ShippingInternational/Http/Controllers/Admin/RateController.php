<?php

declare(strict_types=1);

namespace Plugin\ShippingInternational\Http\Controllers\Admin;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Shared\Contracts\StoreCountries;
use Modules\Shared\Contracts\StoreCurrencies;
use Plugin\ShippingInternational\Domain\WeightBands;
use Plugin\ShippingInternational\Persistence\CountryRate;

/**
 * Admin → Phí giao quốc tế: mỗi nước đang bán (tiền tệ khác tiền tệ cửa hàng) một bảng mức cân và phí.
 */
final class RateController
{
    private const int MAX_BANDS = 100;

    public function __construct(private readonly StoreCountries $countries, private readonly StoreCurrencies $currencies) {}

    public function index(): Response
    {
        Gate::authorize('shipping_international.view');
        $rates = CountryRate::query()->get()->keyBy('country_code');

        return Inertia::render('ShippingInternational::Index', [
            'countries' => array_map(function (array $country) use ($rates): array {
                $rate = $rates->get($country['code']);
                // Bảng phí nhập ở tiền tệ cũ không dùng được nữa: hiện như chưa có phí, không đổi nghĩa con số.
                $usable = $rate !== null && $rate->currency_code === $country['currency'];

                return [...$country, 'bands' => $usable ? $rate->weightBands()->bands : [], 'lock_version' => $rate?->lock_version,
                    'update_url' => route('admin.plugins.vani-shipping-international.update', $country['code'])];
            }, $this->foreignCountries()),
            'maxBands' => self::MAX_BANDS,
            'can' => ['manage' => Gate::allows('shipping_international.manage')],
        ]);
    }

    public function update(Request $request, string $country): RedirectResponse
    {
        Gate::authorize('shipping_international.manage');
        $sold = array_find($this->foreignCountries(), fn (array $item): bool => $item['code'] === $country) ?? abort(404);
        $data = $request->validate([
            'bands' => ['present', 'array', 'list', 'max:'.self::MAX_BANDS],
            'bands.*.max_grams' => ['required', 'integer', 'min:1', 'max:1000000', 'distinct'],
            'bands.*.fee' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'lock_version' => ['nullable', 'integer'],
        ]);
        $bands = new WeightBands(array_map(fn (array $band): array => ['max_grams' => (int) $band['max_grams'], 'fee' => (int) $band['fee']], array_values($data['bands'])));
        $this->save($sold, $bands, isset($data['lock_version']) ? (int) $data['lock_version'] : null);

        return back()->with('success', __('vani-shipping-international::texts.saved', ['country' => $sold['name']]));
    }

    /**
     * @param  array{code: string, name: string, currency: string}  $country
     */
    private function save(array $country, WeightBands $bands, ?int $lockVersion): void
    {
        $values = ['currency_code' => $country['currency'], 'bands' => $bands->bands];
        if ($lockVersion === null) {
            try {
                CountryRate::query()->create(['country_code' => $country['code'], 'lock_version' => 0, ...$values]);

                return;
            } catch (UniqueConstraintViolationException) {
                throw $this->stale();
            }
        }
        $updated = CountryRate::query()->where('country_code', $country['code'])->where('lock_version', $lockVersion)
            ->update([...$values, 'bands' => json_encode($bands->bands, JSON_THROW_ON_ERROR), 'lock_version' => $lockVersion + 1]);
        if ($updated === 0) {
            throw $this->stale();
        }
    }

    private function stale(): ValidationException
    {
        return ValidationException::withMessages(['lock_version' => __('vani-shipping-international::texts.stale')]);
    }

    /**
     * @return list<array{code: string, name: string, currency: string}>
     */
    private function foreignCountries(): array
    {
        $home = $this->currencies->all()[0];

        return array_values(array_filter($this->countries->all(), fn (array $country): bool => $country['currency'] !== $home));
    }
}
