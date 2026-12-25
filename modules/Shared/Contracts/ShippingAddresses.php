<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

/**
 * Service contract: địa chỉ giao hàng theo danh mục địa giới đang dùng (AddressDirectory đầu tiên đang bật).
 * Checkout, sổ địa chỉ khách, Admin sửa địa chỉ đơn, storefront dùng cùng một quy tắc. Ở vòng 0 (Shared) để mọi module
 * thương mại dùng được mà không phụ thuộc nhau.
 */
interface ShippingAddresses
{
    /**
     * Mã nước ISO 3166-1 của địa chỉ; dữ liệu cũ hoặc nơi gọi chưa gửi `country_code` → nước của cửa hàng.
     *
     * @param  array<string, mixed>  $address
     */
    public function country(array $address): string;

    /** Danh mục địa giới của một nước (mặc định: nước của cửa hàng); null = không có danh mục. */
    public function directory(?string $countryCode = null): ?AddressDirectory;

    /**
     * Trường bắt buộc còn thiếu theo nước của địa chỉ. Nước có danh mục: mã tỉnh, mã phường, số nhà. Nước của cửa hàng không có
     * danh mục: tên tỉnh, tên phường, số nhà (nhập tay, mã để trống). Nước khác: `street_line`, `city`, thêm `region`,
     * `postal_code` ở nước cần.
     *
     * @param  array<string, mixed>  $address
     * @return list<string>
     */
    public function missing(array $address): array;

    /**
     * Thêm `country_code`. Có danh mục: `province_code`/`ward_code` phải hợp lệ và khớp nhau → tên lấy theo danh mục; sai →
     * null. Nước khác: giữ `city`, `region`, `postal_code`, để trống tỉnh/phường. Mã nước lạ → null.
     *
     * @param  array<string, string>  $address
     * @return array<string, string>|null
     */
    public function normalize(array $address): ?array;
}
