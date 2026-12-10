<?php

declare(strict_types=1);

namespace Plugin\Workflow\Console;

use Illuminate\Console\Command;
use Plugin\Workflow\Application\RunProcessor;

final class RunDueCommand extends Command
{
    protected $signature = 'vani:workflow:run-due {--limit=100}';

    protected $description = 'Chạy lượt tự động hoá đến hạn (hết hạn chờ, thử lại, job bị mất)';

    public function handle(RunProcessor $processor): int
    {
        $count = $processor->processDue((int) $this->option('limit'));
        $this->info("Processed {$count} run(s).");

        return self::SUCCESS;
    }
}
