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
 * Ô KPI giá trị trung bình mỗi đơn của kỳ đang xem: so với kỳ trước, đường xu hướng theo ngày.
 */
final class AverageOrderWidget implements DashboardWidget
{
    public function __construct(private readonly PeriodSales $sales) {}

    public function key(): string
    {
        return 'reports_average_order';
    }

    public function label(): string
    {
        return __('vani-reports::texts.dashboard.average_order');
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
        return 12;
    }

    public function render(ReportPeriod $period): Metric
    {
        $totals = $this->sales->totals($period);

        return new Metric(
            $this->label(), $totals->averageOrderValue(), 'money',
            __('vani-reports::texts.dashboard.customers_count', ['count' => $totals->customersCount]),
            previous: $this->sales->totals($period->previous())->averageOrderValue(),
            trend: $this->sales->trend($period, fn (SalesBucket $day): int => $day->ordersCount === 0 ? 0 : intdiv($day->revenue, $day->ordersCount)),
        );
    }
}
