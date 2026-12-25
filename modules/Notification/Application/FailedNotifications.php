<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Modules\Identity\Contracts\AuditLogger;
use Modules\Notification\Persistence\Models\NotificationLog;
use Throwable;

/**
 * Tin gửi lỗi: đếm cho trang Tổng quan và gửi lại theo lệnh của nhân viên. Gửi lại dùng đúng nội dung, người nhận và khoá
 * idempotency của dòng nhật ký; tin marketing vẫn bị kiểm consent lần nữa trong `SendNotificationJob`.
 */
final class FailedNotifications
{
    /** Tin lỗi cũ hơn thì không còn là việc cần làm trong ngày. */
    public const int RECENT_DAYS = 7;

    public function __construct(private readonly AuditLogger $audit) {}

    public function recentCount(): int
    {
        return NotificationLog::query()->where('status', NotificationLog::FAILED)->where('created_at', '>=', now()->subDays(self::RECENT_DAYS))->count();
    }

    /**
     * Tin không ở trạng thái lỗi thì bỏ qua; hai nhân viên cùng bấm thì chỉ một người đẩy được tin.
     *
     * @param  list<int>  $ids
     * @return int số tin đã xếp hàng gửi lại
     */
    public function resend(array $ids): int
    {
        $resent = [];
        foreach ($ids as $id) {
            $claimed = NotificationLog::query()->whereKey($id)->where('status', NotificationLog::FAILED)
                ->update(['status' => NotificationLog::QUEUED, 'attempts' => 0, 'error' => null, 'dispatched_at' => now()]);
            if ($claimed === 0) {
                continue;
            }
            try {
                SendNotificationJob::dispatch($id);
            } catch (Throwable $exception) {
                // Hàng đợi lỗi: trả về "lỗi" để còn bấm lại được, không kẹt ở "chờ gửi".
                NotificationLog::query()->whereKey($id)->where('status', NotificationLog::QUEUED)->update(['status' => NotificationLog::FAILED, 'error' => mb_substr($exception->getMessage(), 0, 500)]);

                throw $exception;
            }
            $resent[] = $id;
        }
        if ($resent !== []) {
            $this->audit->record('notification.resent', 'notification_log', count($resent) === 1 ? $resent[0] : null, ['ids' => $resent]);
        }

        return count($resent);
    }
}
