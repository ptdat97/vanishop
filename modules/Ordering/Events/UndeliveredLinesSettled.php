<?php

declare(strict_types=1);

namespace Modules\Ordering\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Shared\Contracts\PluginApi;

/**
 * Nhân viên chốt đơn theo phần đã giao: hàng hoàn về đã bỏ khỏi đơn, tiền đã tính lại. Phát một lần mỗi lần chốt, sau
 * `OrderLinesCancelled` và `OrderAmountChanged` (nếu bỏ phí giao) của chính lần đó.
 */
#[PluginApi]
final readonly class UndeliveredLinesSettled implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  string  $settlementId  định danh lần chốt (ULID)
     */
    public function __construct(
        public int $orderId,
        public string $publicId,
        public string $settlementId,
        public int $fromTotal,
        public int $toTotal,
        public string $reason,
    ) {}
}
