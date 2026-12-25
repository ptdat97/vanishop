<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application\Listeners;

use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Contracts\FulfillmentRejected;
use Modules\Ordering\Events\OrderPhoneChangeRecorded;

/**
 * Hãng giữ số điện thoại lúc đặt vận đơn, nên sửa số ở đơn không tới người giao (L144): từ chối, nhân viên huỷ vận đơn trước.
 */
final class RejectPhoneChangeOnBookedShipments
{
    public function __construct(private readonly FulfillmentService $fulfillment) {}

    public function handle(OrderPhoneChangeRecorded $event): void
    {
        if ($this->fulfillment->hasBookedShipments($event->orderId)) {
            throw FulfillmentRejected::phoneAlreadyBooked();
        }
    }
}
