<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Persistence;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Lô điểm khả dụng (release, refund, adjust dương, bonus): hạn riêng; đổi và hết hạn trừ `remaining` của lô cũ trước (FIFO)
 * trong cùng transaction với dòng sổ. Σ remaining = số dư khả dụng.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $ledger_id
 * @property int $points
 * @property int $remaining
 * @property Carbon $expires_at
 * @property Carbon|null $reminded_at
 */
final class LoyaltyLot extends Model
{
    protected $table = 'plg_loyalty_lots';

    protected $fillable = ['customer_id', 'ledger_id', 'points', 'remaining', 'expires_at', 'reminded_at'];

    protected function casts(): array
    {
        return ['points' => 'integer', 'remaining' => 'integer', 'expires_at' => 'datetime', 'reminded_at' => 'datetime'];
    }
}
