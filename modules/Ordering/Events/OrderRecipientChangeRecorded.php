<?php

declare(strict_types=1);

namespace Modules\Ordering\Events;

use Modules\Shared\Contracts\InTransactionEvent;

/**
 * Số điện thoại (L144) hoặc địa chỉ giao (L148) của đơn vừa đổi, chưa commit. Fulfillment từ chối khi vận đơn đã đặt ở
 * hãng với thông tin cũ, và lần sửa rollback.
 */
final readonly class OrderRecipientChangeRecorded implements InTransactionEvent
{
    public function __construct(public int $orderId) {}
}
