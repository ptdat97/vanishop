<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Persistence;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Dòng sổ điểm — append-only (R17): chặn sửa/xoá. `points` có dấu, áp vào `bucket` (pending | available); riêng `release`
 * chuyển điểm từ chờ sang khả dụng (trừ pending, cộng available).
 *
 * @property int $id
 * @property int $customer_id
 * @property string $type
 * @property string $bucket
 * @property int $points
 * @property int $order_id
 * @property string $reference
 * @property int $spend_amount
 * @property string|null $tier_code
 * @property string|null $actor
 * @property string|null $reason
 * @property array<string, mixed>|null $meta
 * @property Carbon $created_at
 */
final class LoyaltyLedgerEntry extends Model
{
    public const string EARN = 'earn';

    public const string RELEASE = 'release';

    public const string REVERT = 'revert';

    public const string REDEEM = 'redeem';

    public const string REFUND = 'refund';

    public const string EXPIRE = 'expire';

    public const string ADJUST = 'adjust';

    public const string BONUS = 'bonus';

    public const string PENDING = 'pending';

    public const string AVAILABLE = 'available';

    public const null UPDATED_AT = null;

    protected $table = 'plg_loyalty_ledger';

    protected $fillable = ['customer_id', 'type', 'bucket', 'points', 'order_id', 'reference', 'spend_amount', 'tier_code', 'actor', 'reason', 'meta'];

    protected static function booted(): void
    {
        self::updating(fn (): never => throw new LogicException('Sổ điểm chỉ ghi thêm (R17).'));
        self::deleting(fn (): never => throw new LogicException('Sổ điểm chỉ ghi thêm (R17).'));
    }

    protected function casts(): array
    {
        return ['points' => 'integer', 'order_id' => 'integer', 'spend_amount' => 'integer', 'meta' => 'array', 'created_at' => 'datetime'];
    }
}
