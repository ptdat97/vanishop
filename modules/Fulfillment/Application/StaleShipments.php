<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Modules\Fulfillment\Domain\ShipmentCod;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\OrderLineData;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderReader;

/**
 * Tìm vận đơn chưa rời kho không còn khớp đơn. Huỷ vận đơn ở hãng và dựng lại vận đơn sau khi đổi size chạy sau commit;
 * tiến trình dừng đúng lúc đó thì kho vẫn thấy vận đơn cũ để đóng gói. Chỉ báo: huỷ và tạo lại là việc của nhân viên, vì
 * hãng có thể đang đến lấy.
 */
final class StaleShipments
{
    public const string ORDER_CLOSED = 'order_closed';

    public const string LINES = 'lines';

    public const string COD = 'cod_amount';

    private const int CHUNK = 200;

    public function __construct(private readonly OrderReader $orders) {}

    /**
     * @param  int  $graceMinutes  bỏ qua đơn vừa đổi trong N phút: việc dựng lại vận đơn có thể đang chạy
     * @return array{checked: int, issues: list<array{order: string, reason: string}>}
     */
    public function report(int $graceMinutes): array
    {
        $settledBefore = CarbonImmutable::now()->subMinutes($graceMinutes);
        $open = array_values(array_filter(ShipmentStatus::cases(), fn (ShipmentStatus $status): bool => $status->canMoveTo(ShipmentStatus::Cancelled)));
        $issues = [];
        $checked = 0;
        foreach (Shipment::query()->whereIn('status', $open)->distinct()->orderBy('order_id')->pluck('order_id')->chunk(self::CHUNK) as $orderIds) {
            $shipments = Shipment::query()->with('lines')->whereIn('order_id', $orderIds)->where('status', '!=', ShipmentStatus::Cancelled)->get()->groupBy('order_id');
            $lines = $this->orders->linesOf($orderIds->map(fn (mixed $id): int => (int) $id)->values()->all());
            foreach ($shipments as $orderId => $ofOrder) {
                $checked++;
                $order = $this->orders->find((int) $orderId);
                if ($order === null || ($order->updatedAt !== null && CarbonImmutable::parse($order->updatedAt)->greaterThan($settledBefore))) {
                    continue;
                }
                $reason = $this->mismatch($order, $lines[$orderId] ?? [], array_values($ofOrder->all()));
                if ($reason !== null) {
                    $issues[] = ['order' => $order->number, 'reason' => $reason];
                }
            }
        }
        if ($issues !== []) {
            Log::warning('Vận đơn chưa rời kho không khớp đơn — huỷ và tạo lại trước khi giao hãng.', ['issues' => count($issues), 'orders' => array_slice($issues, 0, 20)]);
        }

        return ['checked' => $checked, 'issues' => $issues];
    }

    /**
     * @param  list<OrderLineData>  $lines
     * @param  list<Shipment>  $shipments  vận đơn chưa huỷ của đơn
     */
    private function mismatch(OrderData $order, array $lines, array $shipments): ?string
    {
        if (in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Completed], true)) {
            return self::ORDER_CLOSED;
        }

        $ordered = [];
        foreach ($lines as $line) {
            if ($line->quantity > 0) {
                $ordered["{$line->id}:{$line->variantId}"] = $line->quantity;
            }
        }
        $shipped = [];
        $cod = 0;
        $anyLeft = false;
        foreach ($shipments as $shipment) {
            $cod += $shipment->cod_amount;
            $anyLeft = $anyLeft || $shipment->status->hasLeftWarehouse();
            foreach ($shipment->lines as $line) {
                $key = "{$line->order_line_id}:{$line->variant_id}";
                $shipped[$key] = ($shipped[$key] ?? 0) + $line->quantity;
            }
        }
        ksort($ordered);
        ksort($shipped);
        if ($ordered !== $shipped) {
            return self::LINES;
        }

        // Có kiện đã đi thì tiền có thể đã thu một phần: bảng kê COD đối chiếu, không phải lệnh này.
        $expected = array_sum(ShipmentCod::amounts(count($shipments), $order->paymentStatus === 'cod_pending', $order->totalAmount));

        return ! $anyLeft && $cod !== $expected ? self::COD : null;
    }
}
