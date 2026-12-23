<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Inventory\Contracts\Data\HeldAction;
use Modules\Inventory\Contracts\Data\HeldOwnerView;
use Modules\Inventory\Contracts\ReservationOwner;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Persistence\Models\Order;

/**
 * Hàng còn giữ của đơn đã đóng được nhả hay trừ kho (docs/08-inventory/inventory.md §6).
 */
final class OrderReservationOwner implements ReservationOwner
{
    private const array COLUMNS = ['id', 'public_id', 'number', 'reservation_key', 'order_status', 'fulfillment_status'];

    /** Chưa kiện nào rời kho: huỷ đơn lúc này thì hàng chắc chắn còn trong kho. */
    private const array IN_WAREHOUSE = ['unfulfilled', 'allocated'];

    public function describe(array $keys): array
    {
        $canView = Gate::allows('orders.view');

        return Order::query()->whereIn('reservation_key', $keys)->get(self::COLUMNS)->mapWithKeys(fn (Order $order): array => [
            (string) $order->reservation_key => new HeldOwnerView(
                $order->number,
                __("ordering::labels.order_status.{$order->order_status->value}").' · '.__("ordering::labels.fulfillment_status.{$order->fulfillment_status}"),
                $canView ? route('admin.orders.orders.show', $order) : null,
                $this->action($order),
            ),
        ])->all();
    }

    public function lockAction(string $key): ?HeldAction
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('ReservationOwner::lockAction phải chạy trong transaction.');
        }
        // Đọc id trước, khoá theo khoá chính: khoá theo chỉ mục phụ giữ cả khoảng trống, chặn đơn mới.
        $id = Order::query()->where('reservation_key', $key)->value('id');
        $order = $id === null ? null : Order::query()->whereKey($id)->lockForUpdate()->first(self::COLUMNS);

        return $order === null ? null : $this->action($order);
    }

    /**
     * Đơn huỷ sau khi có kiện rời kho, đơn đang giao hoặc hoàn về: không biết hàng ở đâu nên không cho bấm.
     */
    private function action(Order $order): ?HeldAction
    {
        if ($order->order_status === OrderStatus::Cancelled) {
            return in_array($order->fulfillment_status, self::IN_WAREHOUSE, true) ? HeldAction::Release : null;
        }

        return $order->order_status === OrderStatus::Completed || $order->fulfillment_status === 'delivered' ? HeldAction::Commit : null;
    }
}
