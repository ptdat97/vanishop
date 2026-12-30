<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Notification\Persistence\Models\NotificationLog;
use Throwable;

/**
 * Kênh dự phòng của một tin (`DeliverySettings::FIRST`): kênh đang gửi thất bại thì tin chuyển sang kênh kế tiếp với nội
 * dung đã dựng sẵn; gửi được thì các kênh còn lại không dùng nữa.
 */
final class DeliveryFallback
{
    /** Còn kênh dự phòng thì chỉ thử lại một lần: khách nhận tin sớm qua kênh khác hơn là chờ hết lịch thử lại. */
    public const int TRIES_BEFORE_FALLBACK = 2;

    /** Đứng trước lỗi gốc của kênh đã nhường cho kênh sau. */
    public const string REPLACED = 'fallback.used: ';

    public const string NOT_NEEDED = 'fallback.not_needed';

    public function available(NotificationLog $log): bool
    {
        return $log->group_key !== null && $this->standby($log->group_key)->exists();
    }

    /**
     * @return bool tin đã chuyển sang kênh kế tiếp
     */
    public function promote(NotificationLog $failed): bool
    {
        if ($failed->group_key === null) {
            return false;
        }
        $next = DB::transaction(function () use ($failed): ?NotificationLog {
            $next = $this->standby((string) $failed->group_key)->orderBy('position')->lockForUpdate()->first();
            $next?->update(['status' => NotificationLog::QUEUED, 'dispatched_at' => now()]);

            return $next;
        });
        if ($next === null) {
            return false;
        }
        try {
            SendNotificationJob::dispatch($next->id);
        } catch (Throwable $exception) {
            // Hàng đợi lỗi: để ở "lỗi" cho nhân viên gửi lại, không kẹt ở "chờ gửi".
            report($exception);
            $next->update(['status' => NotificationLog::FAILED, 'error' => mb_substr($exception->getMessage(), 0, 500)]);
        }

        return true;
    }

    /** Tin đã xong (gửi được, hoặc không còn đúng): các kênh dự phòng còn lại không gửi nữa. */
    public function discard(NotificationLog $done, string $reason = self::NOT_NEEDED): void
    {
        if ($done->group_key !== null) {
            $this->standby($done->group_key)->update(['status' => NotificationLog::SKIPPED, 'error' => $reason]);
        }
    }

    /**
     * @return Builder<NotificationLog>
     */
    private function standby(string $groupKey): Builder
    {
        return NotificationLog::query()->where('group_key', $groupKey)->where('status', NotificationLog::STANDBY);
    }
}
