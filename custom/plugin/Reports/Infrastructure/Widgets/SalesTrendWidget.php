<?php

declare(strict_types=1);

namespace Plugin\Reports\Infrastructure\Widgets;

use Modules\Extension\Contracts\DashboardWidget;
use Modules\Extension\Contracts\Data\ReportPeriod;
use Modules\Extension\Contracts\Data\Series;
use Modules\Ordering\Contracts\Data\SalesBucket;
use Plugin\Reports\Infrastructure\PeriodSales;
use Plugin\Reports\ReportsServiceProvider;

/**
 * Biểu đồ doanh thu theo ngày của kỳ đang xem, chồng đường kỳ trước để so sánh. Kỳ một ngày vẽ cột.
 */
final class SalesTrendWidget implements DashboardWidget
{
    public function __construct(private readonly PeriodSales $sales) {}

    public function key(): string
    {
        return 'reports_sales_trend';
    }

    public function label(): string
    {
        return __('vani-reports::texts.dashboard.revenue_by_day');
    }

    public function permission(): string
    {
        return ReportsServiceProvider::PERMISSION;
    }

    public function width(): int
    {
        return 2;
    }

    public function order(): int
    {
        return 30;
    }

    public function render(ReportPeriod $period): Series
    {
        $revenue = fn (SalesBucket $day): int => $day->revenue;
        $days = $this->sales->daily($period);

        return new Series(
            array_map(fn (SalesBucket $day): string => $day->label, $days),
            $this->sales->trend($period, $revenue),
            'money_compact',
            $this->label(),
            count($days) > 1 ? 'area' : 'bar',
            [$this->sales->previousOverlay($period, $revenue)],
        );
    }
}
