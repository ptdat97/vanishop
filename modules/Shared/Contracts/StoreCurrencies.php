<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

/**
 * Đọc tiền tệ của cửa hàng cho plugin (ADR-061): chỉ hiện ưu đãi áp được cho khách đang xem, chọn tiền tệ trong form Admin.
 * Mã ISO 4217. Số tiền không quy đổi giữa hai tiền tệ.
 */
#[PluginApi(PluginApi::EXPERIMENTAL)]
interface StoreCurrencies
{
    /** Tiền tệ khách đang xem trên storefront; Admin, lệnh và job → tiền tệ của cửa hàng. */
    public function current(): string;

    /**
     * Tiền tệ đang bán hoặc đang chuẩn bị bán: tiền tệ của cửa hàng đứng đầu, rồi tiền tệ của thị trường đã chọn nước, kể cả
     * chưa bật.
     *
     * @return non-empty-list<string>
     */
    public function all(): array;
}
