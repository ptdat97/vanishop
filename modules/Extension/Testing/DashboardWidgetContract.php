<?php

declare(strict_types=1);

namespace Modules\Extension\Testing;

use Closure;
use Modules\Extension\Contracts\DashboardWidget;
use Modules\Extension\Contracts\Data\ReportPeriod;

/**
 * Contract test cho DashboardWidget. Kiểm tra: khoá snake_case; nhãn; độ rộng 1–3; quyền null hoặc mã quyền; render trả
 * Metric/Series/Table/Breakdown/Heatmap cho mọi khoảng thời gian chọn được (chỉ đọc, không lỗi khi chưa có dữ liệu).
 */
final class DashboardWidgetContract
{
    /**
     * @param  Closure(): DashboardWidget  $widget
     */
    public static function define(string $label, Closure $widget): void
    {
        describe("DashboardWidget contract: {$label}", function () use ($widget): void {
            it('khoá, nhãn, độ rộng, quyền; render được khi chưa có dữ liệu', function () use ($widget): void {
                expect($widget()->key())->toMatch('/^[a-z][a-z0-9_]*$/')
                    ->and($widget()->label())->not->toBe('')
                    ->and($widget()->width())->toBeIn([1, 2, 3])
                    ->and($widget()->order())->toBeInt();
                $permission = $widget()->permission();
                expect($permission === null || $permission !== '')->toBeTrue();
                // render(): kiểu trả về native — gọi được với mọi preset, không ném lỗi.
                foreach (array_keys(ReportPeriod::PRESETS) as $preset) {
                    $period = $preset === 'custom' ? ReportPeriod::fromPreset('custom', '2026-01-01', '2026-03-31') : ReportPeriod::fromPreset($preset);
                    expect($widget()->render($period)->toArray())->toHaveKey('kind');
                }
            });
        });
    }
}
