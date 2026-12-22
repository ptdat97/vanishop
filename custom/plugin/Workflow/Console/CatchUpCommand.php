<?php

declare(strict_types=1);

namespace Plugin\Workflow\Console;

use Illuminate\Console\Command;
use Plugin\Workflow\Application\MissedTriggers;

final class CatchUpCommand extends Command
{
    protected $signature = 'vani:workflow:catch-up';

    protected $description = 'Tạo lượt tự động hoá cho việc trong 24 giờ qua mà luật chưa nhận được sự kiện';

    public function handle(MissedTriggers $triggers): int
    {
        $this->info("Đã tạo {$triggers->catchUp()} lượt bù.");

        return self::SUCCESS;
    }
}
