<?php

declare(strict_types=1);

namespace Modules\Checkout\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;

/**
 * Ngữ cảnh một lần checkout cho trường plugin khai báo bằng closure (`PluginServiceProvider::checkoutFields`, 0.5.203):
 * plugin ẩn trường (trả `[]`), đặt gợi ý hay giới hạn `int` theo khách và tổng tiền. Cùng ngữ cảnh cho quote, trang checkout
 * và phép kiểm khi đặt hàng.
 */
#[PluginApi]
final readonly class CheckoutFieldContext
{
    public function __construct(
        /** Khách **đang đăng nhập**; null với khách vãng lai (kể cả khi SĐT nhập vào trùng hồ sơ có sẵn). */
        public ?int $customerId,
        /** Tổng của giỏ ở lần tính này (dòng, giảm giá, `Adjustment` của plugin…). */
        public Totals $totals,
    ) {}
}
