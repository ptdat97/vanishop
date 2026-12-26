<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Plugin\ZaloZns\Messaging\AccountSync;

/** Đồng bộ mẫu tin ở nền: Zalo trả chi tiết từng mẫu một nên có thể lâu. */
final class SyncAccount implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public int $uniqueFor = 300;

    public function __construct()
    {
        $this->onQueue('bulk');
    }

    public function handle(AccountSync $sync): void
    {
        $sync->run();
    }
}
