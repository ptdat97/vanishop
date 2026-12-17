<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts;

use Modules\Extension\Contracts\Data\Breakdown;
use Modules\Extension\Contracts\Data\Heatmap;
use Modules\Extension\Contracts\Data\Metric;
use Modules\Extension\Contracts\Data\ReportPeriod;
use Modules\Extension\Contracts\Data\Series;
use Modules\Extension\Contracts\Data\Table;
use Modules\Shared\Contracts\PluginApi;

/**
 * Extension point (tag `vani.admin.dashboard.widgets`, ADR-030 §4.G, W6b): ô trên trang Tổng quan Admin.
 * Core kiểm tra `permission()`, gọi `render()` (lỗi → bỏ ô đó, ghi log kèm plugin) và vẽ theo kiểu dữ liệu trả về —
 * plugin không gửi HTML/Vue. Đọc dữ liệu qua contract đọc của Core (`OrderStatistics`, `OrderReader`…), không I/O mạng.
 */
#[PluginApi]
interface DashboardWidget
{
    public const string TAG = 'vani.admin.dashboard.widgets';

    /** Mã ổn định (snake_case), duy nhất trong các widget đang bật. */
    public function key(): string;

    public function label(): string;

    /** Quyền cần có để thấy widget; null = mọi nhân viên vào được Admin. */
    public function permission(): ?string;

    /** Độ rộng trên lưới 3 cột: 1, 2 hoặc 3. */
    public function width(): int;

    /** Thứ tự (nhỏ trước). */
    public function order(): int;

    /**
     * `$period`: khoảng thời gian nhân viên chọn trên trang Tổng quan (mặc định 7 ngày). Widget không theo thời gian
     * (vd. đơn đang chờ xử lý) bỏ qua tham số này. So sánh kỳ trước: `$period->previous()`.
     */
    public function render(ReportPeriod $period): Metric|Series|Table|Breakdown|Heatmap;
}
