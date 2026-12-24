<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

/**
 * Địa chỉ giao hàng thành các dòng để hiển thị, in và gửi hãng: nước có tỉnh/phường in "phường, tỉnh", nước khác in "thành
 * phố, bang/vùng mã bưu chính". Tên nước chỉ in khi giao ra ngoài nước của cửa hàng.
 */
final class AddressLines
{
    /**
     * @param  array<string, mixed>  $address
     * @return list<string>
     */
    public static function of(array $address, ?string $locale = null): array
    {
        [$local, $area] = self::levels($address);
        $country = self::field($address, 'country_code');

        return array_values(array_filter([
            self::field($address, 'street_line'),
            implode(', ', array_filter([$local, trim($area.' '.self::field($address, 'postal_code'))], fn (string $part): bool => $part !== '')),
            $country === '' || $country === Countries::store() ? '' : Countries::name($country, $locale),
        ], fn (string $line): bool => $line !== ''));
    }

    /**
     * @param  array<string, mixed>  $address
     */
    public static function inline(array $address, ?string $locale = null): string
    {
        return implode(', ', self::of($address, $locale));
    }

    /**
     * Hai cấp dưới quốc gia cho bảng có cột riêng: [phường hoặc thành phố, tỉnh hoặc bang/vùng].
     *
     * @param  array<string, mixed>  $address
     * @return array{string, string}
     */
    public static function levels(array $address): array
    {
        return [
            self::field($address, 'ward_name') ?: self::field($address, 'city'),
            self::field($address, 'province_name') ?: self::field($address, 'region'),
        ];
    }

    /**
     * @param  array<string, mixed>  $address
     */
    private static function field(array $address, string $key): string
    {
        return trim((string) ($address[$key] ?? ''));
    }
}
