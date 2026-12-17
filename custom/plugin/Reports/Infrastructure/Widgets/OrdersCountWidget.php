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
 * Ô KPI số đơn (không tính đơn huỷ) của kỳ đang xem: so với kỳ trước, đường xu hướng theo ngày.
 */
final class OrdersCountWidget implements DashboardWidget
{
    public function __construct(private readonly PeriodSales $sales) {}

    public function key(): string
    {
        return 'reports_orders';
    }

    public function label(): string
    {
        return __('vani-reports::texts.dashboard.orders');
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
        return 11;
    }

    public function render(ReportPeriod $period): Metric
    {
        $totals = $this->sales->totals($period);

        return new Metric(
            $this->label(), $totals->ordersCount, 'number',
            __('vani-reports::texts.dashboard.cancelled_count', ['count' => $totals->cancelledCount]),
            previous: $this->sales->totals($period->previous())->ordersCount,
            trend: $this->sales->trend($period, fn (SalesBucket $day): int => $day->ordersCount),
        );
    }
}
