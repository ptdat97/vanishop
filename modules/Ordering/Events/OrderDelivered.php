<?php

declare(strict_types=1);

namespace Modules\Ordering\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Shared\Contracts\PluginApi;

/**
 * Đơn đã giao hết (0.5.186): `fulfillment_status` chuyển sang `delivered` — mọi vận đơn của đơn đã giao thành công.
 * Thời điểm chuyển giao hàng hoá cho người mua (hoá đơn điện tử, loyalty…). Phát một lần mỗi lần chuyển trạng thái.
 */
#[PluginApi]
final readonly class OrderDelivered implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $orderId,
        public string $publicId,
        public string $number,
        public string $source,
    ) {}
}
