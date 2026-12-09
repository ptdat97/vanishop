<?php

declare(strict_types=1);

namespace Modules\Checkout\Contracts;

use Modules\Cart\Contracts\CartLineOption;
use Modules\Checkout\Contracts\Data\Fee;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Shared\Contracts\PluginApi;

/**
 * Extension point (tag `vani.checkout.fees`): phí cộng vào tổng đơn — phụ thu theo tuỳ chọn dòng (đọc
 * `TotalsLine::$options` của {@see CartLineOption}) hoặc phí của cả đơn. Core gọi ở bước `fees`
 * (priority 600, sau phí giao, trước thuế), kiểm tra rồi cộng vào `Totals::$fees` và tổng đơn.
 *
 * Phí sai (≤ 0, khác tiền tệ, `lineKey` không có, trùng mã trên cùng dòng) hoặc provider lỗi bị bỏ và ghi log.
 * Chỉ tính, không ghi DB, không I/O mạng; cùng ngữ cảnh → cùng kết quả (xem giá và đặt hàng khớp nhau).
 */
#[PluginApi(PluginApi::EXPERIMENTAL)]
interface FeeProvider
{
    public const string TAG = 'vani.checkout.fees';

    /**
     * @return list<Fee>
     */
    public function fees(TotalsContext $context): array;
}
