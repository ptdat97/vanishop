<?php

declare(strict_types=1);

namespace Plugin\Reports\Infrastructure\Widgets;

use Modules\Extension\Contracts\DashboardWidget;
use Modules\Extension\Contracts\Data\Metric;
use Modules\Extension\Contracts\Data\ReportPeriod;
use Modules\Ordering\Contracts\Data\SalesBucket;
use Plugin\Reports\Infrastructure\PeriodSales;
use Plugin\Reports\ReportsServiceProvider;

/**
 * Ô KPI doanh thu của kỳ đang xem: so với kỳ trước, đường xu hướng theo ngày.
 */
final class RevenueWidget implements DashboardWidget
{
    public function __construct(private readonly PeriodSales $sales) {}

    public function key(): string
    {
        return 'reports_revenue';
    }

    public function label(): string
    {
        return __('vani-reports::texts.dashboard.revenue');
    }

    public function permission(): string
    {
        return ReportsServiceProvider::PERMISSION;
    }

    public function width(): int
    {
        return 1;
    }

    public function order(): int
    {
        return 10;
    }

    public function render(ReportPeriod $period): Metric
    {
        $totals = $this->sales->totals($period);

        return new Metric(
            $this->label(), $totals->revenue, 'money',
            __('vani-reports::texts.dashboard.orders_count', ['count' => $totals->ordersCount]),
            previous: $this->sales->totals($period->previous())->revenue,
            trend: $this->sales->trend($period, fn (SalesBucket $day): int => $day->revenue),
        );
    }
}
