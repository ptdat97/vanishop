<?php

declare(strict_types=1);

namespace Modules\Ordering\Events;

use Modules\Shared\Contracts\InTransactionEvent;

/**
 * Core hoàn tất các thay đổi dữ liệu bắt buộc trước khi commit huỷ đơn hoặc huỷ dòng.
 * Thông báo OrderCancelled và OrderLinesCancelled vẫn được phát sau commit.
 */
final readonly class OrderCancellationRecorded implements InTransactionEvent
{
    public function __construct(public OrderCancelled|OrderLinesCancelled $cancellation) {}
}
