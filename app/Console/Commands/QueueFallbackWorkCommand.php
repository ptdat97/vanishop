<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Observability\QueueWait;
use Illuminate\Console\Command;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\Facades\Log;
use Laravel\Horizon\Contracts\SupervisorRepository;
use Modules\Shared\Support\ResilientRedisStore;
use Throwable;

/**
 * Worker dự phòng của queue Redis (ADR-053), scheduler chạy mỗi phút khi queue chính là Redis:
 *
 * - `QUEUE_CONNECTION=failover`: Redis lỗi lúc đẩy job thì job vào bảng `jobs` (kết nối `database`) — Horizon không đọc
 *   bảng này, lệnh này xử lý.
 * - Horizon không chạy (chưa cài supervisor, chết sau deploy, môi trường không có supervisor nào): job trên Redis không ai nhận — lệnh này xử lý tạm và ghi log
 *   cảnh báo. Horizon đang tạm dừng (`horizon:pause`) là chủ ý nên không xử lý thay.
 *
 * Mỗi lượt chạy tối đa `--max-time` giây rồi thoát, `withoutOverlapping` chặn chạy chồng.
 */
final class QueueFallbackWorkCommand extends Command
{
    protected $signature = 'vani:queue:fallback-work
        {--max-time=50 : Số giây tối đa cho cả lượt}';

    protected $description = 'Xử lý job khi Horizon không chạy hoặc job rơi sang queue dự phòng';

    public function handle(QueueWait $queues, QueueManager $manager): int
    {
        $names = $this->queueNames();
        $targets = [];
        foreach ($queues->fallbackConnections() as $connection) {
            if ($this->hasJobs($manager, $connection, $names)) {
                $targets[$connection] = 'job rơi sang queue dự phòng (Redis lỗi lúc đẩy job)';
            }
        }
        $primary = $queues->connection();
        if ($queues->driver() === 'redis' && ! $this->horizonRunning() && $this->hasJobs($manager, $primary, $names)) {
            $targets[$primary] = 'Horizon không chạy';
        }
        if ($targets === []) {
            $this->line('Không có job cần xử lý thay.');

            return self::SUCCESS;
        }

        $budget = max(1, intdiv(max(1, (int) $this->option('max-time')), count($targets)));
        foreach ($targets as $connection => $reason) {
            Log::warning('Queue: worker dự phòng xử lý job.', ['connection' => $connection, 'reason' => $reason]);
            $this->line("{$connection}: {$reason}.");
            $this->call('queue:work', [
                'connection' => $connection,
                '--queue' => implode(',', $names),
                '--stop-when-empty' => true,
                '--max-time' => $budget,
                '--tries' => 3,
                '--timeout' => 80,
                '--sleep' => 1,
            ]);
        }

        return self::SUCCESS;
    }

    /**
     * Thứ tự ưu tiên queue như Horizon (`config/horizon.php`).
     *
     * @return list<string>
     */
    private function queueNames(): array
    {
        $names = config('horizon.defaults.supervisor-1.queue', ['default']);

        return array_values(array_map(strval(...), is_array($names) ? $names : [$names]));
    }

    /**
     * @param  list<string>  $names
     */
    private function hasJobs(QueueManager $manager, string $connection, array $names): bool
    {
        try {
            $queue = $manager->connection($connection);
            foreach ($names as $name) {
                if ((int) $queue->pendingSize($name) > 0) {
                    return true;
                }
            }
        } catch (Throwable $exception) {
            if (! ResilientRedisStore::isRedisFailure($exception)) {
                throw $exception;
            }
            // Redis lỗi: không đọc được queue Redis; job mới đã rơi sang queue dự phòng.
        }

        return false;
    }

    /**
     * Có supervisor của Horizon (tiến trình thật sự lấy job, đang chạy hoặc tạm dừng). Chỉ có master mà không supervisor nào
     * (môi trường không khớp `horizon.environments`) thì job vẫn không ai xử lý. Không đọc được Redis thì coi như đang
     * chạy: không có gì để xử lý thay trên Redis.
     */
    private function horizonRunning(): bool
    {
        try {
            return app(SupervisorRepository::class)->all() !== [];
        } catch (Throwable $exception) {
            if (! ResilientRedisStore::isRedisFailure($exception)) {
                throw $exception;
            }

            return true;
        }
    }
}
