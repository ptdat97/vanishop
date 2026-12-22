<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

use Illuminate\Support\Facades\DB;
use Plugin\Workflow\Jobs\ProcessRun;
use Plugin\Workflow\Persistence\WorkflowRule;
use Plugin\Workflow\Persistence\WorkflowRun;

/**
 * Listener chỉ ghi lượt chạy (khoá chống trùng) rồi đẩy job — không chạy luật trong request của khách (spec §6).
 */
final class EventIntake
{
    /** Hạn dự phòng của lượt mới: job không chạy thì lịch mỗi phút nhận sau chừng này. */
    public const int FALLBACK_MINUTES = 2;

    /**
     * @param  string  $subjectKey  khoá đối tượng của sự kiện cho giới hạn "mỗi đối tượng một lần" (`order:12`, `shipment:3`…)
     * @param  string  $eventKey  dấu vân tay của lần xảy ra cho "mỗi lần xảy ra" (event phát lại cùng dữ liệu → cùng khoá)
     * @return list<int> id lượt mới
     */
    public function receive(string $trigger, RunSubject $subject, string $subjectKey, string $eventKey): array
    {
        $rules = WorkflowRule::query()->where('trigger', $trigger)->where('active', true)->orderBy('id')->get();
        $created = [];
        foreach ($rules as $rule) {
            $runId = $this->start($rule, $subject, $subjectKey, $eventKey);
            if ($runId !== null) {
                $created[] = $runId;
            }
        }

        return $created;
    }

    /**
     * Ghi một lượt của luật rồi đẩy job; khoá chống trùng đã có thì không làm gì.
     */
    public function start(WorkflowRule $rule, RunSubject $subject, string $subjectKey, string $eventKey): ?int
    {
        $key = self::dedupeKey($rule, $subject, $subjectKey, $eventKey);
        $inserted = DB::table('plg_workflow_runs')->insertOrIgnore([
            'rule_id' => $rule->id,
            'rule_version' => $rule->lock_version,
            'trigger' => $rule->trigger,
            'order_id' => $subject->orderId,
            'customer_id' => $subject->customerId,
            'shipment_id' => $subject->shipmentId,
            'subject' => $subject->data === [] ? null : json_encode($subject->data),
            'dedupe_key' => $key,
            'status' => WorkflowRun::PENDING,
            'attempts' => 0,
            'due_at' => now()->addMinutes(self::FALLBACK_MINUTES),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if ($inserted !== 1) {
            return null;
        }
        $runId = (int) DB::table('plg_workflow_runs')->where('dedupe_key', $key)->value('id');
        ProcessRun::dispatch($runId)->afterCommit();

        return $runId;
    }

    /**
     * Khoá chống trùng theo giới hạn số lần (spec §5, §6): `rule:12|order:345`, `rule:12|customer:67`. "Mỗi khách một lần"
     * với đơn không gắn khách rơi về khoá theo đối tượng.
     */
    public static function dedupeKey(WorkflowRule $rule, RunSubject $subject, string $subjectKey, string $eventKey): string
    {
        return "rule:{$rule->id}|".match ($rule->run_limit) {
            WorkflowRule::PER_CUSTOMER => $subject->customerId !== null ? "customer:{$subject->customerId}" : $subjectKey,
            WorkflowRule::PER_EVENT => 'event:'.$eventKey,
            default => $subjectKey,
        };
    }
}
