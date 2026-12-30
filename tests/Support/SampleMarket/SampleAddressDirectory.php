<?php

namespace Tests\Support\SampleMarket;

use Modules\Shared\Contracts\AddressDirectory;

/**
 * Hai tỉnh thành, đủ cho địa chỉ dùng trong test Core; mã và tên khớp danh mục thật. Mỗi tỉnh thêm phường giả để danh sách
 * đủ dài, vì ô tìm phường của trang thanh toán chỉ hiện khi danh sách dài.
 */
final class SampleAddressDirectory implements AddressDirectory
{
    private const array REGIONS = [
        '01' => ['Thành phố Hà Nội', ['10101003' => 'Phường Ba Đình', '10105001' => 'Phường Hoàn Kiếm']],
        '29' => ['Thành phố Hồ Chí Minh', ['70101065' => 'Phường Bến Thành', '71701001' => 'Phường Vũng Tàu']],
    ];

    private const int FILLER_CITIES = 30;

    public function code(): string
    {
        return 'vn-sample';
    }

    public function countryCode(): string
    {
        return 'VN';
    }

    public function labels(): array
    {
        return app()->getLocale() === 'vi' ? ['region' => 'Tỉnh/Thành phố', 'city' => 'Phường/Xã'] : ['region' => 'Province/City', 'city' => 'Ward'];
    }

    public function usesPostalCode(): bool
    {
        return false;
    }

    public function regions(): array
    {
        return array_map(fn (int|string $code): array => ['code' => (string) $code, 'name' => self::REGIONS[$code][0]], array_keys(self::REGIONS));
    }

    public function cities(string $regionCode): array
    {
        $cities = $this->citiesOf($regionCode);

        return array_map(fn (int|string $code): array => ['code' => (string) $code, 'name' => $cities[$code]], array_keys($cities));
    }

    public function region(string $regionCode): ?array
    {
        return isset(self::REGIONS[$regionCode]) ? ['code' => $regionCode, 'name' => self::REGIONS[$regionCode][0]] : null;
    }

    public function city(string $regionCode, string $cityCode): ?array
    {
        $name = $this->citiesOf($regionCode)[$cityCode] ?? null;

        return $name === null ? null : ['code' => $cityCode, 'name' => $name];
    }

    /** @return array<int|string, string> mã => tên */
    private function citiesOf(string $regionCode): array
    {
        $cities = self::REGIONS[$regionCode][1] ?? [];
        for ($number = 1; $cities !== [] && $number <= self::FILLER_CITIES; $number++) {
            $cities[$regionCode.'9'.str_pad((string) $number, 5, '0', STR_PAD_LEFT)] = "Phường Mẫu {$number}";
        }

        return $cities;
    }
}
