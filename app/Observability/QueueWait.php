<?php

declare(strict_types=1);

namespace App\Observability;

use Illuminate\Support\Facades\DB;
use Laravel\Horizon\WaitTimeCalculator;

/**
 * Thời gian chờ của queue theo driver đang dùng (ADR-052): `redis` lấy ước tính của Horizon; `database` (một web node)
 * lấy tuổi job sẵn sàng lâu nhất chưa worker nào nhận — worker chết hoặc chưa `queue:restart` sau deploy thì số này tăng.
 */
final class QueueWait
{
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
            'database' => $this->databaseWait(),
            default => [],
        };
    }

    /**
     * @return array<string, int>
     */
    private function databaseWait(): array
    {
        $connection = 'queue.connections.'.config('queue.default');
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
}
