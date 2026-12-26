<?php

declare(strict_types=1);

namespace Modules\Catalog\Console;

use Illuminate\Console\Command;
use Modules\Catalog\Application\Search\SearchTerms;

final class PruneSearchTermsCommand extends Command
{
    protected $signature = 'vani:catalog:prune-search-terms';

    protected $description = 'Xoá thống kê từ khoá tìm kiếm cũ hơn 400 ngày (chạy lại an toàn)';

    public function handle(SearchTerms $terms): int
    {
        $this->info("Đã xoá {$terms->prune()} dòng.");

        return self::SUCCESS;
    }
}
