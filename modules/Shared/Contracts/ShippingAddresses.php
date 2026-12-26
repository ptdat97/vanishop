<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

/**
 * Service contract: địa chỉ giao hàng, một khuôn cho mọi nước: `country_code`, `region_code`, `region`, `city_code`, `city`,
 * `postal_code`, `street_line`. Nước có danh mục địa giới (AddressDirectory đang bật) thì vùng và thành phố chọn theo mã; nước khác
 * nhập tay, mã để trống. Checkout, sổ địa chỉ khách, Admin sửa địa chỉ đơn, storefront dùng cùng một quy tắc. Ở vòng 0 (Shared) để
 * mọi module thương mại dùng được mà không phụ thuộc nhau.
 */
interface ShippingAddresses
{
    /**
     * Mã nước ISO 3166-1 của địa chỉ; nơi gọi không gửi `country_code` → nước của cửa hàng.
     *
     * @param  array<string, mixed>  $address
     */
    public function country(array $address): string;

    /** Danh mục địa giới của một nước (mặc định: nước của cửa hàng); null = không có danh mục. */
    public function directory(?string $countryCode = null): ?AddressDirectory;

    /**
     * Bộ ô địa chỉ của một nước. `directory`: vùng, thành phố chọn từ danh mục (luôn bắt buộc); không thì nhập tay, thành phố bắt buộc,
     * vùng theo `region_required`. `postal_code`: có ô mã bưu chính.
     *
     * @return array{directory: bool, region_required: bool, postal_code: bool, postal_code_required: bool}
     */
    public function format(string $countryCode): array;

    /**
     * Trường bắt buộc còn thiếu theo `format()` của nước trong địa chỉ. Có danh mục: `region_code`, `city_code`, `street_line`.
     * Không có: `street_line`, `city`, thêm `region` ở nước cần. Cả hai: `postal_code` ở nước cần.
     *
     * @param  array<string, mixed>  $address
     * @return list<string>
     */
    public function missing(array $address): array;

    /**
     * Địa chỉ đủ trường của khuôn (trường không dùng để trống). Có danh mục: `region_code`/`city_code` phải hợp lệ và khớp nhau → tên
     * lấy theo danh mục; sai → null. Không có danh mục: bỏ mã, giữ tên nhập tay. Mã nước lạ → null.
     *
     * @param  array<string, string>  $address
     * @return array<string, string>|null
     */
    public function normalize(array $address): ?array;
}
