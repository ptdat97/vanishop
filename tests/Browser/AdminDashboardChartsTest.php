<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Contracts\DashboardWidget;
use Modules\Extension\Contracts\Data\Breakdown;
use Modules\Extension\Contracts\Data\Heatmap;
use Modules\Extension\Contracts\Data\Metric;
use Modules\Extension\Contracts\Data\ReportPeriod;
use Modules\Extension\Contracts\Data\Series;
use Modules\Extension\Contracts\Data\SeriesOverlay;
use Modules\Extension\Contracts\Data\Table;
use Modules\Extension\Contracts\Extensions;

/*
| ADR-058 trên trình duyệt thật: trang Tổng quan vẽ ô KPI (so kỳ trước, sparkline) và biểu đồ ECharts nạp lười (cột/vùng,
| vòng, lưới nhiệt); đổi kỳ tải lại widget theo kỳ mới; không lỗi JS.
*/

function chartWidget(string $key, int $order, int $width, Closure $render): DashboardWidget
{
    return new class($key, $order, $width, $render) implements DashboardWidget
    {
        public function __construct(private string $k, private int $o, private int $w, private Closure $r) {}

        public function key(): string
        {
            return $this->k;
        }

        public function label(): string
        {
            return 'Ô '.$this->k;
        }

        public function permission(): ?string
        {
            return null;
        }

        public function width(): int
        {
            return $this->w;
        }

        public function order(): int
        {
            return $this->o;
        }

        public function render(ReportPeriod $period): Metric|Series|Table|Breakdown|Heatmap
        {
            return ($this->r)($period);
        }
    };
}

it('Tổng quan vẽ KPI và biểu đồ; đổi kỳ thì widget nhận kỳ mới; không lỗi JS', function () {
    $widgets = [
        chartWidget('kpi', 1, 1, fn (ReportPeriod $period) => new Metric('Doanh thu', 1_200_000, 'money', 'Kỳ '.$period->days().' ngày', previous: 1_000_000, trend: [1, 3, 2, 5])),
        chartWidget('trend', 2, 2, fn (ReportPeriod $period) => new Series(['01/10', '02/10', '03/10'], [100_000, 250_000, 180_000], 'money_compact', 'Theo ngày', 'area', [new SeriesOverlay('Kỳ trước', [90_000, 120_000, 200_000])])),
        chartWidget('share', 3, 1, fn () => new Breakdown(['COD', 'Chuyển khoản'], [700_000, 300_000], 'money', 'Thanh toán')),
        chartWidget('heat', 4, 2, fn () => new Heatmap(['21/09', '28/09'], ['T2', 'T3'], [[null, 10_000], [40_000, 0]], 'money_compact', 'Theo thứ')),
        chartWidget('empty', 5, 3, fn () => new Series(['01/10'], [0], 'number', 'Trống')),
    ];
    foreach ($widgets as $widget) {
        app()->instance('test.chart.'.$widget->key(), $widget);
        app(Extensions::class)->tag(['test.chart.'.$widget->key()], DashboardWidget::TAG);
    }
    $this->actingAs(T::staff(['admin.access']), 'staff');

    $page = visit('/admin')
        ->assertSee('Kỳ 7 ngày')
        ->assertSee('20%')
        ->assertSee('so với kỳ trước')
        ->assertSee('Chưa có số liệu trong kỳ này.')
        ->assertNoJavaScriptErrors();

    // Sparkline của ô KPI; ba biểu đồ có dữ liệu → ba biểu đồ ECharts sau khi chunk nạp xong.
    expect($page->script('() => document.querySelectorAll("svg polyline").length'))->toBe(1)
        ->and($page->script('() => new Promise((resolve) => setTimeout(() => resolve(document.querySelectorAll("[_echarts_instance_]").length), 1500))'))->toBe(3);

    $page->click('30 ngày')->assertSee('Kỳ 30 ngày')->assertNoJavaScriptErrors();
});
