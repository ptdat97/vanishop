<?php

declare(strict_types=1);

namespace Plugin\Reports\Infrastructure;

use Modules\Extension\Contracts\Data\Breakdown;
use Modules\Ordering\Contracts\Data\SalesBucket;

/**
 * Biểu đồ vòng doanh thu từ các nhóm của `OrderStatistics::breakdown()`: giữ các nhóm lớn nhất, gộp phần còn lại thành "Khác".
 */
final class SalesBreakdown
{
    public const int SLICES = 6;

    /**
     * @param  list<SalesBucket>  $buckets  doanh thu giảm dần
     */
    public static function chart(array $buckets, string $label): Breakdown
    {
        $buckets = array_values(array_filter($buckets, fn (SalesBucket $bucket): bool => $bucket->revenue > 0));
        $shown = array_slice($buckets, 0, self::SLICES);
        $labels = array_map(fn (SalesBucket $bucket): string => $bucket->label !== '' ? $bucket->label : __('vani-reports::texts.breakdown_report.none'), $shown);
        $values = array_map(fn (SalesBucket $bucket): int => $bucket->revenue, $shown);

        $rest = array_sum(array_map(fn (SalesBucket $bucket): int => $bucket->revenue, array_slice($buckets, self::SLICES)));
        if ($rest > 0) {
            $labels[] = __('vani-reports::texts.dashboard.other');
            $values[] = $rest;
        }

        return new Breakdown($labels, $values, 'money', $label);
    }
}
