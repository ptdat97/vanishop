<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Operations;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Persistence\Models\OperationTaskRun;
use Modules\Extension\Persistence\Models\OperationTaskState;
use Modules\Identity\Contracts\StaffNames;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Support\StoreClock;

/**
 * Dữ liệu trang Admin → Hệ thống → Tác vụ vận hành: tác vụ của Core và plugin đang bật, lịch chạy, lượt chạy gần nhất và
 * trạng thái tổng hợp (kiểu Index Management: bình thường / đang chạy / lỗi / trễ lịch).
 */
final class OperationTaskOverview
{
    /** Lượt đang chạy quá ngưỡng này (phút) coi như bị ngắt giữa chừng (tiến trình bị kill, máy khởi động lại). */
    private const int STALE_RUNNING_MINUTES = 120;

    /** Tác vụ chạy nền (không giới hạn thời gian, vd. tạo trước ảnh của thư viện lớn) được chạy lâu hơn trước khi coi là bị ngắt. */
    private const int STALE_BACKGROUND_MINUTES = 1440;

    /** Job đã mở tiến trình nền mà quá ngưỡng này (phút) tiến trình chưa tự ghi nhận: tiến trình không khởi động được. */
    private const int BACKGROUND_START_MINUTES = 2;

    /** Lượt chờ queue quá ngưỡng này (phút) thì cho bấm chạy lại (worker từng dừng, job đã mất). */
    private const int STALE_QUEUED_MINUTES = 30;

    /** Lượt chạy tay chờ quá ngưỡng này (phút) mà worker chưa nhận: trang cảnh báo chưa có worker cho queue `bulk`. */
    public const int QUEUE_WAIT_WARNING_MINUTES = 2;

    /** Lệnh chạy worker cho lượt "Chạy ngay" khi queue là `database` (RunOperationTaskJob ở queue `bulk`, timeout 600 giây). */
    public const string WORKER_COMMAND = 'php artisan queue:work --queue=bulk --timeout=620';

    /** Queue Redis (`redis`, `failover` có Redis đứng đầu): Horizon xử lý queue `bulk` (supervisor-bulk trong config/horizon.php). */
    public const string HORIZON_COMMAND = 'php artisan horizon';

    /** Lượt theo lịch được phép trễ (phút) trước khi báo trễ lịch: cron chạy lần lượt, lệnh trước có thể chậm. */
    private const int OVERDUE_GRACE_MINUTES = 10;

    public function __construct(
        private readonly OperationTaskRegistry $tasks,
        private readonly OperationSchedules $schedules,
        private readonly PluginActivation $plugins,
        private readonly StaffNames $staff,
    ) {}

    /**
     * @return array<string, OperationTask>
     */
    public function visibleTasks(): array
    {
        return array_filter($this->tasks->all(), function (OperationTask $task): bool {
            $pluginId = $this->tasks->pluginOf($task->key);

            return $pluginId === null || $this->plugins->isActive($pluginId);
        });
    }

    public function find(string $key): ?OperationTask
    {
        return $this->visibleTasks()[$key] ?? null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        $tasks = $this->visibleTasks();
        $states = OperationTaskState::query()->whereIn('task_key', array_keys($tasks))->get()->keyBy('task_key');
        $rows = [];
        foreach ($tasks as $task) {
            $rows[] = $this->row($task, $states->get($task->key));
        }
        $order = array_flip(OperationTask::GROUPS);
        usort($rows, fn (array $a, array $b): int => [$order[$a['group']], $a['label']] <=> [$order[$b['group']], $b['label']]);

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(OperationTask $task): array
    {
        $state = OperationTaskState::query()->find($task->key);
        $row = $this->row($task, $state);
        $row['last_succeeded_at'] = StoreClock::format($state?->last_succeeded_at);
        $row['last_failed_at'] = StoreClock::format($state?->last_failed_at);
        $row['error'] = $state?->error;

        return $row;
    }

    /**
     * @return array{page: LengthAwarePaginator<int, OperationTaskRun>, rows: list<array<string, mixed>>}
     */
    public function runs(OperationTask $task, int $perPage): array
    {
        $page = OperationTaskRun::query()->where('task_key', $task->key)->orderByDesc('id')->paginate($perPage)->withQueryString();
        $staffIds = array_values(array_unique(array_filter(array_map(fn (OperationTaskRun $run): ?int => $run->staff_id, $page->items()))));
        $names = $staffIds === [] ? [] : $this->staff->names($staffIds);

        return ['page' => $page, 'rows' => array_map(fn (OperationTaskRun $run): array => [
            'id' => $run->id,
            'status' => $run->status,
            'trigger' => $run->trigger,
            'staff' => $run->staff_id === null ? null : ($names[$run->staff_id] ?? '#'.$run->staff_id),
            'started_at' => StoreClock::format($run->started_at),
            'duration' => self::duration($run->duration_ms),
            'exit_code' => $run->exit_code,
            'output' => $run->output,
            'error' => $run->status === OperationRunRecorder::SKIPPED && $run->error !== null ? __($run->error) : $run->error,
        ], $page->items())];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(OperationTask $task, ?OperationTaskState $state): array
    {
        return [
            'key' => $task->key,
            'label' => __($task->label),
            'description' => __($task->description),
            'group' => $task->group,
            'command' => $task->command,
            'manual_command' => $task->manualCommand,
            'runnable' => $task->runnable,
            'run' => $task->run,
            'log' => $task->runsInBackground() ? str_replace(base_path().DIRECTORY_SEPARATOR, '', ArtisanProcess::logPath($task)) : null,
            'plugin' => $this->tasks->pluginOf($task->key),
            'schedule' => $this->scheduleLabel($task),
            'status' => $this->status($task, $state),
            'trigger' => $state?->trigger,
            'started_at' => StoreClock::format($state?->started_at),
            'duration' => self::duration($state?->duration_ms),
            'failed' => $state?->status === OperationRunRecorder::FAILED,
            'waiting_long' => $this->waitingLong($state),
        ];
    }

    /**
     * `queued` → `running` → `interrupted` → `failed` → `overdue` → `never` → `ok`.
     */
    public function status(OperationTask $task, ?OperationTaskState $state): string
    {
        if ($state?->queued_at !== null && $state->queued_at->gte(CarbonImmutable::now()->subMinutes(self::STALE_QUEUED_MINUTES))) {
            return 'queued';
        }
        if ($state?->status === OperationRunRecorder::RUNNING) {
            return $this->interrupted($task, $state) ? 'interrupted' : 'running';
        }
        if ($state?->status === OperationRunRecorder::FAILED) {
            return 'failed';
        }
        if ($state?->started_at === null) {
            return 'never';
        }
        $due = $this->schedules->lastDueBefore($task->command, CarbonImmutable::now(), self::OVERDUE_GRACE_MINUTES);

        return $due !== null && $state->started_at->lt($due->subMinute()) ? 'overdue' : 'ok';
    }

    /**
     * Lượt "đang chạy" đã chết: tiến trình ghi nhận không còn trên máy chủ này (worker bị kill vì hết giờ, tiến trình nền bị
     * dừng), tiến trình nền không khởi động được, hoặc chạy quá ngưỡng thời gian (tiến trình ở máy chủ khác, không kiểm tra được).
     */
    private function interrupted(OperationTask $task, OperationTaskState $state): bool
    {
        $started = $state->started_at;
        if ($started === null) {
            return false;
        }
        $now = CarbonImmutable::now();
        if ($state->pid !== null && ! OperationProcess::alive($state->pid, $state->host)) {
            return true;
        }
        if ($state->pid === null && $task->runsInBackground() && $started->lt($now->subMinutes(self::BACKGROUND_START_MINUTES))) {
            return true;
        }

        return $started->lt($now->subMinutes($task->runsInBackground() ? self::STALE_BACKGROUND_MINUTES : self::STALE_RUNNING_MINUTES));
    }

    /**
     * Worker xử lý lượt "Chạy ngay" theo queue đang dùng — cảnh báo khi lượt chờ quá lâu chỉ đúng lệnh cần chạy.
     *
     * @return array{horizon: bool, command: string, minutes: int}
     */
    public function worker(): array
    {
        $horizon = self::queueDriver() === 'redis';

        return ['horizon' => $horizon, 'command' => $horizon ? self::HORIZON_COMMAND : self::WORKER_COMMAND, 'minutes' => self::QUEUE_WAIT_WARNING_MINUTES];
    }

    /** Driver của queue mặc định; `failover` lấy kết nối đứng đầu (nơi job vào khi không có sự cố). */
    private static function queueDriver(): string
    {
        $connection = (array) config('queue.connections.'.config('queue.default'));
        if (($connection['driver'] ?? null) === 'failover') {
            $connection = (array) config('queue.connections.'.($connection['connections'][0] ?? ''));
        }

        return (string) ($connection['driver'] ?? '');
    }

    /** Đang chờ queue (chưa treo) quá ngưỡng cảnh báo: worker queue `bulk` không chạy. */
    private function waitingLong(?OperationTaskState $state): bool
    {
        $queuedAt = $state?->queued_at;
        $now = CarbonImmutable::now();

        return $queuedAt !== null
            && $queuedAt->lt($now->subMinutes(self::QUEUE_WAIT_WARNING_MINUTES))
            && $queuedAt->gte($now->subMinutes(self::STALE_QUEUED_MINUTES));
    }

    private function scheduleLabel(OperationTask $task): string
    {
        $schedule = $this->schedules->describe($task->command);
        if ($schedule === null) {
            return __('extension::texts.operations.schedule.manual');
        }

        return __('extension::texts.operations.schedule.'.$schedule['kind'], ['value' => (string) $schedule['value']]);
    }

    private static function duration(?int $milliseconds): ?string
    {
        return match (true) {
            $milliseconds === null => null,
            $milliseconds < 1000 => __('extension::texts.operations.duration.ms', ['value' => $milliseconds]),
            $milliseconds < 60_000 => __('extension::texts.operations.duration.seconds', ['value' => round($milliseconds / 1000, 1)]),
            default => __('extension::texts.operations.duration.minutes', ['minutes' => intdiv($milliseconds, 60_000), 'seconds' => intdiv($milliseconds % 60_000, 1000)]),
        };
    }
}
