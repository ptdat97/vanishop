<?php

declare(strict_types=1);

namespace Plugin\Reports\Infrastructure;

use Modules\Extension\Contracts\Data\ReportPeriod;
use Modules\Extension\Contracts\Data\SeriesOverlay;
use Modules\Ordering\Contracts\Data\SalesBucket;
use Modules\Ordering\Contracts\Data\SalesTotals;
use Modules\Ordering\Contracts\OrderStatistics;

/**
 * Số liệu bán hàng theo kỳ cho các widget Tổng quan, nhớ trong một request (scoped): các ô KPI cùng kỳ chỉ truy vấn
 * tổng và theo ngày một lần.
 */
final class PeriodSales
{
    /** @var array<string, SalesTotals> */
    private array $totals = [];

    /** @var array<string, list<SalesBucket>> */
    private array $daily = [];

    public function __construct(private readonly OrderStatistics $statistics) {}

    public function totals(ReportPeriod $period): SalesTotals
    {
        return $this->totals[self::key($period)] ??= $this->statistics->totals($period->from, $period->to);
    }

    /**
     * @return list<SalesBucket>
     */
    public function daily(ReportPeriod $period): array
    {
        return $this->daily[self::key($period)] ??= $this->statistics->daily($period->from, $period->to, $period->timezone);
    }

    /**
     * Một giá trị mỗi ngày của kỳ.
     *
     * @param  callable(SalesBucket): int  $value
     * @return list<int>
     */
    public function trend(ReportPeriod $period, callable $value): array
    {
        return array_map($value, $this->daily($period));
    }

    /**
     * Chuỗi kỳ trước để vẽ chồng (cùng số ngày với kỳ đang xem).
     *
     * @param  callable(SalesBucket): int  $value
     */
    public function previousOverlay(ReportPeriod $period, callable $value): SeriesOverlay
    {
        return new SeriesOverlay(__('vani-reports::texts.dashboard.previous_period'), $this->trend($period->previous(), $value));
    }

    private static function key(ReportPeriod $period): string
    {
        return $period->from->format(DATE_ATOM).'|'.$period->to->format(DATE_ATOM).'|'.$period->timezone;
    }
}
