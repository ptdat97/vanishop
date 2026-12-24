<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

/**
 * Extension point (tag `vani.address.directories`, vòng 0 cùng mẫu `PhoneNumberPolicy`): danh mục địa giới hành chính cho địa chỉ giao hàng.
 * Có implementation (vd. plugin hệ thống `vani.provinces-vn`) → Core kiểm tra mã tỉnh/phường khi đặt hàng, chụp tên
 * chuẩn vào đơn, Storefront API + checkout native cho chọn tỉnh/phường. Không có → địa chỉ nhập tự do.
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
     * @return list<array{code: string, name: string}>
     */
    public function provinces(): array;

    /**
     * @return list<array{code: string, name: string}> rỗng nếu không có tỉnh
     */
    public function wards(string $provinceCode): array;

    /**
     * @return array{code: string, name: string}|null
     */
    public function province(string $provinceCode): ?array;

    /**
     * Phường/xã thuộc đúng tỉnh; sai tỉnh → null.
     *
     * @return array{code: string, name: string}|null
     */
    public function ward(string $provinceCode, string $wardCode): ?array;
}
