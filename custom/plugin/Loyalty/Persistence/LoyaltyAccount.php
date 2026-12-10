<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Persistence;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Bảng tóm tắt điểm của một khách — cập nhật cùng transaction với dòng sổ, tính lại được từ sổ (`vani:loyalty:verify`).
 *
 * @property int $customer_id
 * @property int|null $tier_id
 * @property Carbon|null $tier_since
 * @property int $available
 * @property int $pending
 * @property int $spend_12m
 */
final class LoyaltyAccount extends Model
{
    protected $table = 'plg_loyalty_accounts';

    protected $primaryKey = 'customer_id';

    public $incrementing = false;

    protected $fillable = ['customer_id', 'tier_id', 'tier_since', 'available', 'pending', 'spend_12m'];

    protected function casts(): array
    {
        return ['tier_id' => 'integer', 'tier_since' => 'datetime', 'available' => 'integer', 'pending' => 'integer', 'spend_12m' => 'integer'];
    }
}
