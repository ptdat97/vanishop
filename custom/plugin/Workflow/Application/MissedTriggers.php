<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Modules\Customer\Contracts\CustomerDirectory;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\OrderReader;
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
    ) {}

    /**
     * @return int số lượt vừa tạo
     */
    public function catchUp(): int
    {
        $from = CarbonImmutable::now()->subHours(RunProcessor::EXPIRE_AFTER_HOURS);
        $to = CarbonImmutable::now()->subMinutes(self::GRACE_MINUTES);
        $rules = WorkflowRule::query()->where('active', true)->where('run_limit', '!=', WorkflowRule::PER_EVENT)->where('updated_at', '<', $to)->orderBy('id')->get();

        $created = $this->registrations($rules->where('trigger', Triggers::CUSTOMER_REGISTERED), $from, $to)
            + $this->orders($rules->whereIn('trigger', self::ORDER_TRIGGERS), $from, $to);
        if ($created > 0) {
            Log::warning('Luật tự động hoá bị lỡ sự kiện, đã tạo lượt bù.', ['runs' => $created]);
        }

        return $created;
    }

    /**
     * @param  Collection<int, WorkflowRule>  $rules
     */
    private function registrations(Collection $rules, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $created = 0;
        $afterId = 0;
        while ($rules->isNotEmpty() && ($page = $this->customers->registeredBetween($from, $to, $afterId, self::CHUNK)) !== []) {
            $occurrences = [];
            foreach ($page as $row) {
                $afterId = $row['customer_id'];
                $occurrences[] = new Occurrence(Triggers::CUSTOMER_REGISTERED, new RunSubject(customerId: $afterId), "customer:{$afterId}", CarbonImmutable::parse($row['registered_at']));
            }
            $created += $this->createMissing($rules, $occurrences);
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
        )->get(['rule_id', 'trigger', 'order_id', 'customer_id', 'subject']);
        foreach ($runs as $run) {
            $received[Occurrence::identity($run->rule_id, $run->trigger, new RunSubject($run->order_id, $run->customer_id, data: $run->subject ?? []))] = true;
        }

        $created = 0;
        foreach ($occurrences as $occurrence) {
            foreach ($rules->where('trigger', $occurrence->trigger) as $rule) {
                if ($rule->updated_at === null || $occurrence->at->lte($rule->updated_at) || isset($received[Occurrence::identity($rule->id, $occurrence->trigger, $occurrence->subject)])) {
                    continue;
                }
                $created += $this->intake->start($rule, $occurrence->subject, $occurrence->subjectKey, '') === null ? 0 : 1;
            }
        }

        return $created;
    }
}
