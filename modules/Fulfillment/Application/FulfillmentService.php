<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Extension\Facades\Hook;
use Modules\Fulfillment\Contracts\Data\AllocationProposal;
use Modules\Fulfillment\Contracts\Data\ShipmentData;
use Modules\Fulfillment\Contracts\Data\SourcingRequest;
use Modules\Fulfillment\Contracts\FulfillmentRejected;
use Modules\Fulfillment\Domain\AllocationCheck;
use Modules\Fulfillment\Domain\BookingRetry;
use Modules\Fulfillment\Domain\FulfillmentProgress;
use Modules\Fulfillment\Domain\ShipmentCod;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Events\ShipmentCreated;
use Modules\Fulfillment\Events\ShipmentStatusChanged;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Fulfillment\Persistence\Models\ShipmentLine;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Inventory\Contracts\Data\ReservationLine;
use Modules\Inventory\Contracts\Data\ReservedLine;
use Modules\Inventory\Contracts\InventoryReservation;
use Modules\Inventory\Contracts\InventoryReturns;
use Modules\Ordering\Contracts\Data\OrderLineComponent;
use Modules\Ordering\Contracts\Data\OrderLineData;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Contracts\OrderTransitions;
use Modules\Ordering\Contracts\UndeliveredLines;
use Modules\Payment\Contracts\Payments;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\ExternalCalls;
use Throwable;

/**
 * docs/09-order/fulfillment.md §3 (chế độ internal). Mọi thay đổi shipment: khoá dòng shipment → ghi shipment_events
 * (unique chống trùng) → không cho lùi trạng thái → xuất hàng giữ của kiện khi kiện rời kho → tính lại
 * fulfillment_status của đơn → nhập lại kho khi hàng hoàn về.
 */
final class FulfillmentService
{
    /** Thời hạn giữ chỗ khi đặt vận đơn — dài hơn timeout HTTP của plugin hãng (thường 30 giây). */
    private const int BOOKING_LEASE_SECONDS = 120;

    public function __construct(
        private readonly CarrierRegistry $registry,
        private readonly OrderReader $orders,
        private readonly OrderTransitions $transitions,
        private readonly UndeliveredLines $undelivered,
        private readonly InventoryReservation $inventory,
        private readonly InventoryReturns $returns,
        private readonly AuditLogger $audit,
        private readonly CarrierSelection $carriers,
        private readonly FulfillmentSettings $fulfillmentSettings,
        private readonly Payments $payments,
        private readonly CurrentContext $context,
    ) {}

    /**
     * Tạo shipment cho đơn đã xác nhận theo SourcingStrategy, chỉ cho phần hàng chưa nằm trong vận đơn nào còn hiệu lực
     * (cả đơn, hoặc phần của kiện đã huỷ). Trả các shipment id vừa tạo.
     *
     * Carrier: chỉ định tường minh (nhân viên) → quy tắc `CarrierAssignment` của plugin (EP v3 X3) → carrier của phương thức giao khách chọn (`shippingMethod.source`,
     * dịch vụ = `shippingMethod.code`) nếu carrier đó đang bật → carrier mặc định (FulfillmentSettings::DEFAULT_CARRIER).
     *
     * @return list<int>
     */
    public function createForOrder(int $orderId, ?string $carrierCode = null): array
    {
        [$carrierCode, $serviceCode, $assignedBy] = $this->carriers->choose($orderId, $carrierCode);
        $carrier = $this->registry->carrier($carrierCode) ?? throw new \InvalidArgumentException("Carrier [{$carrierCode}] chưa đăng ký.");

        $ids = DB::transaction(function () use ($orderId, $carrierCode, $serviceCode, $assignedBy): array {
            // Khoá đơn theo khoá chính rồi mới đọc: các lần tạo song song (listener xác nhận, nhân viên bấm, hàng loạt) xếp
            // hàng — lần sau thấy vận đơn đã có — và không tạo vận đơn cho đơn vừa bị huỷ. Không khoá bằng locking read trên
            // index `order_id` khi chưa có dòng (khoá khoảng trống → deadlock thay vì từ chối).
            try {
                $this->transitions->lock($orderId);
            } catch (ModelNotFoundException) {
                throw FulfillmentRejected::orderNotReady('missing');
            }
            $order = $this->orders->find($orderId) ?? throw FulfillmentRejected::orderNotReady('missing');
            if (! in_array($order->status, [OrderStatus::Confirmed, OrderStatus::Processing], true)) {
                throw FulfillmentRejected::orderNotReady($order->status->value);
            }
            $missing = $this->missingQuantities($orderId);
            if ($missing === []) {
                throw FulfillmentRejected::alreadyHasShipments();
            }

            $allLines = $this->orders->lines($orderId);
            $lines = [];
            foreach ($allLines as $line) {
                if (isset($missing[$line->id])) {
                    $lines[] = $missing[$line->id] === $line->quantity ? $line : new OrderLineData(...[...get_object_vars($line), 'quantity' => $missing[$line->id]]);
                }
            }
            $active = Shipment::query()->with('lines')->where('order_id', $orderId)->where('status', '!=', ShipmentStatus::Cancelled)->get();
            $reserved = $this->unassigned($this->inventory->reservedLines($order->reservationKey), $active, $allLines);
            $strategy = $this->registry->sourcing()
                ?? throw new \InvalidArgumentException('SourcingStrategy chưa đăng ký.');
            $proposals = $strategy->allocate(new SourcingRequest($orderId, $lines, $reserved, $order->shippingAddress));
            $orderLines = [];
            foreach ($lines as $line) {
                $orderLines[$line->id] = ['variant' => $line->variantId, 'quantity' => $line->quantity, 'components' => OrderLineComponent::quantities($line->components)];
            }
            if (! AllocationCheck::matches(
                array_map(fn (AllocationProposal $proposal): array => ['location' => $proposal->locationId, 'lines' => $proposal->lines], $proposals),
                $orderLines,
                array_map(fn (ReservedLine $row): array => ['location' => $row->locationId, 'variant' => $row->variantId, 'quantity' => $row->quantity, 'set' => $row->setVariantId], $reserved),
            )) {
                throw FulfillmentRejected::allocationMismatch();
            }

            $ids = [];
            // Thu hộ: cả đơn khi trả khi nhận hàng, hoặc phần thu thêm của đơn đã trả trước (L117).
            $cod = ShipmentCod::amounts(count($proposals), $order->dueOnDelivery, (int) $active->sum('cod_amount'));
            foreach ($proposals as $index => $proposal) {
                $shipment = Shipment::query()->create([
                    'public_id' => (string) Str::ulid(), 'order_id' => $orderId, 'location_id' => $proposal->locationId,
                    'carrier_code' => $carrierCode, 'service_code' => $serviceCode, 'cod_amount' => $cod[$index], 'currency_code' => $order->currencyCode,
                    'status' => ShipmentStatus::PendingBooking,
                ]);
                foreach ($proposal->lines as $lineId => $quantity) {
                    ShipmentLine::query()->create(['shipment_id' => $shipment->id, 'order_line_id' => $lineId, 'variant_id' => $orderLines[$lineId]['variant'], 'quantity' => $quantity]);
                }
                $this->recordEvent($shipment, ShipmentStatus::PendingBooking, "created:{$shipment->public_id}", 'system', $assignedBy, []);
                event(new ShipmentCreated($shipment->id, $orderId, $carrierCode));
                $ids[] = $shipment->id;
            }

            if ($order->status === OrderStatus::Confirmed) {
                $this->transitions->transition($orderId, OrderStatus::Processing, 'shipments_created', 'system');
            }
            $this->syncOrder($orderId);

            return $ids;
        }, attempts: 3);

        if ($carrier->capabilities()->autoBooking && $this->fulfillmentSettings->bookOnCreate()) {
            $this->pushToCarrier($ids);
        }

        return $ids;
    }

    /**
     * Hàng của đơn chưa nằm trong vận đơn nào còn hiệu lực; rỗng = đủ vận đơn.
     *
     * @return array<int, int> dòng đơn => số lượng
     */
    public function missingQuantities(int $orderId): array
    {
        return $this->quantitiesOutside($orderId, [ShipmentStatus::Cancelled]);
    }

    /** Mọi hàng của đơn đang đi hoặc đã giao: không thiếu vận đơn, không còn phần hoàn về chờ chốt. */
    public function covered(int $orderId): bool
    {
        return $this->quantitiesOutside($orderId, [ShipmentStatus::Cancelled, ShipmentStatus::Returned]) === [];
    }

    /**
     * Phần hoàn về còn trên đơn khi mọi kiện đã xong và ít nhất một kiện đã giao; rỗng = không có gì để chốt. Cả đơn hoàn về
     * thì huỷ đơn; còn kiện đã huỷ chưa tạo lại thì tạo vận đơn trước.
     *
     * @return array<int, int> dòng đơn => số lượng
     */
    public function returnedQuantities(int $orderId): array
    {
        $statuses = Shipment::query()->where('order_id', $orderId)->where('status', '!=', ShipmentStatus::Cancelled)->pluck('status');
        if (! $statuses->contains(ShipmentStatus::Delivered) || ! $statuses->contains(ShipmentStatus::Returned)
            || $statuses->contains(fn (ShipmentStatus $status): bool => ! $status->isTerminal()) || $this->missingQuantities($orderId) !== []) {
            return [];
        }

        return $this->quantitiesOutside($orderId, [ShipmentStatus::Cancelled, ShipmentStatus::Returned]);
    }

    /** Chốt đơn theo phần đã giao: bỏ hàng của kiện hoàn về khỏi đơn, tiền thu hộ hoặc khoản hoàn theo phần còn lại. */
    public function settleReturned(int $orderId, string $reason): void
    {
        DB::transaction(function () use ($orderId, $reason): void {
            $this->transitions->lock($orderId);
            $quantities = $this->returnedQuantities($orderId);
            if ($quantities === []) {
                throw FulfillmentRejected::nothingToSettle();
            }
            $collected = (int) Shipment::query()->where('order_id', $orderId)->where('status', ShipmentStatus::Delivered)->sum('cod_amount');
            $this->undelivered->cancelUndelivered($orderId, $quantities, $collected, $reason);
            $this->syncOrder($orderId);
        }, attempts: 3);
    }

    /**
     * @param  list<ShipmentStatus>  $ignored  trạng thái vận đơn không tính là đã có hàng
     * @return array<int, int> dòng đơn => số lượng không nằm trong các vận đơn còn lại
     */
    private function quantitiesOutside(int $orderId, array $ignored): array
    {
        $shipped = ShipmentLine::query()->join('shipments', 'shipments.id', '=', 'shipment_lines.shipment_id')
            ->where('shipments.order_id', $orderId)->whereNotIn('shipments.status', array_column($ignored, 'value'))
            ->groupBy('shipment_lines.order_line_id')->selectRaw('shipment_lines.order_line_id, sum(shipment_lines.quantity) as quantity')
            ->pluck('quantity', 'order_line_id')->map(fn (mixed $quantity): int => (int) $quantity)->all();

        return FulfillmentProgress::missing(array_column($this->orders->lines($orderId), 'quantity', 'id'), $shipped);
    }

    /**
     * Hàng đang giữ của đơn chưa thuộc vận đơn nào: bỏ phần của các vận đơn còn trong kho (kiện đã rời kho đã xuất hàng giữ).
     *
     * @param  list<ReservedLine>  $reserved
     * @param  Collection<int, Shipment>  $active
     * @param  list<OrderLineData>  $lines
     * @return list<ReservedLine>
     */
    private function unassigned(array $reserved, Collection $active, array $lines): array
    {
        $orderLines = array_column($lines, null, 'id');
        $taken = [];
        foreach ($active as $shipment) {
            if ($shipment->status->hasLeftWarehouse()) {
                continue;
            }
            foreach ($shipment->lines as $line) {
                $orderLine = $orderLines[$line->order_line_id] ?? null;
                $set = $orderLine === null || $orderLine->components === [] ? 0 : $orderLine->variantId;
                foreach ($orderLine?->stockQuantities($line->quantity) ?? [] as $variantId => $quantity) {
                    $key = "{$shipment->location_id}:{$set}:{$variantId}";
                    $taken[$key] = ($taken[$key] ?? 0) + $quantity;
                }
            }
        }

        $free = [];
        foreach ($reserved as $row) {
            $key = "{$row->locationId}:".($row->setVariantId ?? 0).":{$row->variantId}";
            $used = min($row->quantity, $taken[$key] ?? 0);
            $taken[$key] = ($taken[$key] ?? 0) - $used;
            if ($row->quantity > $used) {
                $free[] = $used === 0 ? $row : new ReservedLine($row->variantId, $row->locationId, $row->quantity - $used, $row->setVariantId);
            }
        }

        return $free;
    }

    /**
     * "Giao trước phần có hàng" (0.5.36, backlog L37 — Owner 2026-11-19): tách vận đơn đang chờ đặt thành hai — `$move`
     * (order_line_id → số lượng) sang vận đơn mới cùng kho/hãng, ở "Chờ đóng gói" (vd. món đặt trước còn chờ hàng); vận đơn
     * cũ giữ phần còn lại để đẩy lên hãng trước. COD thu theo giá trị từng kiện: vận đơn mới thu tiền hàng của phần chuyển
     * (thành tiền dòng đã phân bổ giảm giá, chia theo số lượng), vận đơn cũ giữ phần còn lại + phí ship. Phí ship kiện thứ
     * hai cửa hàng chịu. Mỗi kiện rời kho thì trừ tồn phần hàng của kiện đó.
     *
     * @param  array<int, int>  $move
     */
    public function split(int $shipmentId, array $move, ?int $staffId = null): int
    {
        $move = array_filter(array_map('intval', $move), fn (int $quantity): bool => $quantity > 0);

        return DB::transaction(function () use ($shipmentId, $move, $staffId): int {
            $shipment = Shipment::query()->whereKey($shipmentId)->lockForUpdate()->firstOrFail();
            if (! $shipment->status->awaitsBooking() || $shipment->booking_lease !== null) {
                throw FulfillmentRejected::invalidTransition($shipment->status->value, 'split');
            }
            $lines = ShipmentLine::query()->where('shipment_id', $shipment->id)->get()->keyBy('order_line_id');
            $remaining = 0;
            foreach ($lines as $lineId => $line) {
                $moved = $move[$lineId] ?? 0;
                if ($moved > $line->quantity) {
                    throw FulfillmentRejected::splitInvalid();
                }
                $remaining += $line->quantity - $moved;
            }
            if ($move === [] || array_diff_key($move, $lines->all()) !== [] || $remaining === 0) {
                throw FulfillmentRejected::splitInvalid();
            }

            $orderLines = collect($this->orders->lines($shipment->order_id))->keyBy('id');
            $movedCod = 0;
            // Phần thu thêm của đơn đã trả trước không phải tiền hàng của kiện nào: giữ ở kiện đầu.
            if ($shipment->cod_amount > 0 && $this->orders->find($shipment->order_id)?->paymentStatus === 'cod_pending') {
                foreach ($move as $lineId => $quantity) {
                    $orderLine = $orderLines[$lineId] ?? null;
                    $movedCod += $orderLine === null || $orderLine->quantity === 0 ? 0 : intdiv($orderLine->totalAmount * $quantity, $orderLine->quantity);
                }
                $movedCod = min($movedCod, $shipment->cod_amount);
            }

            $new = Shipment::query()->create([
                'public_id' => (string) Str::ulid(), 'order_id' => $shipment->order_id, 'location_id' => $shipment->location_id,
                'carrier_code' => $shipment->carrier_code, 'service_code' => $shipment->service_code, 'cod_amount' => $movedCod,
                'currency_code' => $shipment->currency_code, 'status' => ShipmentStatus::PendingBooking,
            ]);
            foreach ($move as $lineId => $quantity) {
                $line = $lines[$lineId];
                ShipmentLine::query()->create(['shipment_id' => $new->id, 'order_line_id' => $lineId, 'variant_id' => $line->variant_id, 'quantity' => $quantity]);
                $quantity === $line->quantity ? $line->delete() : $line->update(['quantity' => $line->quantity - $quantity]);
            }
            $shipment->update(['cod_amount' => $shipment->cod_amount - $movedCod]);

            $this->recordEvent($new, ShipmentStatus::PendingBooking, "split:{$shipment->public_id}:{$new->public_id}", 'staff', __('fulfillment::texts.fulfillment_service.split_from_shipment_public_id', ['public_id' => $shipment->public_id]), []);
            $this->audit->record('fulfillment.shipment.split', 'shipment', $shipment->id, ['new_shipment' => $new->public_id, 'lines' => $move, 'cod_moved' => $movedCod, 'staff' => $staffId]);
            event(new ShipmentCreated($new->id, $new->order_id, $new->carrier_code));
            $this->syncOrder($shipment->order_id);

            return $new->id;
        }, attempts: 3);
    }

    /**
     * "Đẩy lên hãng" (ADR-046 chốt ②): đặt vận đơn ở hãng có API (`CarrierCapabilities::$autoBooking`) cho vận đơn còn chờ
     * đặt hoặc đặt lỗi (đặt lại từ đầu, đủ số lần thử). Một lệnh dùng chung cho nút trên trang đơn, thao tác hàng loạt và
     * `booking = on_create`. Đặt ở hãng luôn chạy sau commit trong job idempotent theo vận đơn; hãng lỗi quá số lần thử →
     * `booking_failed` (hàng đợi "Sự cố giao hàng").
     *
     * @param  list<int>  $shipmentIds
     * @return int số vận đơn đã đưa vào hàng đợi đặt (vận đơn đã có mã, đã huỷ hoặc của hãng nhập tay bị bỏ qua)
     */
    public function pushToCarrier(array $shipmentIds): int
    {
        $queued = 0;
        $shipments = Shipment::query()->whereIn('id', $shipmentIds)->get()->filter(fn (Shipment $shipment): bool => $shipment->status->awaitsBooking());
        foreach ($shipments as $shipment) {
            if (! ($this->registry->carrier($shipment->carrier_code)?->capabilities()->autoBooking ?? false) || $this->pushBlockers($shipment) !== []) {
                continue;
            }
            $shipment->update(['booking_attempts' => 0]);
            BookShipmentJob::dispatch($shipment->id)->afterCommit();
            $queued++;
        }

        return $queued;
    }

    /**
     * Lý do chưa được đẩy lên hãng (hook `vani.fulfillment.before_push`, EP v3 X2): vd. thiếu khối lượng, phường chưa chuẩn
     * hoá. Áp cho "Đẩy lên hãng" (nút, hàng loạt, `on_create`, plugin) và nhập mã vận đơn tay.
     *
     * @return list<string>
     */
    public function pushBlockers(Shipment|int $shipment): array
    {
        $shipment = $shipment instanceof Shipment ? $shipment : Shipment::query()->findOrFail($shipment);

        return array_values(array_filter(Hook::collect('vani.fulfillment.before_push', $this->data($shipment)), fn (mixed $message): bool => is_string($message) && $message !== ''));
    }

    /**
     * Ghi nhận mã vận đơn (nhân viên nhập với carrier thủ công, hoặc kết quả đặt tự động).
     */
    public function book(int $shipmentId, ?string $trackingNumber, ?string $serviceCode = null, ?string $labelUrl = null): void
    {
        // Ba bước (backlog L31): giữ chỗ trong transaction ngắn → gọi hãng NGOÀI transaction (không giữ khoá dòng khi hãng
        // chậm) → ghi kết quả nếu lease còn là của lần này. Lần đặt khác trong lúc lease còn hạn bị từ chối (không đặt trùng).
        $lease = (string) Str::ulid();
        $shipment = DB::transaction(function () use ($shipmentId, $lease): Shipment {
            $shipment = Shipment::query()->whereKey($shipmentId)->lockForUpdate()->firstOrFail();
            if (! $shipment->status->awaitsBooking()) {
                throw FulfillmentRejected::invalidTransition($shipment->status->value, ShipmentStatus::Created->value);
            }
            if ($this->bookingInProgress($shipment)) {
                throw FulfillmentRejected::bookingInProgress();
            }
            $shipment->update(['booking_started_at' => now(), 'booking_lease' => $lease]);

            return $shipment;
        }, attempts: 3);

        try {
            $carrier = $this->registry->carrier($shipment->carrier_code);
            $booked = null;
            if ($carrier !== null) {
                ExternalCalls::guard("carrier.createShipment:{$shipment->carrier_code}");
                $booked = $carrier->createShipment($this->data($shipment, $trackingNumber, $serviceCode));
            }

            DB::transaction(function () use ($shipmentId, $lease, $booked, $trackingNumber, $serviceCode, $labelUrl): void {
                $shipment = Shipment::query()->whereKey($shipmentId)->lockForUpdate()->firstOrFail();
                if ($shipment->booking_lease !== $lease || ! $shipment->status->awaitsBooking()) {
                    // Vận đơn vừa bị huỷ, hoặc lease hết hạn và lần khác đã đặt: không ghi đè. Đơn có thể đã tạo ở hãng.
                    Log::warning('Kết quả đặt vận đơn đến sau khi vận đơn đã đổi — kiểm tra đơn ở hãng.', [
                        'shipment' => $shipment->public_id, 'carrier' => $shipment->carrier_code, 'tracking' => $booked?->trackingNumber,
                    ]);

                    throw FulfillmentRejected::invalidTransition($shipment->status->value, ShipmentStatus::Created->value);
                }
                try {
                    $shipment->update([
                        'tracking_number' => $booked->trackingNumber ?? $trackingNumber, 'service_code' => $booked->serviceCode ?? $serviceCode,
                        'label_url' => $booked->labelUrl ?? $labelUrl, 'last_error' => null,
                        'booking_started_at' => null, 'booking_lease' => null,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    throw FulfillmentRejected::trackingTaken();
                }

                $this->apply($shipment, ShipmentStatus::Created, "booked:{$shipment->public_id}", 'system', null, [], strict: true);
            }, attempts: 3);
        } catch (Throwable $exception) {
            // Hãng lỗi, mã vận đơn trùng…: trả lease để lần sau (job thử lại, nhân viên bấm lại) đặt được ngay.
            Shipment::query()->whereKey($shipmentId)->where('booking_lease', $lease)->update(['booking_started_at' => null, 'booking_lease' => null]);

            throw $exception;
        }
    }

    /**
     * Job: đặt vận đơn qua API hãng. Lỗi quá số lần thử → booking_failed (nhân viên đặt lại hoặc chuyển thủ công).
     */
    public function bookAutomatically(int $shipmentId, int $maxAttempts): void
    {
        $shipment = Shipment::query()->find($shipmentId);
        if ($shipment === null || ! $shipment->status->awaitsBooking()) {
            return;
        }

        $shipment->increment('booking_attempts');
        try {
            $this->book($shipmentId, null);
        } catch (Throwable $exception) {
            if ($exception instanceof FulfillmentRejected && $exception->errorCode() === 'shipment.booking_in_progress') {
                // Lần đặt khác (nhân viên bấm, worker khác) đang gọi hãng: để lần đó ghi kết quả, không tính là lỗi.
                $shipment->decrement('booking_attempts');

                return;
            }
            $shipment->refresh();
            if (! $shipment->status->awaitsBooking()) {
                // Lần đẩy khác (bấm trùng, plugin) vừa đặt xong hoặc vận đơn vừa bị huỷ: không còn gì để làm.
                return;
            }
            Log::warning('Đặt vận đơn với hãng lỗi.', ['shipment' => $shipment->public_id, 'carrier' => $shipment->carrier_code, 'exception' => $exception]);
            $shipment->update(['last_error' => mb_substr($exception->getMessage(), 0, 255)]);
            if (BookingRetry::exhausted((int) $shipment->booking_attempts, $maxAttempts, $shipment->status)) {
                DB::transaction(fn () => $this->apply(Shipment::query()->whereKey($shipmentId)->lockForUpdate()->firstOrFail(), ShipmentStatus::BookingFailed, "booking_failed:{$shipment->booking_attempts}", 'system', $exception->getMessage(), [], strict: false), attempts: 3);

                return;
            }

            throw $exception;
        }
    }

    /**
     * Cập nhật trạng thái. strict = thao tác nhân viên (sai thứ tự → lỗi); webhook = bỏ qua bản trùng/cũ.
     *
     * @param  array<string, mixed>  $payload
     */
    public function updateStatus(int $shipmentId, ShipmentStatus $to, string $eventId, string $source, ?string $description = null, array $payload = [], bool $strict = false, ?DateTimeImmutable $occurredAt = null): bool
    {
        $orderId = Shipment::query()->findOrFail($shipmentId, ['order_id'])->order_id;

        return DB::transaction(function () use ($orderId, $shipmentId, $to, $eventId, $source, $description, $payload, $strict, $occurredAt): bool {
            // Xếp tuần tự các cập nhật theo đơn để đọc được trạng thái của kiện vừa commit.
            $this->transitions->lock($orderId);
            $shipment = Shipment::query()->whereKey($shipmentId)->lockForUpdate()->firstOrFail();

            return $this->apply($shipment, $to, $eventId, $source, $description, $payload, $strict, $occurredAt);
        }, attempts: 3);
    }

    public function cancel(int $shipmentId, string $reason): void
    {
        $shipment = Shipment::query()->findOrFail($shipmentId);
        if (! $shipment->status->canMoveTo(ShipmentStatus::Cancelled)) {
            throw FulfillmentRejected::invalidTransition($shipment->status->value, ShipmentStatus::Cancelled->value);
        }

        $carrier = $this->registry->carrier($shipment->carrier_code);
        if ($shipment->tracking_number !== null && $carrier?->capabilities()->cancel) {
            ExternalCalls::guard("carrier.cancel:{$shipment->carrier_code}");
            $carrier->cancel($this->data($shipment, $shipment->tracking_number, $shipment->service_code));
        }

        $this->updateStatus($shipmentId, ShipmentStatus::Cancelled, "cancelled:{$shipment->public_id}", 'staff', $reason, [], strict: true);
    }

    /**
     * Khoá các vận đơn trước khi quyết định luồng huỷ, để mã vận đơn không đổi giữa lúc kiểm tra và cập nhật cục bộ.
     */
    public function requiresCarrierCancellation(int $orderId): bool
    {
        $ids = Shipment::query()->where('order_id', $orderId)->pluck('id');

        return Shipment::query()->whereKey($ids->all())->orderBy('id')->lockForUpdate()->get()
            ->contains(fn (Shipment $shipment): bool => $shipment->status->canMoveTo(ShipmentStatus::Cancelled)
                && $shipment->tracking_number !== null
                && ($this->registry->carrier($shipment->carrier_code)?->capabilities()->cancel ?? false));
    }

    /**
     * Đơn có vận đơn đã đặt hoặc đang đặt ở hãng. Khoá các vận đơn: lần đặt bắt đầu sau đó đọc dữ liệu đơn đã commit.
     */
    public function hasBookedShipments(int $orderId): bool
    {
        return Shipment::query()->where('order_id', $orderId)->orderBy('id')->lockForUpdate()->get()
            ->contains(fn (Shipment $shipment): bool => $shipment->status !== ShipmentStatus::Cancelled
                && (! $shipment->status->awaitsBooking() || $this->bookingInProgress($shipment)));
    }

    private function bookingInProgress(Shipment $shipment): bool
    {
        return $shipment->booking_started_at !== null && $shipment->booking_started_at->getTimestamp() > now()->getTimestamp() - self::BOOKING_LEASE_SECONDS;
    }

    /** Đơn có vận đơn mà hàng vừa đổi, hoặc tổng thu hộ khác số còn phải thu khi giao. */
    public function outdated(int $orderId, bool $linesChanged): bool
    {
        $amounts = Shipment::query()->where('order_id', $orderId)->where('status', '!=', ShipmentStatus::Cancelled)->pluck('cod_amount');

        return $amounts->isNotEmpty() && ($linesChanged || (int) $amounts->sum() !== $this->orders->find($orderId)?->dueOnDelivery);
    }

    /**
     * Đơn bị huỷ → huỷ các shipment chưa rời kho. Luồng cục bộ để lỗi rollback cùng đơn.
     */
    public function cancelOpenShipments(int $orderId, string $reason, bool $atomic = false): void
    {
        $shipments = Shipment::query()->where('order_id', $orderId)->orderBy('id')->get();
        foreach ($shipments as $shipment) {
            if (! $shipment->status->canMoveTo(ShipmentStatus::Cancelled)) {
                continue;
            }
            if ($atomic) {
                $this->updateStatus($shipment->id, ShipmentStatus::Cancelled, "cancelled:{$shipment->public_id}", 'staff', "order_cancelled:{$reason}", strict: true);

                continue;
            }
            try {
                $this->cancel($shipment->id, "order_cancelled:{$reason}");
            } catch (Throwable $exception) {
                Log::warning('Huỷ vận đơn khi huỷ đơn lỗi.', ['shipment' => $shipment->public_id, 'exception' => $exception]);
                $this->updateStatus($shipment->id, ShipmentStatus::Cancelled, "cancelled:{$shipment->public_id}", 'system', "order_cancelled:{$reason}");
            }
        }
    }

    public function data(Shipment $shipment, ?string $trackingNumber = null, ?string $serviceCode = null): ShipmentData
    {
        $order = $this->orders->find($shipment->order_id);
        $lines = collect($this->orders->lines($shipment->order_id))->keyBy('id');

        return Hook::filter('vani.service.fulfillment.shipment_data', new ShipmentData(
            publicId: $shipment->public_id,
            orderNumber: $order->number ?? '',
            locationId: $shipment->location_id,
            serviceCode: $serviceCode ?? $shipment->service_code,
            items: $shipment->lines()->get()->map(fn (ShipmentLine $line): array => [
                'sku' => $lines[$line->order_line_id]->sku ?? '', 'name' => $lines[$line->order_line_id]->productName ?? '', 'quantity' => $line->quantity,
            ])->all(),
            recipient: $order->recipient ?? ['full_name' => '', 'phone' => ''],
            address: $order->shippingAddress ?? [],
            codAmount: Money::of($shipment->cod_amount, $shipment->currency_code),
            trackingNumber: $trackingNumber ?? $shipment->tracking_number,
        ), $shipment);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function apply(Shipment $shipment, ShipmentStatus $to, string $eventId, string $source, ?string $description, array $payload, bool $strict, ?DateTimeImmutable $occurredAt = null): bool
    {
        if (! $this->recordEvent($shipment, $to, $eventId, $source, $description, $payload, $occurredAt)) {
            return false; // trùng
        }

        $from = $shipment->status;
        if (! $from->canMoveTo($to)) {
            if ($strict) {
                throw FulfillmentRejected::invalidTransition($from->value, $to->value);
            }

            return false; // webhook cũ/sai thứ tự: đã lưu vết, không lùi trạng thái
        }

        $shipment->update([
            'status' => $to,
            'shipped_at' => $to->hasLeftWarehouse() && $shipment->shipped_at === null ? now() : $shipment->shipped_at,
            'delivered_at' => $to === ShipmentStatus::Delivered ? ($occurredAt ?? now()) : $shipment->delivered_at,
            'delivery_failed_at' => in_array($to, [ShipmentStatus::Returning, ShipmentStatus::Returned], true)
                ? ($shipment->delivery_failed_at ?? $occurredAt ?? now())
                : $shipment->delivery_failed_at,
            'lock_version' => $shipment->lock_version + 1,
        ]);

        if ($to->hasLeftWarehouse() && ! $from->hasLeftWarehouse()) {
            $this->commitStock($shipment);
        }

        if ($to === ShipmentStatus::Returned) {
            // Gộp theo SKU trong kho: cùng SKU có thể nằm ở nhiều dòng đơn (khác tuỳ chọn, món của set) mà reference chống trùng
            // tính theo vận đơn + SKU.
            $orderLines = collect($this->orders->lines($shipment->order_id))->keyBy('id');
            $quantities = [];
            foreach ($shipment->lines()->get() as $line) {
                foreach ($orderLines->get($line->order_line_id)?->stockQuantities($line->quantity) ?? [$line->variant_id => $line->quantity] as $variantId => $quantity) {
                    $quantities[$variantId] = ($quantities[$variantId] ?? 0) + $quantity;
                }
            }
            foreach ($quantities as $variantId => $quantity) {
                $this->returns->restock($shipment->location_id, $variantId, $quantity, 'returned_to_sender', "shipment:{$shipment->public_id}:returned");
            }
        }

        $this->syncOrder($shipment->order_id);
        if ($to === ShipmentStatus::Delivered && $shipment->cod_amount > 0) {
            $this->context->runAs(ContextScope::system('cod collected'), fn () => $this->payments
                ->collectCod($shipment->order_id, $shipment->cod_amount, "shipment:{$shipment->id}", $shipment->cod_amount));
        }
        event(new ShipmentStatusChanged($shipment->id, $shipment->order_id, $from->value, $to->value, $shipment->cod_amount, $shipment->public_id, $shipment->tracking_number, $shipment->carrier_code));

        return true;
    }

    private function syncOrder(int $orderId): void
    {
        $statuses = Shipment::query()->where('order_id', $orderId)->pluck('status')->all();
        $this->transitions->setFulfillmentStatus($orderId, FulfillmentProgress::orderStatus($statuses, $this->covered($orderId)), 'shipments_changed', 'system');
        $this->transitions->setDeliveryIssue($orderId, FulfillmentProgress::deliveryIssue($statuses, $this->returnedQuantities($orderId) !== []), 'shipments_changed', 'system');
    }

    /** Kiện rời kho → xuất đúng phần hàng giữ của kiện; hàng của kiện khác (kể cả kiện đã huỷ) vẫn giữ cho đơn. */
    private function commitStock(Shipment $shipment): void
    {
        $order = $this->orders->find($shipment->order_id);
        if ($order === null) {
            return;
        }
        $orderLines = array_column($this->orders->lines($shipment->order_id), null, 'id');
        $this->inventory->commitQuantities($order->reservationKey, $shipment->location_id, $shipment->lines()->get()->map(fn (ShipmentLine $line): ReservationLine => new ReservationLine(
            $line->variant_id, $line->quantity, OrderLineComponent::quantities($orderLines[$line->order_line_id]->components ?? []),
        ))->values()->all());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recordEvent(Shipment $shipment, ShipmentStatus $status, string $eventId, string $source, ?string $description, array $payload, ?DateTimeImmutable $occurredAt = null): bool
    {
        try {
            DB::table('shipment_events')->insert([
                'shipment_id' => $shipment->id, 'status' => $status->value, 'event_id' => $eventId, 'source' => $source,
                'description' => $description === null ? null : mb_substr($description, 0, 255),
                'payload_masked' => $payload === [] ? null : json_encode($payload, JSON_UNESCAPED_UNICODE),
                'occurred_at' => $occurredAt ?? now(), 'created_at' => now(),
            ]);

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }
}
