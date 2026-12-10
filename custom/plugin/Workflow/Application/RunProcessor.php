<?php

declare(strict_types=1);

namespace Plugin\Workflow\Application;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Plugin\Workflow\Domain\Steps;
use Plugin\Workflow\Persistence\WorkflowRule;
use Plugin\Workflow\Persistence\WorkflowRun;
use Throwable;

/**
 * Chạy lượt (spec §6). Một lượt chỉ được một worker xử lý: job và lịch mỗi phút cùng "nhận" lượt bằng cập nhật có điều
 * kiện; lịch lấy lô bằng `FOR UPDATE SKIP LOCKED` như worker outbox.
 *
 * - `step` null → lượt mới: xét điều kiện rồi chạy từ bước đầu.
 * - `step` là bước Chờ → hết hạn chờ: **kiểm lại điều kiện** theo luật mới nhất rồi chạy bước sau đó.
 * - `step` là bước khác → thử lại / chạy lại từ bước đó (không xét lại điều kiện).
 */
final class RunProcessor
{
    public const int MAX_ATTEMPTS = 3;

    /** Lượt quá hạn hơn chừng này (plugin tắt lâu, lịch ngừng) → "Hết hạn", không gửi tin muộn. */
    public const int EXPIRE_AFTER_HOURS = 24;

    /** Lượt `running` lâu hơn (worker chết giữa chừng) → trả về hàng đợi. */
    public const int STALE_RUNNING_MINUTES = 10;

    /** Giãn cách thử lại theo lần (phút). */
    private const array BACKOFF_MINUTES = [1 => 1, 2 => 5];

    public function __construct(
        private readonly ConditionChecker $conditions,
        private readonly StepExecutor $steps,
        private readonly SubjectReaders $readers,
    ) {}

    /** Job trên hàng đợi: nhận lượt đang `pending` (không đợi hạn) rồi chạy. */
    public function processPending(int $runId): void
    {
        $claimed = WorkflowRun::query()->whereKey($runId)->where('status', WorkflowRun::PENDING)
            ->update(['status' => WorkflowRun::RUNNING, 'locked_at' => now()]);
        if ($claimed === 1) {
            $this->process(WorkflowRun::query()->findOrFail($runId));
        }
    }

    /**
     * Lịch mỗi phút: nhận các lượt đến hạn bằng `SKIP LOCKED` rồi chạy. Trả số lượt đã xử lý.
     */
    public function processDue(int $limit = 100): int
    {
        $runs = $this->claimDue($limit);
        foreach ($runs as $run) {
            $this->process($run);
        }

        return $runs->count();
    }

    /**
     * @return Collection<int, WorkflowRun>
     */
    private function claimDue(int $limit): Collection
    {
        return DB::transaction(function () use ($limit): Collection {
            $ids = WorkflowRun::query()
                ->where(fn ($query) => $query
                    ->where(fn ($due) => $due->whereIn('status', WorkflowRun::OPEN)->where('due_at', '<=', now()))
                    ->orWhere(fn ($stale) => $stale->where('status', WorkflowRun::RUNNING)->where('locked_at', '<', now()->subMinutes(self::STALE_RUNNING_MINUTES))))
                ->orderBy('due_at')->orderBy('id')
                ->limit($limit)
                ->lock('for update skip locked')
                ->pluck('id');
            if ($ids->isEmpty()) {
                return new Collection;
            }
            WorkflowRun::query()->whereIn('id', $ids)->update(['status' => WorkflowRun::RUNNING, 'locked_at' => now()]);

            return WorkflowRun::query()->whereIn('id', $ids)->orderBy('id')->get();
        }, attempts: 3);
    }

    /** Lượt đã nhận (`running`). */
    private function process(WorkflowRun $run): void
    {
        $rule = WorkflowRule::query()->find($run->rule_id);
        if ($rule === null || ! $rule->active) {
            $this->finish($run, WorkflowRun::CANCELLED, 'rule_inactive');

            return;
        }
        if ($run->due_at !== null && $run->due_at->lt(now()->subHours(self::EXPIRE_AFTER_HOURS))) {
            $this->finish($run, WorkflowRun::EXPIRED, 'overdue');

            return;
        }

        $reader = $this->readers->for(new RunSubject($run->order_id, $run->customer_id, $run->shipment_id, $run->subject ?? []));
        $start = 0;
        if ($run->step !== null) {
            $index = $rule->stepIndex($run->step);
            if ($index === null) {
                $this->finish($run, WorkflowRun::SKIPPED, 'step_removed');

                return;
            }
            $resumingWait = $rule->actions[$index]['type'] === Steps::WAIT;
            $start = $resumingWait ? $index + 1 : $index;
            if ($resumingWait && ! $this->conditionsHold($run, $rule, $reader, 'recheck')) {
                return;
            }
        } elseif (! $this->conditionsHold($run, $rule, $reader, 'conditions')) {
            return;
        }

        $actions = $rule->actions;
        for ($index = $start; $index < count($actions); $index++) {
            $step = $actions[$index];
            if ($step['type'] === Steps::WAIT) {
                $hours = (int) ($step['config']['hours'] ?? Steps::MIN_WAIT_HOURS);
                $this->log($run, $step, 'waiting', (string) $hours);
                $run->fill(['status' => WorkflowRun::WAITING, 'step' => $step['id'], 'due_at' => now()->addHours($hours), 'attempts' => 0, 'locked_at' => null])->save();

                return;
            }
            try {
                $outcome = $this->steps->run($run->id, $rule, $step, $reader);
            } catch (Throwable $exception) {
                $this->failStep($run, $step, $exception);

                return;
            }
            $this->log($run, $step, $outcome['result'], $outcome['note']);
            $run->fill(['attempts' => 0, 'last_error' => null, 'step' => $actions[$index + 1]['id'] ?? null])->save();
        }

        $this->finish($run, WorkflowRun::DONE, null);
    }

    private function conditionsHold(WorkflowRun $run, WorkflowRule $rule, SubjectReader $reader, string $kind): bool
    {
        $results = $this->conditions->check($rule->trigger, $rule->conditions, $reader);
        if (ConditionChecker::passed($results)) {
            return true;
        }
        $failed = array_values(array_filter($results, fn (array $result): bool => ! $result['passed']));
        $this->log($run, null, $kind, implode(',', array_column($failed, 'type')));
        if ($kind === 'conditions') {
            // Chưa làm gì: trả khoá chống trùng để lần sau đủ điều kiện vẫn chạy được (vd. "mỗi khách một lần" chỉ tính lần
            // đã chạy thật — khách chưa đủ chi tiêu ở đơn này, đơn sau đủ thì lên VIP).
            $run->dedupe_key = mb_substr($run->dedupe_key.'|skipped:'.$run->id, 0, 160);
        }
        $this->finish($run, WorkflowRun::SKIPPED, null);

        return false;
    }

    /**
     * @param  array{id: string, type: string, config: array<string, mixed>}  $step
     */
    private function failStep(WorkflowRun $run, array $step, Throwable $exception): void
    {
        $attempts = $run->attempts + 1;
        $error = Steps::redact($exception->getMessage() !== '' ? $exception->getMessage() : $exception::class);
        $final = $exception instanceof StepFailed || $attempts >= self::MAX_ATTEMPTS;
        $this->log($run, $step, $final ? 'failed' : 'retry', $error);
        $run->fill([
            'status' => $final ? WorkflowRun::FAILED : WorkflowRun::PENDING,
            'step' => $step['id'],
            'attempts' => $attempts,
            'last_error' => $error,
            'due_at' => $final ? null : now()->addMinutes(self::BACKOFF_MINUTES[$attempts] ?? 15),
            'locked_at' => null,
        ])->save();
    }

    private function finish(WorkflowRun $run, string $status, ?string $note): void
    {
        if ($note !== null) {
            $this->log($run, null, $status, $note);
        }
        $run->fill(['status' => $status, 'due_at' => null, 'locked_at' => null])->save();
    }

    /**
     * @param  array{id: string, type: string, config: array<string, mixed>}|null  $step
     */
    private function log(WorkflowRun $run, ?array $step, string $result, ?string $note): void
    {
        $run->log = [...($run->log ?? []), [
            'step' => $step['id'] ?? null, 'type' => $step['type'] ?? 'run', 'result' => $result, 'note' => $note, 'at' => Carbon::now()->toIso8601String(),
        ]];
    }
}
