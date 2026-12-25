<?php

declare(strict_types=1);

namespace Modules\Returns\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Yêu cầu đổi/trả vừa chuyển trạng thái (không gồm lúc tạo: `ReturnRequested`). Giữa module: Notification báo khách.
 */
final readonly class ReturnStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $returnId, public int $orderId, public string $from, public string $to) {}
}
