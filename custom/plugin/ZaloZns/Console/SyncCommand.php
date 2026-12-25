<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Console;

use Illuminate\Console\Command;
use Plugin\ZaloZns\Messaging\AccountSync;

/** Hằng ngày: đồng bộ mẫu tin, hạn mức và giữ token còn hiệu lực. */
final class SyncCommand extends Command
{
    protected $signature = 'vani:zalo-zns:sync';

    protected $description = 'Đồng bộ mẫu tin và hạn mức gửi từ Zalo';

    public function handle(AccountSync $sync): int
    {
        $count = $sync->run();
        if ($count === null) {
            $this->warn('Chưa kết nối Zalo hoặc Zalo không trả lời.');

            return self::SUCCESS;
        }
        $this->info("Đã đồng bộ {$count} mẫu tin.");

        return self::SUCCESS;
    }
}
