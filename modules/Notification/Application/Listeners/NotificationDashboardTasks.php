<?php

declare(strict_types=1);

namespace Modules\Notification\Application\Listeners;

use Illuminate\Support\Facades\Gate;
use Modules\Notification\Application\FailedNotifications;
use Modules\Notification\Persistence\Models\NotificationLog;

/**
 * Ô "Tin gửi lỗi" trên trang Tổng quan (slot vani.admin.dashboard.tasks), cho người gửi lại được.
 */
final class NotificationDashboardTasks
{
    public function __construct(private readonly FailedNotifications $failed) {}

    /**
     * @return list<array{key: string, label: string, count: int, url: string, tone: string, hint: string, order: int}>
     */
    public function __invoke(): array
    {
        if (! Gate::allows('notifications.manage')) {
            return [];
        }

        return [[
            'key' => 'notifications.failed', 'label' => __('notification::texts.notification_dashboard_tasks.failed'), 'count' => $this->failed->recentCount(),
            'hint' => __('notification::texts.notification_dashboard_tasks.failed_hint', ['days' => FailedNotifications::RECENT_DAYS]),
            'url' => route('admin.notifications.logs', ['status' => NotificationLog::FAILED]), 'tone' => 'danger', 'order' => 90,
        ]];
    }
}
