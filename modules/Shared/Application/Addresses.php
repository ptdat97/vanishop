<?php

declare(strict_types=1);

namespace Modules\Shared\Application;

use Closure;
use Modules\Shared\Contracts\AddressDirectory;
use Modules\Shared\Contracts\ShippingAddresses;
use Modules\Shared\Support\Countries;

/**
 * Danh mục địa giới đang dùng của từng nước (AddressDirectory đầu tiên đang bật) + chuẩn hoá địa chỉ giao hàng.
 * Danh sách danh mục do composition root cung cấp (Shared không phụ thuộc registry của Extension).
 */
final class Addresses implements ShippingAddresses
{
    private const array FIELDS = ['region_code', 'region', 'city_code', 'city', 'postal_code', 'street_line'];

    /**
     * @param  Closure(): iterable<mixed>  $directories
     */
    public function __construct(private readonly Closure $directories) {}

    public function country(array $address): string
    {
        $country = strtoupper(trim((string) ($address['country_code'] ?? '')));

        return $country === '' ? Countries::store() : $country;
    }

    public function directory(?string $countryCode = null): ?AddressDirectory
    {
        $countryCode ??= Countries::store();
        foreach (($this->directories)() as $directory) {
            if ($directory instanceof AddressDirectory && $directory->countryCode() === $countryCode) {
                return $directory;
            }
        }

        return null;
    }

    public function format(string $countryCode): array
    {
        $directory = $this->directory($countryCode);
        $postalCode = $directory?->usesPostalCode() ?? true;

        return [
            'directory' => $directory !== null,
            'region_required' => $directory !== null || Countries::requiresRegion($countryCode),
            'postal_code' => $postalCode,
            'postal_code_required' => $postalCode && Countries::requiresPostalCode($countryCode),
        ];
    }

    public function missing(array $address): array
    {
        $format = $this->format($this->country($address));
        $required = [
            ...($format['directory'] ? ['region_code', 'city_code', 'street_line'] : ['street_line', 'city', ...($format['region_required'] ? ['region'] : [])]),
            ...($format['postal_code_required'] ? ['postal_code'] : []),
        ];

        return array_values(array_filter($required, fn (string $field): bool => trim((string) ($address[$field] ?? '')) === ''));
    }

    public function normalize(array $address): ?array
    {
        $country = $this->country($address);
        if (! Countries::exists($country)) {
            return null;
        }
        $address['country_code'] = $country;
        foreach (self::FIELDS as $field) {
            $address[$field] = trim((string) ($address[$field] ?? ''));
        }
        $directory = $this->directory($country);
        if ($directory === null) {
            return [...$address, 'region_code' => '', 'city_code' => ''];
        }

        $region = $directory->region($address['region_code']);
        $city = $region === null ? null : $directory->city($region['code'], $address['city_code']);
        if ($region === null || $city === null) {
            return null;
        }

        return [
            ...$address, 'region_code' => $region['code'], 'region' => $region['name'], 'city_code' => $city['code'], 'city' => $city['name'],
            'postal_code' => $directory->usesPostalCode() ? $address['postal_code'] : '',
        ];
    }
}
