<?php

declare(strict_types=1);

namespace Modules\Shared\Persistence\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Một lần phát mã. Chỉ lưu băm của mã. Dòng hết hạn bị `model:prune` xoá mỗi đêm vì giữ số điện thoại và IP.
 *
 * @property int $id
 * @property string $public_id
 * @property string $audience
 * @property string $purpose
 * @property string $subject
 * @property string $code_hash
 * @property string $status
 * @property string|null $channel
 * @property string|null $provider_reference
 * @property int $attempts
 * @property int $resend_count
 * @property string|null $ip
 * @property Carbon $created_at
 * @property Carbon|null $sent_at
 * @property Carbon $expires_at
 * @property Carbon|null $verified_at
 */
final class OtpChallenge extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    public const string PENDING = 'pending';

    public const string SENT = 'sent';

    public const string VERIFIED = 'verified';

    /** Quá hạn hoặc bị mã mới thay. */
    public const string EXPIRED = 'expired';

    /** Nhập sai quá số lần. */
    public const string LOCKED = 'locked';

    /** Không kênh nào gửi được. */
    public const string FAILED = 'failed';

    public const array OPEN = [self::PENDING, self::SENT];

    protected $table = 'otp_challenges';

    protected $fillable = [
        'public_id', 'audience', 'purpose', 'subject', 'code_hash', 'status', 'channel', 'provider_reference', 'attempts', 'resend_count', 'ip',
        'sent_at', 'expires_at', 'verified_at',
    ];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return ['attempts' => 'integer', 'resend_count' => 'integer', 'sent_at' => 'datetime', 'expires_at' => 'datetime', 'verified_at' => 'datetime'];
    }

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('expires_at', '<', now());
    }
}
