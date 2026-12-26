<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Inventory\Events\StockRanLow;

/**
 * Tìm SKU vừa sắp hết hoặc vừa hết hàng để báo nhân viên, mỗi SKU một lần cho mỗi mức. SKU có hàng lại chỉ được báo tiếp
 * sau {@see self::QUIET_HOURS} giờ, vì giữ hàng rồi nhả quanh ngưỡng sẽ thành nhiều email cho cùng một SKU.
 */
final class LowStockNotices
{
    private const int QUIET_HOURS = 24;

    public function __construct(private readonly StockGrid $grid) {}

    /** @return int số SKU vừa báo */
    public function scan(): int
    {
        return DB::transaction(function (): int {
            $current = $this->grid->attention();
            $noticed = DB::table('stock_low_notices')->lockForUpdate()->pluck('out_of_stock', 'variant_id')->all();
            $new = array_filter($current, fn (int $sellable, int $variantId): bool => ! isset($noticed[$variantId]) || ($sellable === 0 && ! $noticed[$variantId]), ARRAY_FILTER_USE_BOTH);

            $recovered = array_keys(array_diff_key($noticed, $current));
            foreach (array_chunk($recovered, 500) as $ids) {
                DB::table('stock_low_notices')->whereIn('variant_id', $ids)->where('noticed_at', '<=', now()->subHours(self::QUIET_HOURS))->delete();
            }
            foreach (array_chunk($new, 500, true) as $chunk) {
                DB::table('stock_low_notices')->upsert(
                    array_map(fn (int $variantId, int $sellable): array => ['variant_id' => $variantId, 'out_of_stock' => $sellable === 0, 'noticed_at' => now()], array_keys($chunk), $chunk),
                    ['variant_id'], ['out_of_stock', 'noticed_at'],
                );
            }
            if ($new !== []) {
                event(new StockRanLow((string) Str::ulid(), $new));
            }

            return count($new);
        }, attempts: 3);
    }
}
