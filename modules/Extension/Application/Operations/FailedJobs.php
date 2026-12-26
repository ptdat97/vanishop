<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Operations;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Shared\Support\StoreClock;
use stdClass;

/**
 * Việc chạy nền đã hết lần thử (bảng `failed_jobs`), dùng chung cho queue `database` và Redis: xem lỗi, chạy lại, bỏ khỏi
 * danh sách. Job khai `$tries = 1` không chạy lại được từ đây: nó có thể đã ghi một phần (vd. lô cộng tồn), chạy lại
 * là ghi trùng; nhân viên làm lại ở màn hình đã tạo ra nó.
 */
final class FailedJobs
{
    private const int ERROR_LENGTH = 500;

    public function __construct(private readonly FailedJobProviderInterface $failer, private readonly AuditLogger $audit) {}

    /**
     * @return array{page: LengthAwarePaginator<int, stdClass>, rows: list<array{id: string, name: string, class: string, queue: string, error: string, failed_at: ?string, retryable: bool}>}
     */
    public function page(int $perPage): array
    {
        $page = $this->table()->select(['uuid', 'queue', 'payload', 'failed_at'])->selectRaw('substr(exception, 1, 4000) as exception')
            ->orderByDesc('id')->paginate($perPage)->withQueryString();

        return ['page' => $page, 'rows' => array_values(array_map(function (stdClass $job): array {
            $payload = self::payload((string) $job->payload);
            $class = (string) ($payload['displayName'] ?? '');

            return [
                'id' => (string) $job->uuid, 'name' => Str::headline(class_basename($class)), 'class' => $class, 'queue' => (string) $job->queue,
                'error' => Str::limit(Str::before((string) $job->exception, "\n"), self::ERROR_LENGTH),
                'failed_at' => StoreClock::format((string) $job->failed_at), 'retryable' => self::retryable($payload),
            ];
        }, $page->items()))];
    }

    /**
     * Đẩy lại vào hàng đợi. Khoá theo từng job: hai người cùng bấm thì chỉ một lượt được đẩy.
     *
     * @param  list<string>  $ids
     * @return int số việc đã xếp hàng chạy lại
     */
    public function retry(array $ids): int
    {
        $retried = [];
        foreach ($ids as $id) {
            $lock = Cache::lock("vani:failed-job:{$id}", 30);
            if (! $lock->get()) {
                continue;
            }
            try {
                $job = $this->failer->find($id);
                if ($job === null || ! self::retryable(self::payload((string) $job->payload))) {
                    continue;
                }
                Artisan::call('queue:retry', ['id' => [$id]]);
                $retried[] = $id;
            } finally {
                $lock->release();
            }
        }
        if ($retried !== []) {
            $this->audit->record('operations.failed_jobs_retried', 'failed_job', null, ['ids' => $retried]);
        }

        return count($retried);
    }

    /**
     * @param  list<string>  $ids
     */
    public function dismiss(array $ids): int
    {
        $names = [];
        foreach ($ids as $id) {
            $job = $this->failer->find($id);
            if ($job !== null && $this->failer->forget($id)) {
                $names[$id] = (string) (self::payload((string) $job->payload)['displayName'] ?? '');
            }
        }
        if ($names !== []) {
            $this->audit->record('operations.failed_jobs_dismissed', 'failed_job', null, ['jobs' => $names]);
        }

        return count($names);
    }

    private function table(): Builder
    {
        return DB::connection(config('queue.failed.database'))->table((string) config('queue.failed.table'));
    }

    /**
     * @return array<string, mixed>
     */
    private static function payload(string $payload): array
    {
        $decoded = json_decode($payload, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function retryable(array $payload): bool
    {
        return $payload !== [] && ($payload['maxTries'] ?? null) !== 1;
    }
}
