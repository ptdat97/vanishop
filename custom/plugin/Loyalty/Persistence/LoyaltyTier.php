<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * Hạng thành viên (spec §5). `threshold_amount`: chi tiêu 12 tháng tối thiểu; `earn_multiplier_bp`: hệ số tích (10.000 = ×1).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property int $threshold_amount
 * @property int $earn_multiplier_bp
 * @property int|null $customer_group_id
 * @property int $birthday_points
 * @property int $lock_version
 */
final class LoyaltyTier extends Model
{
    protected $table = 'plg_loyalty_tiers';

    protected $fillable = ['code', 'name', 'threshold_amount', 'earn_multiplier_bp', 'customer_group_id', 'birthday_points', 'lock_version'];

    protected function casts(): array
    {
        return ['threshold_amount' => 'integer', 'earn_multiplier_bp' => 'integer', 'customer_group_id' => 'integer', 'birthday_points' => 'integer', 'lock_version' => 'integer'];
    }
}
