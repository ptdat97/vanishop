<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

/**
 * Extension point (tag `vani.address.directories`, vòng 0 cùng mẫu `PhoneNumberPolicy`): danh mục địa giới hành chính của một nước,
 * hai cấp dưới quốc gia: vùng (tỉnh, bang) và thành phố (phường/xã, quận). Plugin của từng nước đặt tên hai cấp ở `labels()`.
 * Có implementation (vd. plugin hệ thống `vani.provinces-vn`) → địa chỉ của nước đó bắt buộc `region_code`, `city_code` thuộc danh mục;
 * Core chụp tên chuẩn vào đơn, Storefront API + checkout native cho chọn. Không có → địa chỉ nhập tự do.
 * Dùng implementation đầu tiên đang bật của nước giao. Dữ liệu tĩnh/cache — không I/O mạng (chạy trong transaction đặt hàng).
 */
#[PluginApi]
interface AddressDirectory
{
    public const string TAG = 'vani.address.directories';

    public function code(): string;

    /** Mã nước ISO 3166-1 alpha-2 của danh mục (ADR-061); địa chỉ nước khác không dùng danh mục này. */
    public function countryCode(): string;

    /**
     * Tên hai cấp theo ngôn ngữ đang dùng, để ghi nhãn ô và câu báo lỗi (vd. "Tỉnh/Thành phố", "Phường/Xã").
     *
     * @return array{region: string, city: string}
     */
    public function labels(): array;

    /** Địa chỉ nước này có ô mã bưu chính không; false → Core bỏ `postal_code`. Có ô thì bắt buộc hay không theo từng nước. */
    public function usesPostalCode(): bool;

    /**
     * @return list<array{code: string, name: string}>
     */
    public function regions(): array;

    /**
     * @return list<array{code: string, name: string}> rỗng nếu không có vùng
     */
    public function cities(string $regionCode): array;

    /**
     * @return array{code: string, name: string}|null
     */
    public function region(string $regionCode): ?array;

    /**
     * Cấp dưới thuộc đúng vùng; sai vùng → null.
     *
     * @return array{code: string, name: string}|null
     */
    public function city(string $regionCode, string $cityCode): ?array;
}
