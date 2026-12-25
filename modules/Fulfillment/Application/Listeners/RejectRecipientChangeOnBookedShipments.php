<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application\Listeners;

use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Contracts\FulfillmentRejected;
use Modules\Ordering\Events\OrderRecipientChangeRecorded;

/**
 * Hãng giữ số điện thoại và địa chỉ lúc đặt vận đơn, nên sửa ở đơn không tới người giao (L144, L148): từ chối, nhân viên huỷ
 * vận đơn trước.
 */
final class RejectRecipientChangeOnBookedShipments
{
    public function __construct(private readonly FulfillmentService $fulfillment) {}

    public function handle(OrderRecipientChangeRecorded $event): void
    {
        if ($this->fulfillment->hasBookedShipments($event->orderId)) {
            throw FulfillmentRejected::recipientAlreadyBooked();
        }
    }
}
