<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Modules\Customer\Contracts\CustomerDirectory;
use Modules\Fulfillment\Contracts\ShipmentReader;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Payment\Contracts\Payments;
use Modules\Returns\Contracts\ReturnStatistics;
use Plugin\Workflow\Domain\Triggers;
use Plugin\Workflow\Persistence\WorkflowRule;
use Plugin\Workflow\Persistence\WorkflowRun;

/**
 * Tạo lượt cho việc vừa xảy ra mà luật chưa nhận được sự kiện (R40, L128). Chỉ bù việc xảy ra sau lần bật hoặc sửa luật gần
 * nhất (`updated_at` của luật chỉ đổi ở hai việc đó) và chưa quá hạn chạy của một lượt. Luật "mỗi lần xảy ra" không bù: khoá
 * của nó là dấu vân tay event, không dựng lại được.
 */
final readonly class MissedTriggers
{
    /** Listener của việc vừa commit có thể còn đang chạy. */
    private const int GRACE_MINUTES = 10;

    private const int CHUNK = 200;

    /** Sự kiện => mốc của đơn trong `OrderReader::milestones`. */
    private const array ORDER_MILESTONES = [
        Triggers::ORDER_CONFIRMED => 'confirmed',
        Triggers::ORDER_DELIVERED => 'delivered',
        Triggers::ORDER_COMPLETED => 'completed',
        Triggers::ORDER_CANCELLED => 'cancelled',
    ];

    /** Sự kiện về đơn có đủ dữ liệu để bù. */
    private const array ORDER_TRIGGERS = [Triggers::ORDER_PLACED, Triggers::ORDER_CONFIRMED, Triggers::ORDER_DELIVERED, Triggers::ORDER_COMPLETED, Triggers::ORDER_CANCELLED, Triggers::RETURN_RESOLVED];

    public function __construct(
        private EventIntake $intake,
        private OrderReader $orders,
        private ReturnStatistics $returns,
        private CustomerDirectory $customers,
        private Payments $payments,
        private ShipmentReader $shipments,
    ) {}

    /**
     * @return int số lượt vừa tạo
     */
    public function catchUp(): int
    {
        $from = CarbonImmutable::now()->subHours(RunProcessor::EXPIRE_AFTER_HOURS);
        $to = CarbonImmutable::now()->subMinutes(self::GRACE_MINUTES);
        $rules = WorkflowRule::query()->where('active', true)->where('run_limit', '!=', WorkflowRule::PER_EVENT)->where('updated_at', '<', $to)->orderBy('id')->get();

        $created = $this->fromSource($rules->where('trigger', Triggers::CUSTOMER_REGISTERED), 'customer_id',
            fn (int $afterId): array => $this->customers->registeredBetween($from, $to, $afterId, self::CHUNK),
            fn (array $row): Occurrence => new Occurrence(Triggers::CUSTOMER_REGISTERED, new RunSubject(customerId: $row['customer_id']), "customer:{$row['customer_id']}", CarbonImmutable::parse($row['registered_at'])))
            + $this->fromSource($rules->where('trigger', Triggers::PAYMENT_CAPTURED), 'payment_id',
                fn (int $afterId): array => $this->payments->capturedBetween($from, $to, $afterId, self::CHUNK),
                fn (array $row): Occurrence => new Occurrence(Triggers::PAYMENT_CAPTURED, new RunSubject($row['order_id']), "order:{$row['order_id']}", CarbonImmutable::parse($row['captured_at'])))
            + $this->fromSource($rules->where('trigger', Triggers::SHIPMENT_STATUS_CHANGED), 'event_id',
                fn (int $afterId): array => $this->shipments->statusChangesBetween($from, $to, $afterId, self::CHUNK),
                fn (array $row): Occurrence => new Occurrence(Triggers::SHIPMENT_STATUS_CHANGED, new RunSubject($row['order_id'], shipmentId: $row['shipment_id'], data: ['shipment_to' => $row['to']]), "shipment:{$row['shipment_id']}|to:{$row['to']}", CarbonImmutable::parse($row['at'])))
            + $this->fromSource($rules->where('trigger', Triggers::RETURN_REQUESTED), 'return_id',
                fn (int $afterId): array => $this->returns->requestedBetween($from, $to, $afterId, self::CHUNK),
                fn (array $row): Occurrence => new Occurrence(Triggers::RETURN_REQUESTED, new RunSubject($row['order_id'], data: ['return_id' => $row['return_id']]), "return:{$row['return_id']}", CarbonImmutable::parse($row['requested_at'])))
            + $this->orders($rules->whereIn('trigger', self::ORDER_TRIGGERS), $from, $to);
        if ($created > 0) {
            Log::warning('Luật tự động hoá bị lỡ sự kiện, đã tạo lượt bù.', ['runs' => $created]);
        }

        return $created;
    }

    /**
     * Đọc lần lượt từng lô của một nguồn trong Core. Khách của đơn để trống, chỉ đọc khi thật sự phải tạo lượt.
     *
     * @template TRow of array<string, mixed>
     *
     * @param  Collection<int, WorkflowRule>  $rules
     * @param  string  $cursor  cột id của nguồn, truyền lại làm `afterId`
     * @param  Closure(int): list<TRow>  $read
     * @param  Closure(TRow): Occurrence  $occurrence
     */
    private function fromSource(Collection $rules, string $cursor, Closure $read, Closure $occurrence): int
    {
        $created = 0;
        $afterId = 0;
        while ($rules->isNotEmpty() && ($page = $read($afterId)) !== []) {
            $afterId = (int) $page[array_key_last($page)][$cursor];
            $created += $this->createMissing($rules, array_map($occurrence, $page));
        }

        return $created;
    }

    /**
     * @param  Collection<int, WorkflowRule>  $rules
     */
    private function orders(Collection $rules, CarbonImmutable $from, CarbonImmutable $to): int
    {
        if ($rules->isEmpty()) {
            return 0;
        }
        $created = 0;
        [$since, $afterId, $started] = [$from, null, CarbonImmutable::now()];
        do {
            $page = $this->orders->changedSince($since, $afterId, self::CHUNK);
            $occurrences = array_filter($this->occurrences($page), fn (Occurrence $occurrence): bool => $occurrence->at->gte($from) && $occurrence->at->lt($to));
            $created += $this->createMissing($rules, $occurrences);
            if ($page !== []) {
                $last = $page[array_key_last($page)];
                $since = CarbonImmutable::parse((string) $last->updatedAt)->setTimezone((string) config('app.timezone')); // cột lưu theo giờ ứng dụng
                $afterId = $last->id;
            }
        } while (count($page) === self::CHUNK && $since->lte($started));

        return $created;
    }

    /**
     * @param  list<OrderData>  $orders
     * @return list<Occurrence>
     */
    private function occurrences(array $orders): array
    {
        $ids = array_map(fn (OrderData $order): int => $order->id, $orders);
        $milestones = $this->orders->milestones($ids);
        $returns = $this->returns->resolvedByOrders($ids);
        $occurrences = [];
        foreach ($orders as $order) {
            $key = "order:{$order->id}";
            if ($order->placedAt !== null) {
                $occurrences[] = new Occurrence(Triggers::ORDER_PLACED, new RunSubject($order->id, $order->customerId), $key, CarbonImmutable::parse($order->placedAt));
            }
            foreach (self::ORDER_MILESTONES as $trigger => $milestone) {
                $reached = $milestones[$order->id][$milestone] ?? null;
                if ($reached !== null) {
                    $data = $trigger === Triggers::ORDER_CANCELLED ? ['reason' => mb_substr($reached['reason'], 0, 190)] : [];
                    $occurrences[] = new Occurrence($trigger, new RunSubject($order->id, $order->customerId, data: $data), $key, CarbonImmutable::parse($reached['at']));
                }
            }
            foreach ($returns[$order->id] ?? [] as $return) {
                if ($return['resolved_at'] !== null) {
                    $occurrences[] = new Occurrence(Triggers::RETURN_RESOLVED, new RunSubject($order->id, $order->customerId, data: ['return_id' => $return['return_id']]),
                        "return:{$return['return_id']}", CarbonImmutable::parse($return['resolved_at']));
                }
            }
        }

        return $occurrences;
    }

    /**
     * Khoá chống trùng chưa đủ để biết đã nhận sự kiện: lượt không khớp điều kiện trả khoá, và gộp hồ sơ đổi khách của đơn.
     * Nên đối chiếu thêm lượt của chính đối tượng đó.
     *
     * @param  Collection<int, WorkflowRule>  $rules
     * @param  array<int, Occurrence>  $occurrences
     */
    private function createMissing(Collection $rules, array $occurrences): int
    {
        if ($occurrences === []) {
            return 0;
        }
        $received = [];
        $runs = WorkflowRun::query()->whereIn('rule_id', $rules->modelKeys())->where(fn (Builder $query): Builder => $query
            ->whereIn('order_id', array_values(array_unique(array_filter(array_map(fn (Occurrence $occurrence): ?int => $occurrence->subject->orderId, $occurrences)))))
            ->orWhereIn('customer_id', array_values(array_unique(array_filter(array_map(fn (Occurrence $occurrence): ?int => $occurrence->subject->orderId === null ? $occurrence->subject->customerId : null, $occurrences)))))
        )->get(['rule_id', 'trigger', 'order_id', 'customer_id', 'shipment_id', 'subject']);
        foreach ($runs as $run) {
            $received[Occurrence::identity($run->rule_id, $run->trigger, new RunSubject($run->order_id, $run->customer_id, $run->shipment_id, data: $run->subject ?? []))] = true;
        }

        $created = 0;
        foreach ($occurrences as $occurrence) {
            foreach ($rules->where('trigger', $occurrence->trigger) as $rule) {
                if ($rule->updated_at === null || $occurrence->at->lte($rule->updated_at) || isset($received[Occurrence::identity($rule->id, $occurrence->trigger, $occurrence->subject)])) {
                    continue;
                }
                $subject = $this->withCustomer($occurrence->subject);
                $created += $subject === null || $this->intake->start($rule, $subject, $occurrence->subjectKey, '') === null ? 0 : 1;
            }
        }

        return $created;
    }

    /** Khách của đơn đọc lại qua `OrderReader`, như listener; đơn không còn thì null. */
    private function withCustomer(RunSubject $subject): ?RunSubject
    {
        if ($subject->orderId === null || $subject->customerId !== null) {
            return $subject;
        }
        $order = $this->orders->find($subject->orderId);

        return $order === null ? null : new RunSubject($order->id, $order->customerId, $subject->shipmentId, $subject->data);
    }
}
