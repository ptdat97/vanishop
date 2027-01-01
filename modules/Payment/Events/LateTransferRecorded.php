<?php

declare(strict_types=1);

namespace Modules\Payment\Events;

use Modules\Shared\Contracts\InTransactionEvent;

/**
 * Nhân viên vừa xác nhận tiền chuyển khoản của đơn khách đã đổi sang trả khi nhận hàng, chưa commit: đơn đã trả, không còn
 * thu hộ. Fulfillment dựng lại vận đơn, hoặc từ chối khi vận đơn đã đặt ở hãng với tiền thu hộ cũ và cả lần xác nhận rollback.
 */
final readonly class LateTransferRecorded implements InTransactionEvent
{
    public function __construct(public int $orderId) {}
}
