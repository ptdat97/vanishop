<?php

declare(strict_types=1);

namespace Tests\Horizon\Fixtures;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Redis;
use RuntimeException;

/** Ghi lại queue đã xử lý nó; `$broken` thì luôn lỗi. */
final class RecordedJob implements ShouldQueue
{
    use Queueable;

    public const string KEY = 'horizon-test:done';

    public function __construct(private readonly bool $broken = false) {}

    public function handle(): void
    {
        if ($this->broken) {
            throw new RuntimeException('Lỗi cố ý');
        }
        Redis::connection()->rpush(self::KEY, (string) $this->queue);
    }
}
