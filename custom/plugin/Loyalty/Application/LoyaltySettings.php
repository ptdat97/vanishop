<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Application;

use Modules\Shared\Contracts\Settings;
use Plugin\Loyalty\LoyaltyServiceProvider;

/**
 * Cấu hình của plugin (Admin → Plugin → Tích điểm → Cấu hình), mặc định theo spec D1, D4, D5.
 */
final class LoyaltySettings
{
    public const array DEFAULTS = [
        'earn_unit' => 10_000, 'point_value' => 100, 'min_redeem' => 100, 'max_redeem_percent' => 50,
        'expiry_months' => 12, 'reminder_days' => 14,
    ];

    /** Cấu hình là số tiền (đồng) — Admin nhập bằng ô tiền định dạng. */
    public const array MONEY = ['earn_unit', 'point_value'];

    /** Luật kiểm khi lưu cấu hình. */
    public const array RULES = [
        'earn_unit' => ['min:1', 'max:100000000'], 'point_value' => ['min:1', 'max:100000000'], 'min_redeem' => ['min:0', 'max:10000000'],
        'max_redeem_percent' => ['min:1', 'max:100'], 'expiry_months' => ['min:1', 'max:120'], 'reminder_days' => ['min:0', 'max:90'],
    ];

    public function __construct(private readonly Settings $settings) {}

    /** Số tiền (minor unit) cho 1 điểm tích. */
    public function earnUnit(): int
    {
        return $this->int('earn_unit');
    }

    /** Giá trị 1 điểm khi đổi (minor unit). */
    public function pointValue(): int
    {
        return $this->int('point_value');
    }

    public function minRedeem(): int
    {
        return $this->int('min_redeem');
    }

    public function maxRedeemPercent(): int
    {
        return $this->int('max_redeem_percent');
    }

    public function expiryMonths(): int
    {
        return $this->int('expiry_months');
    }

    public function reminderDays(): int
    {
        return $this->int('reminder_days');
    }

    private function int(string $key): int
    {
        $value = $this->settings->get(LoyaltyServiceProvider::ID, $key, self::DEFAULTS[$key]);

        return is_numeric($value) ? max(0, (int) $value) : self::DEFAULTS[$key];
    }
}
