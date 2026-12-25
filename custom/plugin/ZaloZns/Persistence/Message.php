<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Persistence;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Một tin gửi qua Zalo: không lưu số điện thoại, nội dung hay mã xác thực.
 *
 * @property int $id
 * @property string $tracking_id
 * @property string $purpose
 * @property int|null $notification_log_id
 * @property string $template_id
 * @property string|null $provider_message_id
 * @property string|null $error
 * @property Carbon|null $sent_at
 * @property Carbon|null $delivered_at
 * @property Carbon $created_at
 */
final class Message extends Model
{
    use MassPrunable;

    public const string NOTIFICATION = 'notification';

    public const string OTP = 'otp';

    private const int RETENTION_MONTHS = 6;

    protected $table = 'plg_zalo_zns_messages';

    protected $fillable = ['tracking_id', 'purpose', 'notification_log_id', 'template_id', 'provider_message_id', 'error', 'sent_at', 'delivered_at'];

    protected function casts(): array
    {
        return ['notification_log_id' => 'integer', 'sent_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    /** `delivered` | `sent` | `failed` | `sending` — suy từ mốc giờ, nên webhook tới trước câu trả lời gửi tin vẫn đúng. */
    public function state(): string
    {
        return match (true) {
            $this->delivered_at !== null => 'delivered',
            $this->sent_at !== null => 'sent',
            $this->error !== null => 'failed',
            default => 'sending',
        };
    }

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subMonths(self::RETENTION_MONTHS));
    }
}
