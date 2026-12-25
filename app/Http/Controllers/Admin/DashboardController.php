<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Modules\Extension\Application\Admin\DashboardWidgets;
use Modules\Extension\Contracts\Data\ReportPeriod;
use Modules\Extension\Facades\Hook;

/**
 * Trang tổng quan Admin (khung ứng dụng). Plugin đóng góp widget có kiểu (DashboardWidget, W6b, vd. `vani.reports`).
 */
final class DashboardController
{
    /** Khoảng thời gian mặc định của các widget (đủ điểm để thấy xu hướng). */
    public const string DEFAULT_PRESET = '7d';

    public function __invoke(Request $request, DashboardWidgets $widgets): Response
    {
        Gate::authorize('admin.access');
        $period = $this->period($request);

        return Inertia::render('Dashboard', [
            // Widget tính số liệu (có thể chậm): tải sau khi trang đã hiện, trang vẽ khung chờ.
            'widgets' => Inertia::defer(fn (): array => $widgets->visible($period)),
            // Closure: trang tải lại riêng `tasks` mỗi phút (L153), tải `widgets` thì không đếm lại hàng đợi.
            'tasks' => fn (): array => $this->tasks(),
            'period' => $period->toArray(),
            'presets' => array_map(fn (string $label): string => __($label), ReportPeriod::PRESETS),
        ]);
    }

    /** Khoảng sai (ngày không hợp lệ, kết thúc trước bắt đầu) → về mặc định thay vì báo lỗi trên trang chủ Admin. */
    private function period(Request $request): ReportPeriod
    {
        try {
            $text = fn (string $key): ?string => is_string($request->query($key)) ? $request->query($key) : null;

            return ReportPeriod::fromPreset($text('preset') ?? self::DEFAULT_PRESET, $text('start'), $text('end'));
        } catch (InvalidArgumentException) {
            return ReportPeriod::fromPreset(self::DEFAULT_PRESET);
        }
    }

    /**
     * "Việc cần làm" (0.3.101): ô hàng đợi do các module góp qua slot vani.admin.dashboard.tasks, theo `order`.
     *
     * @return list<array{key: string, label: string, count: int, url: string, tone: string, hint: string|null, order: int}>
     */
    private function tasks(): array
    {
        $tasks = [];
        foreach (array_filter(Hook::slot('vani.admin.dashboard.tasks'), 'is_array') as $contributed) {
            foreach ($contributed as $task) {
                $tasks[] = [
                    'key' => (string) $task['key'], 'label' => (string) $task['label'], 'count' => (int) $task['count'], 'url' => (string) $task['url'],
                    'tone' => (string) ($task['tone'] ?? 'warning'), 'hint' => $task['hint'] ?? null, 'order' => (int) ($task['order'] ?? 100),
                ];
            }
        }
        usort($tasks, fn (array $a, array $b): int => [$a['order'], $a['key']] <=> [$b['order'], $b['key']]);

        return $tasks;
    }
}
