<?php

declare(strict_types=1);

namespace App\Observability;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Laravel\Horizon\WaitTimeCalculator;

/**
 * Thời gian chờ của queue theo driver đang dùng (ADR-052): `redis` lấy ước tính của Horizon; `database` (một web node)
 * lấy tuổi job sẵn sàng lâu nhất chưa worker nào nhận — worker chết hoặc chưa `queue:restart` sau deploy thì số này tăng.
 */
final class QueueWait
{
    private const int WORKER_TIMEOUT = 80;

    private const int BULK_WORKER_TIMEOUT = 620;

    private const int TIMEOUT_GRACE = 30;

    /** @return list<string> */
    public function names(): array
    {
        $groups = array_column((array) config('horizon.defaults'), 'queue');
        $names = array_merge(...array_map(Arr::wrap(...), $groups));

        return array_values(array_unique($names ?: ['default']));
    }

    public function driver(): string
    {
        return (string) config('queue.connections.'.config('queue.default').'.driver');
    }

    /**
     * @return array<string, int> queue => giây chờ; driver không đo được (sync…) trả mảng rỗng
     */
    public function seconds(): array
    {
        return match ($this->driver()) {
            'redis' => class_exists(WaitTimeCalculator::class)
                ? array_map(fn (mixed $seconds): int => (int) $seconds, app(WaitTimeCalculator::class)->calculate())
                : [],
            'database' => $this->databaseWait((string) config('queue.default')),
            default => [],
        };
    }

    /**
     * @return array<string, int> queue => giây chờ của job sẵn sàng lâu nhất trên kết nối `database` `$name`
     */
    public function databaseWait(string $name): array
    {
        $connection = "queue.connections.{$name}";
        $now = now()->getTimestamp();

        return DB::connection(config("{$connection}.connection"))
            ->table((string) config("{$connection}.table", 'jobs'))
            ->whereNull('reserved_at')
            ->where('available_at', '<=', $now)
            ->groupBy('queue')
            ->selectRaw('queue, MIN(available_at) AS oldest')
            ->pluck('oldest', 'queue')
            ->map(fn (mixed $oldest): int => $now - (int) $oldest)
            ->all();
    }

    /** @return array<string, int> queue => tuổi lớn nhất của job được giữ quá hạn, tính bằng giây */
    public function overdueReservations(int $minimumAge): array
    {
        if ($this->driver() !== 'database') {
            return [];
        }

        $connection = 'queue.connections.'.config('queue.default');
        $now = now()->getTimestamp();
        $jobs = DB::connection(config("{$connection}.connection"))
            ->table((string) config("{$connection}.table", 'jobs'))
            ->select('id', 'queue', 'reserved_at', 'payload->timeout as job_timeout')
            ->where('reserved_at', '<', $now - $minimumAge)
            ->lazyById();

        $overdue = [];
        foreach ($jobs as $job) {
            $workerTimeout = $job->queue === 'bulk' ? self::BULK_WORKER_TIMEOUT : self::WORKER_TIMEOUT;
            $jobTimeout = is_numeric($job->job_timeout) ? (int) $job->job_timeout : $workerTimeout;
            $age = $now - (int) $job->reserved_at;
            if ($age > max($minimumAge, $jobTimeout + self::TIMEOUT_GRACE)) {
                $overdue[$job->queue] = max($age, $overdue[$job->queue] ?? 0);
            }
        }

        return $overdue;
    }
}
