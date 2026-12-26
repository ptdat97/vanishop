<?php

declare(strict_types=1);

namespace Modules\Checkout\Contracts;

use Modules\Checkout\Contracts\Data\TotalsLine;
use Modules\Shared\Contracts\PluginApi;
use Modules\Shared\Domain\Money\Money;

/**
 * Service contract: một dòng còn được giảm bao nhiêu trước khi chốt chặn của Core cắt (thành tiền dòng và trần giảm của cửa
 * hàng). Plugin tự giảm giá (`TotalsCalculator`, hook `vani.service.checkout.totals`) đọc trước khi giảm, để không báo hay
 * trừ của khách nhiều hơn số thật sự được giảm. Chốt chặn dùng cùng phép tính.
 */
#[PluginApi]
interface DiscountAllowance
{
    /**
     * Số tiền còn giảm thêm được của dòng, sau phần đã giảm bằng giá và `TotalsLine::$discount`; không âm.
     */
    public function remaining(TotalsLine $line): Money;
}
