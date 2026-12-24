<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

/**
 * Đọc các nước cửa hàng bán tới cho plugin (ADR-061): bảng phí, luật địa chỉ, cảnh báo thiếu cấu hình theo nước.
 */
#[PluginApi(PluginApi::EXPERIMENTAL)]
interface StoreCountries
{
    /**
     * Nước đang bán hoặc đang chuẩn bị bán: nước của thị trường mặc định đứng đầu, rồi nước của thị trường khác, kể cả
     * chưa bật. `name` theo ngôn ngữ đang dùng, `currency` là tiền tệ của đơn giao tới nước đó.
     *
     * @return list<array{code: string, name: string, currency: string}>
     */
    public function all(): array;
}
