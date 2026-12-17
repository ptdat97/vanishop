<?php

declare(strict_types=1);

namespace Plugin\Reports\Infrastructure\Widgets;

use DateTimeImmutable;
use DateTimeZone;
use Modules\Extension\Contracts\DashboardWidget;
use Modules\Extension\Contracts\Data\Heatmap;
use Modules\Extension\Contracts\Data\ReportPeriod;
use Plugin\Reports\Infrastructure\PeriodSales;
use Plugin\Reports\ReportsServiceProvider;

/**
 * Doanh thu theo thứ trong tuần (hàng: Thứ 2 → Chủ nhật) × tuần (cột: ngày thứ 2 đầu tuần) — thấy ngày bán mạnh/yếu.
 * Ngày ngoài kỳ để trống.
 */
final class WeekdayHeatmapWidget implements DashboardWidget
{
    public function __construct(private readonly PeriodSales $sales) {}

    public function key(): string
    {
        return 'reports_weekday_heatmap';
    }

    public function label(): string
    {
        return __('vani-reports::texts.dashboard.revenue_by_weekday');
    }

    public function permission(): string
    {
        return ReportsServiceProvider::PERMISSION;
    }

    public function width(): int
    {
        return 3;
    }

    public function order(): int
    {
        return 60;
    }

    public function render(ReportPeriod $period): Heatmap
    {
        $zone = new DateTimeZone($period->timezone);
        /** @var array<string, list<int|null>> $weeks Y-m-d thứ 2 đầu tuần => doanh thu 7 ngày */
        $weeks = [];
        foreach ($this->sales->daily($period) as $day) {
            $date = new DateTimeImmutable($day->key, $zone);
            $weekday = (int) $date->format('N') - 1;
            $monday = $date->modify("-{$weekday} days")->format('Y-m-d');
            $weeks[$monday] ??= array_fill(0, 7, null);
            $weeks[$monday][$weekday] = $day->revenue;
        }

        $values = [];
        for ($weekday = 0; $weekday < 7; $weekday++) {
            $values[] = array_values(array_map(fn (array $week): ?int => $week[$weekday], $weeks));
        }

        return new Heatmap(
            array_map(fn (string $monday): string => (new DateTimeImmutable($monday, $zone))->format('d/m'), array_keys($weeks)),
            array_map(fn (int $weekday): string => __("vani-reports::texts.dashboard.weekdays.{$weekday}"), range(1, 7)),
            $values,
            'money_compact',
            $this->label(),
        );
    }
}
