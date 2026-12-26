<?php

declare(strict_types=1);

namespace Plugin\SearchTerms\Console;

use Illuminate\Console\Command;
use Plugin\SearchTerms\Infrastructure\SearchTermStats;

final class PruneSearchTermsCommand extends Command
{
    protected $signature = 'vani:search-terms:prune';

    protected $description = 'Xoá thống kê từ khoá tìm kiếm cũ hơn 400 ngày (chạy lại an toàn)';

    public function handle(SearchTermStats $stats): int
    {
        $this->info("Đã xoá {$stats->prune()} dòng.");

        return self::SUCCESS;
    }
}
