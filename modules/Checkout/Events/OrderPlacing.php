<?php

declare(strict_types=1);

namespace Modules\Checkout\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Ordering\Contracts\Data\PlacedOrder;
use Modules\Ordering\Events\OrderPlaced;
use Modules\Shared\Contracts\InTransactionEvent;
use Modules\Shared\Contracts\PluginApi;

/**
 * Đơn vừa tạo, thanh toán và khuyến mãi đã ghi, transaction đặt hàng chưa commit (thay hook `vani.order.after_create`,
 * ADR-055). Plugin ghi dữ liệu của mình cùng đơn (vd. trừ điểm); ném lỗi thì đơn rollback. Không gọi mạng.
 * Sau commit Core phát {@see OrderPlaced}.
 */
#[PluginApi]
final readonly class OrderPlacing implements InTransactionEvent
{
    use Dispatchable;

    public function __construct(public PlacedOrder $order) {}
}
