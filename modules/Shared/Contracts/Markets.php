<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

use Modules\Shared\Contracts\Data\Market;

/**
 * Đọc thị trường (ADR-061). Chỉ có thị trường mặc định đang bật thì cửa hàng chạy với một tiền tệ như trước.
 */
#[PluginApi(PluginApi::EXPERIMENTAL)]
interface Markets
{
    /**
     * Mọi thị trường, kể cả đang tắt (màn hình cấu hình).
     *
     * @return list<Market>
     */
    public function all(): array;

    /**
     * Thị trường đang bật, mặc định đứng đầu.
     *
     * @return list<Market>
     */
    public function active(): array;

    public function default(): Market;

    /**
     * Tiền tệ cần nhập giá: tiền tệ cửa hàng đứng đầu, rồi tiền tệ của thị trường đã chọn nước (kể cả chưa bật, để nhập giá
     * trước khi mở).
     *
     * @return non-empty-list<string>
     */
    public function currencies(): array;

    /** Thị trường đang bật theo mã; không có hoặc đang tắt → null. */
    public function find(string $code): ?Market;

    /** Thị trường mặc định của ngôn ngữ đang xem; không thị trường nào nhận ngôn ngữ đó → thị trường mặc định. */
    public function forLocale(string $locale): Market;

    /** Thị trường đang bật giao tới nước này; không giao tới → null. */
    public function forCountry(string $countryCode): ?Market;
}
