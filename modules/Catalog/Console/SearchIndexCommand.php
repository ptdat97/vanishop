<?php

declare(strict_types=1);

namespace Modules\Catalog\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\Catalog\Application\Search\SearchTextIndex;

/**
 * Kiểm chỉ mục tìm kiếm sản phẩm; `--repair` dựng lại khi sai (hằng ngày, và sau khi nạp bản sao lưu). Exit 1 khi còn sai.
 */
final class SearchIndexCommand extends Command
{
    protected $signature = 'vani:catalog:search-index {--repair : Dựng lại chỉ mục khi kết quả sai}';

    protected $description = 'Kiểm tra chỉ mục tìm kiếm sản phẩm (chạy lại an toàn)';

    public function handle(SearchTextIndex $index): int
    {
        $drift = $index->drift();
        if ($drift !== [] && $this->option('repair')) {
            Log::warning('catalog.search_index_rebuilt', ['probes' => $drift]);
            $index->rebuild();
            $this->info('Đã dựng lại chỉ mục tìm kiếm.');
            $drift = $index->drift();
        }
        if ($drift !== []) {
            Log::error('catalog.search_index_broken', ['probes' => $drift]);
            $this->error('Chỉ mục tìm kiếm trả thiếu sản phẩm ('.implode(', ', $drift).'). Chạy vani:catalog:search-index --repair.');

            return self::FAILURE;
        }
        $this->info('Chỉ mục tìm kiếm đúng.');

        return self::SUCCESS;
    }
}
