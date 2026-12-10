<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

use Illuminate\Support\Facades\DB;
use Modules\Customer\Events\CustomerAnonymized;
use Modules\Customer\Events\CustomerMerged;
use Modules\Customer\Events\CustomerRegistered;
use Modules\Fulfillment\Events\ShipmentStatusChanged;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Events\OrderCancelled;
use Modules\Ordering\Events\OrderCompleted;
use Modules\Ordering\Events\OrderConfirmed;
use Modules\Ordering\Events\OrderDelivered;
use Modules\Ordering\Events\OrderPlaced;
use Modules\Payment\Events\PaymentCaptured;
use Modules\Returns\Events\ReturnRequested;
use Modules\Returns\Events\ReturnResolved;
use Plugin\Workflow\Domain\Triggers;
use Plugin\Workflow\Persistence\WorkflowRun;

/**
 * Nối event Core (sau commit) vào luật: mỗi event → sự kiện của plugin + đối tượng (chỉ id). Khách của đơn đọc lại qua
 * `OrderReader`.
 */
final class EventListeners
{
    /** @var array<class-string, string> */
    public const array TRIGGERS = [
        OrderPlaced::class => Triggers::ORDER_PLACED,
        OrderConfirmed::class => Triggers::ORDER_CONFIRMED,
        PaymentCaptured::class => Triggers::PAYMENT_CAPTURED,
        OrderDelivered::class => Triggers::ORDER_DELIVERED,
        ShipmentStatusChanged::class => Triggers::SHIPMENT_STATUS_CHANGED,
        OrderCompleted::class => Triggers::ORDER_COMPLETED,
        OrderCancelled::class => Triggers::ORDER_CANCELLED,
        CustomerRegistered::class => Triggers::CUSTOMER_REGISTERED,
        ReturnRequested::class => Triggers::RETURN_REQUESTED,
        ReturnResolved::class => Triggers::RETURN_RESOLVED,
    ];

    public function __construct(private readonly EventIntake $intake, private readonly OrderReader $orders) {}

    public function handle(object $event): void
    {
        $trigger = self::TRIGGERS[$event::class] ?? null;
        if ($trigger === null) {
            return;
        }
        $eventKey = sha1($event::class.'|'.json_encode(get_object_vars($event)));

        if ($event instanceof CustomerRegistered) {
            $this->intake->receive($trigger, new RunSubject(customerId: $event->customerId), "customer:{$event->customerId}", $eventKey);

            return;
        }

        /** @var OrderPlaced|OrderConfirmed|PaymentCaptured|OrderDelivered|ShipmentStatusChanged|OrderCompleted|OrderCancelled|ReturnRequested|ReturnResolved $event */
        $order = $this->orders->find($event->orderId);
        if ($order === null) {
            return;
        }
        [$subjectKey, $shipmentId, $data] = match (true) {
            // Trạng thái nằm trong khoá: luật "vận đơn hoàn về" không bị chặn vì lần đổi trạng thái trước đã dùng khoá.
            $event instanceof ShipmentStatusChanged => ["shipment:{$event->shipmentId}|to:{$event->to}", $event->shipmentId, ['shipment_to' => $event->to]],
            $event instanceof OrderCancelled => ["order:{$order->id}", null, ['reason' => mb_substr($event->reason, 0, 190)]],
            $event instanceof ReturnRequested, $event instanceof ReturnResolved => ["return:{$event->returnId}", null, ['return_id' => $event->returnId]],
            default => ["order:{$order->id}", null, []],
        };
        $this->intake->receive($trigger, new RunSubject($order->id, $order->customerId, $shipmentId, $data), $subjectKey, $eventKey);
    }

    /** Ẩn danh khách: huỷ lượt đang chờ của khách (spec §6). */
    public function anonymized(CustomerAnonymized $event): void
    {
        WorkflowRun::query()->where('customer_id', $event->customerId)->whereIn('status', WorkflowRun::OPEN)
            ->update(['status' => WorkflowRun::CANCELLED, 'due_at' => null, 'updated_at' => now()]);
    }

    /**
     * Gộp hồ sơ: chuyển lượt chạy và khoá "mỗi khách một lần" sang hồ sơ được giữ. Hồ sơ giữ đã có khoá của cùng luật thì
     * giữ khoá cũ (đã chạy cho hồ sơ giữ) — không bao giờ mở thêm lượt.
     */
    public function merged(CustomerMerged $event): void
    {
        DB::transaction(function () use ($event): void {
            $suffix = "|customer:{$event->sourceId}";
            $runs = WorkflowRun::query()->where('customer_id', $event->sourceId)->lockForUpdate()->get(['id', 'dedupe_key']);
            foreach ($runs as $run) {
                $values = ['customer_id' => $event->targetId, 'updated_at' => now()];
                if (str_ends_with($run->dedupe_key, $suffix)) {
                    $target = substr($run->dedupe_key, 0, -strlen($suffix))."|customer:{$event->targetId}";
                    if (! WorkflowRun::query()->where('dedupe_key', $target)->exists()) {
                        $values['dedupe_key'] = $target;
                    }
                }
                WorkflowRun::query()->whereKey($run->id)->update($values);
            }
        });
    }
}
