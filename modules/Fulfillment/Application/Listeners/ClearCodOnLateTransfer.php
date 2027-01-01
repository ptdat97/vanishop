<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application\Listeners;

use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Contracts\FulfillmentRejected;
use Modules\Payment\Events\LateTransferRecorded;

/**
 * Đơn trả khi nhận hàng vừa được trả bằng chuyển khoản: vận đơn chưa đặt ở hãng được tạo lại với thu hộ 0 đ trong cùng
 * transaction. Đã đặt ở hãng thì từ chối, vì hãng vẫn thu theo số cũ và khách trả hai lần.
 */
final class ClearCodOnLateTransfer
{
    public function __construct(
        private readonly FulfillmentService $fulfillment,
        private readonly RebuildShipmentsOnLinesChanged $rebuild,
    ) {}

    public function handle(LateTransferRecorded $event): void
    {
        if ($this->fulfillment->hasBookedShipments($event->orderId)) {
            throw FulfillmentRejected::codAlreadyBooked();
        }
        if ($this->fulfillment->outdated($event->orderId, false)) {
            $this->rebuild->rebuild($event->orderId, 'paid_by_transfer', atomic: true);
        }
    }
}
