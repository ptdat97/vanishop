<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

/**
 * Địa chỉ giao hàng thành các dòng để hiển thị, in và gửi hãng: "thành phố, vùng mã
 * bưu chính" (Việt Nam: "phường, tỉnh"). Tên nước chỉ in khi giao ra ngoài nước của cửa hàng.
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
     * Hai cấp dưới quốc gia cho bảng có cột riêng: [thành phố (phường/xã), vùng (tỉnh, bang)].
     *
     * @param  array<string, mixed>  $address
     * @return array{string, string}
     */
    public static function levels(array $address): array
    {
        return [self::field($address, 'city'), self::field($address, 'region')];
    }

    /**
     * @param  array<string, mixed>  $address
     */
    private static function field(array $address, string $key): string
    {
        return trim((string) ($address[$key] ?? ''));
    }
}
