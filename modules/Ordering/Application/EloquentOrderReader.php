<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use DateTimeInterface;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\OrderLineData;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\Data\PriceBreakdown;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Persistence\Models\OrderFee;
use Modules\Ordering\Persistence\Models\OrderLine;
use Modules\Shared\Support\Phones;
use Modules\Shared\Support\StoreCurrency;

final class EloquentOrderReader implements OrderReader
{
    public function find(int $orderId): ?OrderData
    {
        $order = Order::query()->find($orderId);

        return $order === null ? null : $this->toData($order);
    }

    public function numbers(array $orderIds): array
    {
        return $orderIds === [] ? [] : Order::query()->whereIn('id', array_values(array_unique($orderIds)))->pluck('number', 'id')
            ->map(fn (mixed $number): string => (string) $number)->all();
    }

    public function priceBreakdown(int $orderId): ?PriceBreakdown
    {
        return $this->priceBreakdowns([$orderId])[$orderId] ?? null;
    }

    public function priceBreakdowns(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }
        $calculator = new PriceBreakdownCalculator;

        return Order::query()->with(['lines', 'adjustments', 'fees'])->whereIn('id', array_values(array_unique(array_map('intval', $orderIds))))->get()
            ->mapWithKeys(fn (Order $order): array => [(int) $order->id => $calculator->for($order)])
            ->all();
    }

    public function findByPublicId(string $publicId): ?OrderData
    {
        $order = Order::query()->where('public_id', $publicId)->first();

        return $order === null ? null : $this->toData($order);
    }

    public function findByNumber(string $number): ?OrderData
    {
        $order = Order::query()->where('number', strtoupper(trim($number)))->first();

        return $order === null ? null : $this->toData($order);
    }

    public function lines(int $orderId): array
    {
        return $this->linesOf([$orderId])[$orderId] ?? [];
    }

    public function linesOf(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }
        $ids = array_values(array_unique(array_map('intval', $orderIds)));
        $result = array_fill_keys(Order::query()->whereIn('id', $ids)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all(), []);
        $refundableFees = OrderFee::query()->whereIn('order_id', array_keys($result))->whereNotNull('order_line_id')->where('refundable', true)
            ->groupBy('order_line_id')->selectRaw('order_line_id, sum(amount) as amount')->pluck('amount', 'order_line_id');
        foreach (OrderLine::query()->with('components')->whereIn('order_id', array_keys($result))->orderBy('id')->get() as $line) {
            $result[(int) $line->order_id][] = new OrderLineData($line->id, $line->variant_id, $line->sku, $line->product_name, $line->quantity, $line->total_amount, (array) ($line->variant_options ?? []), $line->brand_name, (array) ($line->meta['options'] ?? []), $line->unit_amount, (int) ($refundableFees[$line->id] ?? 0),
                $line->subtotal_amount, $line->discount_amount, $line->tax_rate_bp, $line->tax_amount, $line->componentData(), $line->meta['customs'] ?? null, $line->image_url);
        }

        return $result;
    }

    public function customerOrderIds(int $customerId): array
    {
        return Order::query()->where('customer_id', $customerId)->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    public function customerHasPlacedOrder(int $customerId): bool
    {
        return Order::query()
            ->where('customer_id', $customerId)
            ->where('order_status', '!=', OrderStatus::Cancelled->value)
            ->exists();
    }

    public function customerStats(int $customerId): array
    {
        $row = Order::query()
            ->where('customer_id', $customerId)
            ->where('order_status', '!=', OrderStatus::Cancelled->value)
            // Đơn thay thế khi đổi hàng không phải một lần mua; tiền khách bù chênh vẫn là chi tiêu.
            ->selectRaw(
                'coalesce(sum(case when source <> ? then 1 else 0 end), 0) as orders_count, coalesce(sum('.StoreCurrency::amountSql('total_amount').'), 0) as total_spent, '
                .'min(case when source <> ? then placed_at end) as first_order_at, max(case when source <> ? then placed_at end) as last_order_at',
                ['exchange', 'exchange', 'exchange'],
            )
            ->toBase()
            ->first();

        return [
            'orders_count' => (int) ($row->orders_count ?? 0), 'total_spent' => (int) ($row->total_spent ?? 0),
            'first_order_at' => ($row->first_order_at ?? null) === null ? null : (string) $row->first_order_at,
            'last_order_at' => ($row->last_order_at ?? null) === null ? null : (string) $row->last_order_at,
        ];
    }

    public function deliveryHistory(string $phone, ?int $exceptOrderId = null): array
    {
        $parsed = Phones::recognize($phone);
        if ($parsed === null) {
            return ['orders' => 0, 'delivered' => 0, 'returned_to_sender' => 0, 'cancelled' => 0];
        }
        $row = Order::query()
            ->where('customer_phone', $parsed->e164)
            ->when($exceptOrderId !== null, fn (Builder $query) => $query->whereKeyNot($exceptOrderId))
            ->selectRaw("count(*) as orders, sum(case when fulfillment_status = 'delivered' then 1 else 0 end) as delivered, sum(case when fulfillment_status = 'returned_to_sender' then 1 else 0 end) as returned, sum(case when order_status = 'cancelled' then 1 else 0 end) as cancelled")
            ->toBase()
            ->first();

        return [
            'orders' => (int) ($row->orders ?? 0), 'delivered' => (int) ($row->delivered ?? 0),
            'returned_to_sender' => (int) ($row->returned ?? 0), 'cancelled' => (int) ($row->cancelled ?? 0),
        ];
    }

    public function cancellations(int $orderId): array
    {
        $variants = OrderLine::query()->where('order_id', $orderId)->pluck('variant_id', 'id');

        return DB::table('order_events')->where('order_id', $orderId)->where('type', 'lines_cancelled')->orderBy('id')->get()
            ->map(function (object $event) use ($variants): array {
                $data = (array) json_decode((string) $event->data, true);

                return [
                    'cancellation_id' => (string) ($data['cancellation_id'] ?? ''),
                    'reason' => (string) $event->reason,
                    // Số tiền đơn giảm ròng (đã trừ khuyến mãi thu hồi, 0.3.31) — khớp OrderLinesCancelled::$amount.
                    'amount' => (int) ($data['totals']['net'] ?? $data['totals']['total'] ?? 0),
                    'promotion_clawback' => (int) ($data['totals']['promotion_clawback'] ?? 0),
                    'lines' => array_map(fn (array $line): array => [
                        'order_line_id' => (int) $line['order_line_id'], 'variant_id' => (int) ($variants[$line['order_line_id']] ?? 0),
                        'quantity' => (int) $line['quantity'], 'amount' => (int) $line['total'],
                    ], (array) ($data['lines'] ?? [])),
                ];
            })->all();
    }

    public function replacements(int $orderId): array
    {
        return DB::table('order_events')->where('order_id', $orderId)->where('type', 'line_replaced')->orderBy('id')->get(['reason', 'data'])
            ->map(function (object $event): array {
                $data = (array) json_decode((string) $event->data, true);

                return [
                    'change_id' => (string) $data['change_id'], 'reason' => (string) $event->reason,
                    'order_line_id' => (int) $data['line_id'], 'variant_id' => (int) $data['from']['variant_id'],
                    'new_order_line_id' => (int) $data['new_line_id'], 'new_variant_id' => (int) $data['to']['variant_id'],
                    'quantity' => (int) $data['quantity'], 'amount' => (int) $data['removed']['total'],
                    'added_amount' => (int) $data['added'], 'promotion_clawback' => (int) $data['promotion_clawback'],
                ];
            })->all();
    }

    public function changedSince(?DateTimeInterface $since, ?int $afterId, int $limit): array
    {
        return Order::query()
            ->when($since !== null, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('updated_at', '>', $since)
                ->orWhere(fn (Builder $query) => $query->where('updated_at', $since)->where('id', '>', $afterId ?? 0))))
            ->orderBy('updated_at')
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->map(fn (Order $order): OrderData => $this->toData($order))
            ->all();
    }

    public function milestones(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }
        $events = DB::table('order_events')->whereIn('order_id', array_values(array_unique(array_map('intval', $orderIds))))
            ->whereIn('type', ['status_changed', 'status_overridden', 'fulfillment_status_changed'])
            ->orderBy('id')->get(['order_id', 'type', 'to_status', 'reason', 'created_at']);
        $result = [];
        foreach ($events as $event) {
            $milestone = match ([(string) $event->type, (string) $event->to_status]) {
                ['status_changed', 'confirmed'], ['status_overridden', 'confirmed'], ['status_overridden', 'processing'] => 'confirmed',
                ['fulfillment_status_changed', 'delivered'] => 'delivered',
                ['status_changed', 'completed'], ['status_overridden', 'completed'] => 'completed',
                ['status_changed', 'cancelled'] => 'cancelled',
                default => null,
            };
            if ($milestone !== null) {
                $result[(int) $event->order_id][$milestone] = ['at' => Carbon::parse((string) $event->created_at)->toIso8601String(), 'reason' => (string) $event->reason];
            }
        }

        return $result;
    }

    private function toData(Order $order): OrderData
    {
        return new OrderData(
            id: $order->id, publicId: $order->public_id, number: $order->number, customerId: $order->customer_id === null ? null : (int) $order->customer_id,
            status: $order->order_status, paymentStatus: $order->payment_status, paymentMethod: (string) $order->payment_method,
            totalAmount: $order->total_amount, currencyCode: $order->currency_code, reservationKey: (string) $order->reservation_key,
            returnStatus: (string) $order->return_status,
            recipient: [
                'full_name' => (string) ($order->customer_snapshot['full_name'] ?? ''), 'phone' => (string) ($order->customer_snapshot['phone'] ?? ''),
                'email' => isset($order->customer_snapshot['email']) && $order->customer_snapshot['email'] !== '' ? (string) $order->customer_snapshot['email'] : null,
            ],
            shippingAddress: array_map('strval', (array) $order->shipping_address),
            fulfillmentStatus: (string) $order->fulfillment_status,
            placedAt: $order->placed_at->toIso8601String(),
            updatedAt: $order->updated_at?->toIso8601String(),
            meta: (array) ($order->meta ?? []),
            source: (string) $order->source,
            shippingMethod: (array) ($order->shipping_method ?? []),
            parentOrderId: $order->parent_order_id === null ? null : (int) $order->parent_order_id,
            locale: $order->locale,
            dueOnDelivery: $order->dueOnDelivery(),
        );
    }
}
