<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Operations;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Context;
use Modules\Extension\Persistence\Models\OperationTaskRun;
use Modules\Extension\Persistence\Models\OperationTaskState;
use Modules\Shared\Contracts\Data\OperationTask;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

/**
 * Ghi nhận lượt chạy tác vụ vận hành: lệnh chạy theo lịch hoặc gõ ở dòng lệnh (nghe CommandStarting/CommandFinished trong
 * tiến trình của lệnh) và lượt nhân viên bấm "Chạy ngay" (RunOperationTaskJob gọi `runManually`).
 *
 * Mỗi tác vụ giữ một dòng trạng thái. Lịch sử chỉ giữ lượt lỗi, lượt chạy tay và lượt của tác vụ chạy từ hằng giờ trở lên
 * — tác vụ mỗi phút không đẻ hàng nghìn dòng mỗi ngày. Ghi nhận không bao giờ làm hỏng lệnh: lỗi DB (chưa migrate…) bị bỏ qua.
 */
final class OperationRunRecorder
{
    public const string RUNNING = 'running';

    public const string SUCCEEDED = 'succeeded';

    public const string FAILED = 'failed';

    public const string SKIPPED = 'skipped';

    /** Lịch hoặc dòng lệnh trên máy chủ. */
    public const string TRIGGER_SCHEDULE = 'schedule';

    /** Nhân viên bấm "Chạy ngay" trong Admin. */
    public const string TRIGGER_MANUAL = 'manual';

    /** Tác vụ có lịch dày hơn ngưỡng này (phút) chỉ lưu lịch sử lượt lỗi và lượt chạy tay. */
    private const int HISTORY_MIN_INTERVAL = 60;

    private const int MAX_TEXT = 20_000;

    /** @var list<array{task: OperationTask, trigger: string, staff: int|null, started: CarbonImmutable, clock: float, error: string|null, log: string|null}> */
    private array $active = [];

    /** Tác vụ đang chạy tay trong tiến trình này: CommandStarting của chính lệnh đó không tính là lượt chạy theo lịch. */
    private ?string $manualKey = null;

    /** @var array{key: string, run: int|null, at: float}|null lượt vừa lỗi chưa có thông điệp: lỗi được báo ngay sau CommandFinished */
    private ?array $unexplainedFailure = null;

    public function __construct(
        private readonly OperationTaskRegistry $tasks,
        private readonly OperationSchedules $schedules,
    ) {}

    public function commandStarting(CommandStarting $event): void
    {
        $task = $this->taskOf($event->command, $event->input);
        if ($task === null || $task->key === $this->manualKey) {
            return;
        }
        // Tiến trình con do "Chạy ngay" mở (ArtisanProcess): lượt chạy tay của nhân viên, đầu ra ở file log.
        $background = Context::getHidden(ArtisanProcess::CONTEXT_KEY);
        if (is_array($background) && ($background['task'] ?? null) === $task->key) {
            Context::forgetHidden(ArtisanProcess::CONTEXT_KEY);
            if (($background['detached'] ?? false) === true && function_exists('posix_setsid')) {
                // Tách khỏi nhóm tiến trình của worker: Ctrl+C ở terminal, supervisor/Horizon dừng cả nhóm không kéo tiến trình nền theo.
                posix_setsid();
            }
            $this->begin($task, self::TRIGGER_MANUAL, isset($background['staff']) ? (int) $background['staff'] : null, (string) ($background['output'] ?? ''));

            return;
        }
        $this->begin($task, self::TRIGGER_SCHEDULE, null);
    }

    public function commandFinished(CommandFinished $event): void
    {
        $task = $this->taskOf($event->command, $event->input);
        if ($task === null || $task->key === $this->manualKey) {
            return;
        }
        $this->finish($task->key, $event->exitCode);
    }

    /**
     * Lỗi được báo trong tiến trình lệnh: gắn thông điệp vào lượt đang chạy, hoặc vào lượt vừa kết thúc lỗi — lệnh ném lỗi thì
     * CommandFinished (mã thoát ≠ 0) đến trước, Kernel báo lỗi sau.
     */
    public function exceptionReported(Throwable $exception): void
    {
        $message = self::clip($exception::class.': '.$exception->getMessage());
        $last = array_key_last($this->active);
        if ($last !== null) {
            $this->active[$last]['error'] ??= $message;

            return;
        }
        $failure = $this->unexplainedFailure;
        $this->unexplainedFailure = null;
        if ($failure === null || hrtime(true) / 1e6 - $failure['at'] > 5000) {
            return;
        }
        $this->write(function () use ($failure, $message): void {
            OperationTaskState::query()->where('task_key', $failure['key'])->whereNull('error')->update(['error' => $message]);
            if ($failure['run'] !== null) {
                OperationTaskRun::query()->whereKey($failure['run'])->whereNull('error')->update(['error' => $message]);
            }
        });
    }

    /** Tiến trình kết thúc khi lệnh còn dở (lỗi không bắt được): ghi lượt đó là lỗi. */
    public function terminating(): void
    {
        while ($this->active !== []) {
            $run = $this->active[array_key_last($this->active)];
            $this->finish($run['task']->key, 1);
        }
    }

    /**
     * Nhân viên bấm "Chạy ngay": giành lượt chờ queue xử lý. Hai người bấm cùng lúc chỉ một người giành được.
     */
    public function claimQueued(OperationTask $task, ?int $staffId): bool
    {
        OperationTaskState::query()->insertOrIgnore(['task_key' => $task->key]);
        $now = CarbonImmutable::now();

        return OperationTaskState::query()->whereKey($task->key)
            ->where(fn (Builder $query) => $query->whereNull('queued_at')->orWhere('queued_at', '<', $now->subMinutes(OperationTaskOverview::STALE_QUEUED_MINUTES)))
            ->update(['queued_at' => $now, 'queued_by' => $staffId]) === 1;
    }

    /** Lúc bắt đầu của lượt chạy tay đang chạy trong chính tiến trình này; null khi không có. */
    public function runningHereSince(OperationTask $task): ?CarbonImmutable
    {
        $process = OperationProcess::current();
        $state = OperationTaskState::query()->whereKey($task->key)->where('status', self::RUNNING)->where('trigger', self::TRIGGER_MANUAL)
            ->where('pid', $process['pid'])->where('host', $process['host'])->first();

        return $state?->started_at?->toImmutable();
    }

    /**
     * Chạy tay một tác vụ và ghi nhận kết quả kèm đầu ra của lệnh.
     *
     * @param  Closure(BufferedOutput): int  $call
     */
    public function runManually(OperationTask $task, ?int $staffId, Closure $call): int
    {
        $output = new BufferedOutput;
        $this->manualKey = $task->key;
        $this->begin($task, self::TRIGGER_MANUAL, $staffId);
        try {
            $exitCode = $call($output);
            $this->finish($task->key, $exitCode, $output->fetch());
        } catch (Throwable $exception) {
            $exitCode = 1;
            $this->finish($task->key, $exitCode, $output->fetch(), $exception::class.': '.$exception->getMessage());
        } finally {
            $this->manualKey = null;
        }

        return $exitCode;
    }

    /** Job đã mở tiến trình nền cho lượt chạy tay: tác vụ thành "đang chạy" ngay, tiến trình con ghi nhận phần còn lại. */
    public function startedInBackground(OperationTask $task): void
    {
        $this->write(fn () => OperationTaskState::query()->updateOrCreate(['task_key' => $task->key], [
            'status' => self::RUNNING, 'trigger' => self::TRIGGER_MANUAL, 'started_at' => CarbonImmutable::now(), 'finished_at' => null,
            'duration_ms' => null, 'exit_code' => null, 'error' => null, 'pid' => null, 'host' => null, 'queued_at' => null, 'queued_by' => null,
        ]));
    }

    /** Tiến trình con đã tự ghi nhận lượt chạy bắt đầu từ `$since` (chưa ghi = không khởi động được). */
    public function startedSince(OperationTask $task, CarbonImmutable $since): bool
    {
        $startedAt = OperationTaskState::query()->whereKey($task->key)->value('started_at');

        return $startedAt !== null && CarbonImmutable::parse($startedAt)->gte($since);
    }

    /**
     * Lượt chạy tay hỏng ngoài lệnh: tiến trình con không khởi động được (không thấy binary PHP…) hoặc quá giờ bị dừng —
     * ghi lỗi để trang không còn "đang chạy".
     */
    public function failedOutside(OperationTask $task, ?int $staffId, CarbonImmutable $startedAt, string $error, ?string $output): void
    {
        $now = CarbonImmutable::now();
        $duration = (int) max(0, $startedAt->diffInMilliseconds($now));
        $this->write(function () use ($task, $staffId, $startedAt, $now, $duration, $error, $output): void {
            OperationTaskState::query()->updateOrCreate(['task_key' => $task->key], [
                'status' => self::FAILED, 'trigger' => self::TRIGGER_MANUAL, 'started_at' => $startedAt, 'finished_at' => $now,
                'duration_ms' => $duration, 'exit_code' => 1, 'error' => self::clip($error), 'pid' => null, 'host' => null,
                'last_failed_at' => $now, 'queued_at' => null, 'queued_by' => null,
            ]);
            OperationTaskRun::query()->create([
                'task_key' => $task->key, 'trigger' => self::TRIGGER_MANUAL, 'staff_id' => $staffId, 'status' => self::FAILED,
                'started_at' => $startedAt, 'finished_at' => $now, 'duration_ms' => $duration, 'exit_code' => 1,
                'output' => self::clip($output), 'error' => self::clip($error),
            ]);
        });
    }

    /** Lượt chạy tay không chạy được (đang chạy theo lịch, tác vụ không còn…): bỏ trạng thái chờ, ghi lịch sử. */
    public function skipped(OperationTask $task, ?int $staffId, string $reason): void
    {
        $now = CarbonImmutable::now();
        $this->write(function () use ($task, $staffId, $reason, $now): void {
            OperationTaskState::query()->updateOrCreate(['task_key' => $task->key], ['queued_at' => null, 'queued_by' => null]);
            OperationTaskRun::query()->create([
                'task_key' => $task->key, 'trigger' => self::TRIGGER_MANUAL, 'staff_id' => $staffId, 'status' => self::SKIPPED,
                'started_at' => $now, 'finished_at' => $now, 'duration_ms' => 0, 'error' => $reason,
            ]);
        });
    }

    private function begin(OperationTask $task, string $trigger, ?int $staffId, ?string $log = null): void
    {
        $now = CarbonImmutable::now();
        $this->active[] = ['task' => $task, 'trigger' => $trigger, 'staff' => $staffId, 'started' => $now, 'clock' => hrtime(true) / 1e6, 'error' => null, 'log' => $log === '' ? null : $log];
        $values = ['status' => self::RUNNING, 'trigger' => $trigger, 'started_at' => $now, 'finished_at' => null, 'duration_ms' => null, 'exit_code' => null, 'error' => null, ...OperationProcess::current()];
        if ($trigger === self::TRIGGER_MANUAL) {
            $values += ['queued_at' => null, 'queued_by' => null];
        }
        $this->write(fn () => OperationTaskState::query()->updateOrCreate(['task_key' => $task->key], $values));
    }

    private function finish(string $key, int $exitCode, ?string $output = null, ?string $error = null): void
    {
        $index = null;
        foreach ($this->active as $position => $run) {
            if ($run['task']->key === $key) {
                $index = $position;
            }
        }
        if ($index === null) {
            return;
        }
        $run = $this->active[$index];
        array_splice($this->active, $index, 1);

        $now = CarbonImmutable::now();
        $status = $exitCode === 0 ? self::SUCCEEDED : self::FAILED;
        $error = self::clip($error ?? $run['error']);
        $output ??= $run['log'] === null ? null : self::tail($run['log']);
        $duration = (int) max(0, round(hrtime(true) / 1e6 - $run['clock']));
        $this->unexplainedFailure = $status === self::FAILED && $error === null ? ['key' => $run['task']->key, 'run' => null, 'at' => hrtime(true) / 1e6] : null;
        $this->write(function () use ($run, $now, $status, $error, $duration, $exitCode, $output): void {
            OperationTaskState::query()->updateOrCreate(['task_key' => $run['task']->key], [
                'status' => $status, 'finished_at' => $now, 'duration_ms' => $duration, 'exit_code' => $exitCode, 'error' => $error,
                $status === self::SUCCEEDED ? 'last_succeeded_at' : 'last_failed_at' => $now,
            ]);
            if (! $this->keepsHistory($run['task'], $run['trigger'], $status)) {
                return;
            }
            $saved = OperationTaskRun::query()->create([
                'task_key' => $run['task']->key, 'trigger' => $run['trigger'], 'staff_id' => $run['staff'], 'status' => $status,
                'started_at' => $run['started'], 'finished_at' => $now, 'duration_ms' => $duration, 'exit_code' => $exitCode,
                'output' => self::clip($output), 'error' => $error,
            ]);
            if ($this->unexplainedFailure !== null) {
                $this->unexplainedFailure['run'] = $saved->id;
            }
        });
    }

    private function keepsHistory(OperationTask $task, string $trigger, string $status): bool
    {
        if ($trigger === self::TRIGGER_MANUAL || $status !== self::SUCCEEDED) {
            return true;
        }
        $interval = $this->schedules->intervalMinutes($task->command);

        return $interval === null || $interval >= self::HISTORY_MIN_INTERVAL;
    }

    private function taskOf(?string $command, InputInterface $input): ?OperationTask
    {
        if ($command === null) {
            return null;
        }

        return $this->tasks->match($command, fn (string $option): bool => $input->hasParameterOption($option, true));
    }

    /** Phần cuối file log của tiến trình nền (đầu ra của lệnh tới lúc này). */
    private static function tail(string $path): ?string
    {
        $size = is_file($path) ? (int) filesize($path) : 0;
        if ($size === 0) {
            return null;
        }
        $read = min($size, self::MAX_TEXT * 4);
        $content = (string) file_get_contents($path, false, null, $size - $read, $read);

        return mb_substr(mb_scrub($content), -self::MAX_TEXT);
    }

    private static function clip(?string $text): ?string
    {
        $text = $text === null ? null : trim($text);
        if ($text === null || $text === '') {
            return null;
        }

        return mb_strlen($text) > self::MAX_TEXT ? mb_substr($text, 0, self::MAX_TEXT).'…' : $text;
    }

    private function write(Closure $write): void
    {
        try {
            $write();
        } catch (Throwable) {
            // Bảng chưa có (cài mới, migrate chưa chạy) hoặc DB lỗi: lệnh vẫn chạy, chỉ không ghi nhận.
        }
    }
}
