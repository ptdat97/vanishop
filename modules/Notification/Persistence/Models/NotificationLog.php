<?php

declare(strict_types=1);

namespace Modules\Notification\Persistence\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Shared\Contracts\Settings;

/**
 * @property int $id
 * @property string $idempotency_key
 * @property string|null $group_key
 * @property string $type
 * @property string $category
 * @property string $channel
 * @property int $position
 * @property int|null $template_id
 * @property int|null $customer_id
 * @property string $recipient
 * @property string|null $subject
 * @property string|null $body
 * @property array<string, mixed>|null $meta
 * @property string $status
 * @property int $attempts
 * @property string|null $provider_message_id
 * @property string|null $error
 * @property string|null $correlation_id
 * @property Carbon $created_at
 * @property Carbon|null $dispatched_at
 * @property Carbon|null $sent_at
 */
final class NotificationLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    public const string QUEUED = 'queued';

    public const string SENT = 'sent';

    public const string FAILED = 'failed';

    public const string SKIPPED = 'skipped';

    /** Kênh dự phòng, chỉ gửi khi kênh trước không gửi được. */
    public const string STANDBY = 'standby';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['customer_id' => 'integer', 'meta' => 'array', 'attempts' => 'integer', 'position' => 'integer', 'dispatched_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    /** Cài đặt số tháng giữ nhật ký gửi tin (mặc định 6, db-refactor G3). */
    public const string RETENTION_SETTING = 'notification.retention_months';

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        $months = max(1, (int) app(Settings::class)->get('core', self::RETENTION_SETTING, 6));

        return self::query()->where('created_at', '<', now()->subMonths($months));
    }
}
