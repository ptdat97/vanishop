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

    public function directory(): ?AddressDirectory
    {
        return $this->addresses->directory();
    }

    /**
     * Form địa chỉ của Blade. Nước cửa hàng dùng tỉnh/phường (`provinces` null = nhập tự do), nước khác dùng thành phố,
     * bang/vùng, mã bưu chính. `countries` = các nước đang giao, kèm trường bắt buộc của từng nước.
     *
     * @return array{
     *     country: string, international: bool, cookie: string,
     *     countries: list<array{country: string, label: string, currency: string, international: bool, region_required: bool, postal_code_required: bool}>,
     *     region_required: bool, postal_code_required: bool,
     *     provinces: list<array{code: string, name: string}>|null, wards: list<array{code: string, name: string}>
     * }
     */
    public function form(string $country, string $province, string $locale): array
    {
        $directory = $this->directory();

        return [
            'country' => $country,
            'cookie' => RequestMarket::COOKIE,
            'countries' => array_map(fn (array $option): array => array_diff_key($option, ['market' => true]), $this->store->shipTo($locale)),
            ...Countries::addressFormat($country),
            'provinces' => $directory?->provinces(),
            'wards' => $directory === null || $province === '' ? [] : $directory->wards($province),
        ];
    }
}
