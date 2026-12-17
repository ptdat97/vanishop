<?php

declare(strict_types=1);

namespace Plugin\Reports\Infrastructure\Widgets;

use Modules\Extension\Contracts\DashboardWidget;
use Modules\Extension\Contracts\Data\Metric;
use Modules\Extension\Contracts\Data\ReportPeriod;
use Modules\Ordering\Contracts\OrderStatistics;

final class OrdersToProcessWidget implements DashboardWidget
{
    public function __construct(private readonly OrderStatistics $statistics) {}

    public function key(): string
    {
        return 'reports_orders_to_process';
    }

    public function label(): string
    {
        return __('vani-reports::texts.orders_to_process_widget.orders_needing_action');
    }

    public function permission(): string
    {
        return 'orders.view';
    }

    public function width(): int
    {
        return 1;
    }

    public function order(): int
    {
        return 20;
    }

    /** Số đơn đang chờ hiện tại — không theo kỳ đang xem. */
    public function render(ReportPeriod $period): Metric
    {
        $counts = $this->statistics->countByStatus();
        $pending = $counts['pending'] ?? 0;
        $confirmed = $counts['confirmed'] ?? 0;
        $processing = $counts['processing'] ?? 0;

        return new Metric($this->label(), $pending + $confirmed + $processing, 'number', __('vani-reports::texts.orders_to_process_widget.awaiting_confirmation_pending_confirmed_confirmed', ['pending' => $pending, 'confirmed' => $confirmed, 'processing' => $processing]));
    }
}
