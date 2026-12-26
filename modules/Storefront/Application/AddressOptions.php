<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Modules\Shared\Contracts\AddressDirectory;
use Modules\Shared\Contracts\ShippingAddresses;
use Modules\Shared\Http\RequestMarket;
use Modules\Shared\Support\Countries;

/**
 * Dữ liệu form địa chỉ cho storefront (API, checkout và sổ địa chỉ native) — cùng danh mục địa giới Checkout dùng.
 */
final class AddressOptions
{
    public function __construct(
        private readonly ShippingAddresses $addresses,
        private readonly StoreProfile $store,
    ) {}

    public function directory(string $country): ?AddressDirectory
    {
        return $this->addresses->directory(strtoupper($country));
    }

    /**
     * Form địa chỉ của Blade theo nước giao, bộ ô theo `ShippingAddresses::format()`. `countries` = các nước đang giao. `divisions` =
     * danh mục của nước đang chọn; nước đó nhập tay thì là danh mục của nước đang giao đầu tiên có, để form sổ địa chỉ đổi nước tại chỗ.
     * `international` = giao ra ngoài nước cửa hàng (số điện thoại cần mã nước).
     *
     * @return array{
     *     country: string, international: bool, cookie: string,
     *     countries: list<array{country: string, label: string, currency: string, directory: bool, region_required: bool, postal_code: bool, postal_code_required: bool}>,
     *     directory: bool, region_required: bool, postal_code: bool, postal_code_required: bool,
     *     divisions: array{country: string, labels: array{region: string, city: string}, regions: list<array{code: string, name: string}>, cities: list<array{code: string, name: string}>}|null
     * }
     */
    public function form(string $country, string $region, string $locale): array
    {
        $countries = array_map(fn (array $option): array => array_diff_key($option, ['market' => true]), $this->store->shipTo($locale));
        $format = $this->addresses->format($country);
        $listed = $format['directory'] ? $country : (array_column(array_filter($countries, fn (array $option): bool => $option['directory']), 'country')[0] ?? null);
        $directory = $listed === null ? null : $this->directory($listed);

        return [
            'country' => $country,
            'international' => $country !== Countries::store(),
            'cookie' => RequestMarket::COOKIE,
            'countries' => $countries,
            ...$format,
            'divisions' => $directory === null ? null : [
                'country' => $directory->countryCode(),
                'labels' => $directory->labels(),
                'regions' => $directory->regions(),
                'cities' => $region === '' ? [] : $directory->cities($region),
            ],
        ];
    }
}
