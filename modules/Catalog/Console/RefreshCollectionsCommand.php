<?php

declare(strict_types=1);

namespace Modules\Catalog\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Collections\CollectionRules;
use Modules\Catalog\Application\Search\ProductListingProjector;
use Modules\Catalog\Persistence\Models\ProductCollection;

/**
 * Tính lại thành viên bộ sưu tập tự động phụ thuộc thời gian ("sản phẩm mới trong N ngày" — sản phẩm tự rời bộ sưu tập
 * khi quá hạn, không có sự kiện nào báo). Chạy hằng ngày; `--all` tính lại mọi bộ sưu tập tự động (sau khi khôi phục dữ
 * liệu hoặc đổi logic điều kiện). Chạy lại an toàn.
 */
final class RefreshCollectionsCommand extends Command
{
    protected $signature = 'vani:catalog:refresh-collections {--all : Tính lại mọi bộ sưu tập tự động}';

    protected $description = 'Tính lại thành viên bộ sưu tập tự động theo thời gian (chạy lại an toàn)';

    public function handle(CollectionRules $rules, ProductListingProjector $listing): int
    {
        $all = (bool) $this->option('all');
        $count = 0;
        foreach (ProductCollection::query()->whereNotNull('rules')->orderBy('id')->get() as $collection) {
            if (! $all && ! CollectionRules::usesTime($collection->rules ?? [])) {
                continue;
            }
            $touched = DB::transaction(fn (): array => $rules->refresh($collection));
            $listing->projectLater($touched); // facet `collection` của sản phẩm vào/ra
            $count++;
        }
        $this->info("Đã tính lại {$count} bộ sưu tập tự động.");

        return self::SUCCESS;
    }
}
