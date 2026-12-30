<?php

namespace Tests\Support\SampleMarket;

use Modules\Shared\Contracts\SettingDefaults;

/**
 * Trần giảm giá và giờ gửi tin quảng cáo mặc định của một nước có quy định.
 */
final class SampleSettingDefaults implements SettingDefaults
{
    public function countryCode(): string
    {
        return 'VN';
    }

    public function defaults(): array
    {
        return [
            'pricing.max_discount_percent' => 50,
            'notification.marketing_hours' => ['from' => '07:00', 'to' => '22:00'],
        ];
    }
}
