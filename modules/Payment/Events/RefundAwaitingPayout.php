<?php

declare(strict_types=1);

namespace Modules\Payment\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Khoản hoàn phải do nhân viên tự chuyển trả khách: cổng không hoàn được (COD, chuyển khoản), hoặc lệnh hoàn qua cổng lỗi.
 */
final readonly class RefundAwaitingPayout implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $refundId, public int $paymentId, public int $orderId, public int $amount) {}
}
