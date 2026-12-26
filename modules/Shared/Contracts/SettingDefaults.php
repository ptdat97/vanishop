<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

/**
 * Extension point (tag `vani.settings.defaults`, ADR-062): giá trị mặc định của cài đặt Core (`core`) theo thị trường, vd. trần
 * giảm giá hay giờ gửi tin mà luật một nước đặt ra. Chỉ có hiệu lực khi `countryCode()` là nước của cửa hàng. Thứ tự: giá trị
 * Admin đã đặt → giá trị ở đây → mặc định trung lập của Core.
 *
 * Được đọc mỗi khi một cài đặt chưa đặt: trả mảng tĩnh, không truy vấn, không đọc `Settings`.
 */
#[PluginApi]
interface SettingDefaults
{
    public const string TAG = 'vani.settings.defaults';

    /** Mã nước ISO 3166-1 alpha-2. */
    public function countryCode(): string;

    /**
     * @return array<string, mixed> khoá cài đặt `core` => giá trị, vd. `['pricing.max_discount_percent' => 50]`
     */
    public function defaults(): array;
}
