<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;

/**
 * Chạy một bước của seed như thể đang ở thời điểm đó: đơn, vận đơn, tiền thu, điểm, hoá đơn và sổ kho cùng mang một mốc thời gian
 * khớp nhau, nên báo cáo và dòng thời gian của đơn đọc được như cửa hàng đã bán nhiều tuần.
 */
final class DemoClock
{
    /**
     * @template T
     *
     * @param  Closure(): T  $run
     * @return T
     */
    public static function at(Carbon $moment, Closure $run): mixed
    {
        $previous = Carbon::getTestNow();
        $now = now();
        Date::setTestNow($moment->greaterThan($now) ? $now : $moment);
        try {
            return $run();
        } finally {
            Date::setTestNow($previous);
        }
    }

    public static function daysAgo(int $days, int $hour = 9, int $minute = 0): Carbon
    {
        // Giờ theo cửa hàng, để đơn nằm trong giờ mở cửa trên biểu đồ.
        $moment = now((string) config('vanishop.locale.timezone'))->subDays($days)->setTime($hour, $minute)->utc();

        return Carbon::instance($moment);
    }
}
