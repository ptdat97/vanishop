<?php

declare(strict_types=1);

namespace Plugin\ProductViews\Infrastructure;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Đếm lượt xem (`ProductViewed` của Core — đã lọc trùng và chỉ mẫu đang bán). Lượt xem cộng vào bộ đếm trong cache theo
 * (giờ, sản phẩm) — không ghi DB mỗi lượt (dòng nóng tranh khoá); `flush()` (mỗi phút) cộng dồn xuống
 * `plg_product_views_stats`. Số liệu trễ tối đa ~1 phút; cache bị xoá/đẩy ra thì mất phần chưa ghi (thống kê gần đúng).
 * `compact()` gộp dữ liệu theo giờ cũ hơn 30 ngày thành theo ngày.
 */
final class ViewCounter
{
    public const string TABLE = 'plg_product_views_stats';

    private const string PREFIX = 'plg:product-views:';

    public function add(int $productId): void
    {
        $hour = now()->utc()->startOfHour()->format('YmdH');
        $key = self::counterKey($hour, $productId);
        // Store `database` không tự tạo khoá khi increment (Redis, array có) — tạo trước bằng add (nguyên tử).
        Cache::add($key, 0, now()->addDays(3));
        if ((int) Cache::increment($key) === 1) {
            // Lượt đầu của sản phẩm trong giờ: ghi vào chỉ mục để flush biết cần đọc bộ đếm nào.
            Cache::lock(self::PREFIX.'lock', 5)->block(3, function () use ($hour, $productId): void {
                $index = (array) Cache::get(self::PREFIX.'index', []);
                $index[$hour][$productId] = true;
                Cache::put(self::PREFIX.'index', $index, now()->addDays(3));
            });
        }
    }

    /**
     * Cộng dồn bộ đếm trong cache xuống DB. Trừ đúng số đã đọc (lượt mới đến giữa lúc đọc và ghi vẫn còn cho lần sau); giờ đã
     * qua mà mọi bộ đếm về 0 thì bỏ khỏi chỉ mục.
     *
     * @return int số lượt xem đã ghi
     */
    public function flush(): int
    {
        $written = 0;
        $current = now()->utc()->startOfHour()->format('YmdH');
        foreach (array_keys((array) Cache::get(self::PREFIX.'index', [])) as $hour) {
            $index = (array) Cache::get(self::PREFIX.'index', []);
            foreach (array_keys((array) ($index[$hour] ?? [])) as $productId) {
                $key = self::counterKey((string) $hour, (int) $productId);
                $views = (int) Cache::get($key, 0);
                if ($views > 0) {
                    Cache::decrement($key, $views);
                    $row = ['product_id' => (int) $productId, 'hour' => Carbon::createFromFormat('YmdH', (string) $hour, 'UTC')->startOfHour()->toDateTimeString(), 'views' => $views];
                    DB::table(self::TABLE)->upsert([$row], ['product_id', 'hour'], ['views' => DB::raw(self::TABLE.'.views + '.$views)]);
                    $written += $views;
                }
            }
            if ((string) $hour < $current) {
                Cache::lock(self::PREFIX.'lock', 5)->block(3, function () use ($hour): void {
                    $index = (array) Cache::get(self::PREFIX.'index', []);
                    unset($index[$hour]);
                    Cache::put(self::PREFIX.'index', $index, now()->addDays(3));
                });
            }
        }

        return $written;
    }

    /**
     * Gộp dữ liệu theo giờ cũ hơn `$days` ngày thành một dòng mỗi ngày (giờ 00:00 UTC) — giữ tổng, giảm số dòng 24 lần.
     *
     * @return int số dòng theo giờ đã gộp
     */
    public function compact(int $days = 30): int
    {
        $cutoff = now()->utc()->subDays($days)->startOfDay()->toDateTimeString();
        $merged = 0;
        $daily = [];
        foreach (DB::table(self::TABLE)->where('hour', '<', $cutoff)->orderBy('hour')->get(['product_id', 'hour', 'views']) as $row) {
            $day = Carbon::parse((string) $row->hour, 'UTC')->startOfDay()->toDateTimeString();
            if ((string) $row->hour !== $day) {
                $daily[(int) $row->product_id][$day][] = [(string) $row->hour, (int) $row->views];
            }
        }
        foreach ($daily as $productId => $days) {
            foreach ($days as $day => $hours) {
                DB::transaction(function () use ($productId, $day, $hours, &$merged): void {
                    $sum = array_sum(array_column($hours, 1));
                    DB::table(self::TABLE)->upsert([['product_id' => $productId, 'hour' => $day, 'views' => $sum]], ['product_id', 'hour'], ['views' => DB::raw(self::TABLE.'.views + '.$sum)]);
                    $merged += DB::table(self::TABLE)->where('product_id', $productId)->whereIn('hour', array_column($hours, 0))->delete();
                });
            }
        }

        return $merged;
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, int> product id => lượt xem trong `$days` ngày gần nhất (không có lượt nào thì không có mặt)
     */
    public function counts(array $productIds, int $days = 30): array
    {
        if ($productIds === []) {
            return [];
        }

        return DB::table(self::TABLE)->whereIn('product_id', $productIds)->where('hour', '>=', self::since($days))
            ->groupBy('product_id')->selectRaw('product_id, sum(views) as total')->pluck('total', 'product_id')
            ->map(fn (mixed $total): int => (int) $total)->all();
    }

    /**
     * @return array<int, int> product id => lượt xem, nhiều trước
     */
    public function top(int $days = 30, int $limit = 10): array
    {
        return DB::table(self::TABLE)->where('hour', '>=', self::since($days))
            ->groupBy('product_id')->selectRaw('product_id, sum(views) as total')->orderByDesc('total')->limit(max(1, $limit))
            ->pluck('total', 'product_id')->map(fn (mixed $total): int => (int) $total)->all();
    }

    private static function since(int $days): string
    {
        return now()->utc()->subDays(max(1, $days))->startOfHour()->toDateTimeString();
    }

    private static function counterKey(string $hour, int $productId): string
    {
        return self::PREFIX."{$hour}:{$productId}";
    }
}
