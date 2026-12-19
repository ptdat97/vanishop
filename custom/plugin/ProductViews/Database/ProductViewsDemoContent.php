<?php

declare(strict_types=1);

namespace Plugin\ProductViews\Database;

use Illuminate\Support\Facades\DB;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;
use Plugin\ProductViews\Infrastructure\ViewCounter;

/** Lượt xem 30 ngày qua của sản phẩm demo: cuối tuần đông hơn, mẫu đứng trước được xem nhiều hơn. */
final class ProductViewsDemoContent implements DemoContent
{
    public function seed(DemoStore $store): void
    {
        $productIds = $store->productIds();
        if (DB::table(ViewCounter::TABLE)->whereIn('product_id', $productIds)->exists()) {
            return;
        }
        $rows = [];
        foreach ($productIds as $index => $productId) {
            for ($day = 1; $day <= 30; $day++) {
                $hour = now()->utc()->subDays($day)->startOfDay()->addHours(3 + ($index + $day) % 12);
                $rows[] = ['product_id' => $productId, 'hour' => $hour->toDateTimeString(), 'views' => (6 + ($productId * 7 + $day * 3) % 25 + intdiv(60, $index + 2)) * ($hour->isWeekend() ? 2 : 1)];
            }
        }
        foreach (array_chunk($rows, 300) as $chunk) {
            DB::table(ViewCounter::TABLE)->insertOrIgnore($chunk);
        }
    }

    public function links(): array
    {
        return [];
    }

    public function homeBlocks(DemoStore $store): array
    {
        return [];
    }
}
