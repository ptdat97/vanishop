<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Modules\Notification\Persistence\Models\NotificationLog;
use Throwable;

/**
 * Tin quảng cáo tới lượt gửi khi ngoài khung giờ (`DeliverySettings::marketingHours()`) nằm chờ trong nhật ký; tới giờ thì xếp
 * hàng lại. Đồng ý nhận tin được kiểm lần nữa lúc gửi, nên khách huỷ trong đêm không nhận tin.
 */
final class MarketingWindow
{
    /** Dấu ở cột `error` của tin đang chờ tới giờ. */
    public const string WAITING = 'marketing.waiting';

    public function __construct(private readonly DeliverySettings $delivery) {}

    /**
     * @return int số tin đã xếp hàng
     */
    public function release(): int
    {
        if (! $this->delivery->marketingAllowedNow()) {
            return 0;
        }
        $released = 0;
        $waiting = NotificationLog::query()->where('status', NotificationLog::QUEUED)->where('error', self::WAITING);
        foreach ((clone $waiting)->orderBy('id')->pluck('id') as $id) {
            // Bỏ dấu trước khi xếp hàng: hai tiến trình cùng chạy chỉ một bên đẩy được tin.
            if ((clone $waiting)->whereKey($id)->update(['error' => null, 'dispatched_at' => now()]) === 0) {
                continue;
            }
            try {
                SendNotificationJob::dispatch((int) $id);
            } catch (Throwable $exception) {
                NotificationLog::query()->whereKey($id)->where('status', NotificationLog::QUEUED)->update(['error' => self::WAITING]);

                throw $exception;
            }
            $released++;
        }

        return $released;
    }
}
