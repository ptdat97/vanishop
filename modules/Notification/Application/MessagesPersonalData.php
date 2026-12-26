<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Modules\Customer\Contracts\Data\PersonalDataEntry;
use Modules\Customer\Contracts\PersonalDataProvider;
use Modules\Notification\Contracts\NotificationCatalog;
use Modules\Notification\Persistence\Models\NotificationLog;

/**
 * Tin đã gửi cho khách trong bản sao dữ liệu cá nhân: loại tin, kênh, thời gian. Không có nội dung vì tin có thể chứa link
 * riêng (theo dõi đơn, huỷ nhận tin). Chỉ gồm tin còn trong thời hạn lưu nhật ký.
 */
final class MessagesPersonalData implements PersonalDataProvider
{
    public function __construct(private readonly NotificationCatalog $catalog, private readonly ChannelMatrix $matrix) {}

    public function code(): string
    {
        return 'messages';
    }

    public function label(): string
    {
        return __('notification::texts.personal_data.label');
    }

    public function entries(int $customerId): array
    {
        $types = $this->catalog->types();
        $channels = array_column($this->matrix->channels(), 'label', 'code');

        return array_values(NotificationLog::query()->where('customer_id', $customerId)->where('status', NotificationLog::SENT)->orderBy('id')
            ->get(['id', 'type', 'channel', 'created_at', 'sent_at'])
            ->map(fn (NotificationLog $log): PersonalDataEntry => new PersonalDataEntry(
                isset($types[$log->type]) ? (string) __($types[$log->type]->label) : $log->type, $channels[$log->channel] ?? $log->channel, $log->sent_at ?? $log->created_at,
            ))->all());
    }
}
