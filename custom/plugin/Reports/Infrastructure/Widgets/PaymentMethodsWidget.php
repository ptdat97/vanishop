<?php

declare(strict_types=1);

namespace Plugin\Reports\Infrastructure\Widgets;

use Modules\Extension\Contracts\DashboardWidget;
use Modules\Extension\Contracts\Data\Breakdown;
use Modules\Extension\Contracts\Data\ReportPeriod;
use Modules\Ordering\Contracts\Data\SalesDimension;
use Modules\Ordering\Contracts\OrderStatistics;
use Plugin\Reports\Infrastructure\SalesBreakdown;
use Plugin\Reports\ReportsServiceProvider;

/**
 * Tỷ trọng doanh thu theo phương thức thanh toán (COD, chuyển khoản…) của kỳ đang xem.
 */
final class PaymentMethodsWidget implements DashboardWidget
{
    public function __construct(private readonly OrderStatistics $statistics) {}

    public function key(): string
    {
        return 'reports_payment_methods';
    }

    public function label(): string
    {
        return __('vani-reports::texts.payment_method_sales_report.revenue_payment');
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
        return 40;
    }

    public function render(ReportPeriod $period): Breakdown
    {
        return SalesBreakdown::chart($this->statistics->breakdown(SalesDimension::PaymentMethod, $period->from, $period->to), $this->label());
    }
}
