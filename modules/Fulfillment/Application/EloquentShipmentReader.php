<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Modules\Fulfillment\Contracts\Data\ShipmentView;
use Modules\Fulfillment\Contracts\ShipmentReader;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Fulfillment\Persistence\Models\ShipmentLine;
use Modules\Shared\Support\StoreClock;

final class EloquentShipmentReader implements ShipmentReader
{
    public function __construct(private readonly CarrierRegistry $registry) {}

    public function forOrder(int $orderId): array
    {
        return Shipment::query()->with('lines')->where('order_id', $orderId)->orderBy('id')->get()
            ->map(fn (Shipment $shipment): ShipmentView => new ShipmentView(
                id: $shipment->id,
                publicId: $shipment->public_id,
                carrierCode: $shipment->carrier_code,
                carrierLabel: $this->registry->carrier($shipment->carrier_code)?->label() ?? $shipment->carrier_code,
                serviceCode: $shipment->service_code,
                trackingNumber: $shipment->tracking_number,
                status: $shipment->status->value,
                codAmount: $shipment->cod_amount,
                lastError: $shipment->last_error,
                lines: $shipment->lines->map(fn (ShipmentLine $line): array => ['order_line_id' => $line->order_line_id, 'variant_id' => $line->variant_id, 'quantity' => $line->quantity])->values()->all(),
                events: DB::table('shipment_events')->where('shipment_id', $shipment->id)->orderBy('occurred_at')->orderBy('id')->get()
                    ->map(fn (object $event): array => ['status' => $event->status, 'description' => $event->description, 'at' => StoreClock::iso((string) $event->occurred_at)])
                    ->all(),
                deliveredAt: $shipment->delivered_at?->toIso8601String(),
                locationId: $shipment->location_id,
            ))->all();
    }

    public function byTrackingNumbers(array $trackingNumbers): array
    {
        $result = [];
        foreach (array_chunk(array_values(array_unique([...$trackingNumbers, ...array_map(mb_strtoupper(...), $trackingNumbers)])), 500) as $chunk) {
            foreach (Shipment::query()->whereIn('tracking_number', $chunk)->get(['id', 'order_id', 'status', 'cod_amount', 'tracking_number', 'actual_carrier_fee']) as $shipment) {
                $result[mb_strtoupper((string) $shipment->tracking_number)][$shipment->id] = ['id' => $shipment->id, 'order_id' => $shipment->order_id, 'status' => $shipment->status->value, 'cod_amount' => $shipment->cod_amount, 'carrier_fee' => $shipment->actual_carrier_fee];
            }
        }

        return array_map(function (array $shipments): array {
            ksort($shipments);

            return array_values($shipments);
        }, $result);
    }

    public function statusChangesBetween(DateTimeInterface $from, DateTimeInterface $to, int $afterId = 0, int $limit = 500): array
    {
        $limit = max(1, min(ShipmentReader::MAX_BATCH, $limit));
        do {
            $page = DB::table('shipment_events')->join('shipments', 'shipments.id', '=', 'shipment_events.shipment_id')
                ->where('shipment_events.created_at', '>=', $from)->where('shipment_events.created_at', '<', $to)
                ->where('shipment_events.id', '>', $afterId)
                ->orderBy('shipment_events.id')->limit($limit)
                ->get(['shipment_events.id', 'shipment_events.shipment_id', 'shipments.order_id', 'shipment_events.created_at']);
            if ($page->isEmpty()) {
                return [];
            }
            $afterId = (int) $page->last()->id;
            $moves = $this->moves($page->pluck('shipment_id')->unique()->values()->all(), $afterId);
            $changes = [];
            foreach ($page as $event) {
                if (isset($moves[$event->id])) {
                    $changes[] = [
                        'event_id' => (int) $event->id, 'shipment_id' => (int) $event->shipment_id, 'order_id' => (int) $event->order_id,
                        'from' => $moves[$event->id][0]->value, 'to' => $moves[$event->id][1]->value, 'at' => StoreClock::iso((string) $event->created_at),
                    ];
                }
            }
        } while ($changes === []);

        return $changes;
    }

    /**
     * `shipment_events` lưu cả tin đến trễ bị bỏ qua, không đánh dấu; mọi lần đổi trạng thái đều có dòng ở đây và được ghi khi
     * đang khoá vận đơn, nên đi lại theo id bằng đúng máy trạng thái thì ra các lần đổi thật.
     *
     * @param  list<int>  $shipmentIds
     * @return array<int, array{0: ShipmentStatus, 1: ShipmentStatus}> event id => [từ, sang]
     */
    private function moves(array $shipmentIds, int $upToId): array
    {
        $moves = [];
        $current = [];
        foreach (DB::table('shipment_events')->whereIn('shipment_id', $shipmentIds)->where('id', '<=', $upToId)->orderBy('id')->get(['id', 'shipment_id', 'status']) as $event) {
            $from = $current[$event->shipment_id] ?? ShipmentStatus::PendingBooking;
            $to = ShipmentStatus::from($event->status);
            if ($from->canMoveTo($to)) {
                $moves[(int) $event->id] = [$from, $to];
                $current[$event->shipment_id] = $to;
            }
        }

        return $moves;
    }
}
