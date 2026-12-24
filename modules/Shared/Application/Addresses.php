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
    private const array DIVISIONS = ['province_code', 'province_name', 'ward_code', 'ward_name'];

    private const array INTERNATIONAL = ['city', 'region', 'postal_code'];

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

    public function missing(array $address): array
    {
        $country = $this->country($address);
        $required = match (true) {
            $this->directory($country) !== null => ['province_code', 'ward_code', 'street_line'],
            $country === Countries::store() => ['province_code', 'province_name', 'ward_code', 'ward_name', 'street_line'],
            default => ['street_line', 'city', ...(Countries::requiresRegion($country) ? ['region'] : []), ...(Countries::requiresPostalCode($country) ? ['postal_code'] : [])],
        };

        return array_values(array_filter($required, fn (string $field): bool => trim((string) ($address[$field] ?? '')) === ''));
    }

    public function normalize(array $address): ?array
    {
        $country = $this->country($address);
        if (! Countries::exists($country)) {
            return null;
        }
        $address['country_code'] = $country;
        $directory = $this->directory($country);
        if ($directory === null && $country !== Countries::store()) {
            // Nước không dùng tỉnh/phường: để trống bốn trường này thay vì bỏ, nơi đọc cũ không phải kiểm tra thiếu khoá.
            return [...$address, ...array_fill_keys(self::DIVISIONS, ''), ...array_map(fn (string $field): string => trim((string) ($address[$field] ?? '')), array_combine(self::INTERNATIONAL, self::INTERNATIONAL))];
        }
        $address = array_diff_key($address, array_flip(self::INTERNATIONAL));
        if ($directory === null) {
            return $address;
        }

        $province = $directory->province((string) ($address['province_code'] ?? ''));
        $ward = $province === null ? null : $directory->ward($province['code'], (string) ($address['ward_code'] ?? ''));
        if ($province === null || $ward === null) {
            return null;
        }

        return [...$address, 'province_code' => $province['code'], 'province_name' => $province['name'], 'ward_code' => $ward['code'], 'ward_name' => $ward['name']];
    }
}
