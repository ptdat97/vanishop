<?php

declare(strict_types=1);

namespace Modules\Ordering\Events;

use Modules\Shared\Contracts\InTransactionEvent;

/**
 * Số điện thoại liên hệ của đơn vừa đổi, chưa commit (L144). Fulfillment từ chối khi vận đơn đã đặt ở hãng với số cũ, và
 * lần sửa rollback.
 */
final readonly class OrderPhoneChangeRecorded implements InTransactionEvent
{
    public function __construct(public int $orderId) {}
}
