<?php

declare(strict_types=1);

namespace Plugin\ComplianceVn\Infrastructure;

use Modules\Shared\Contracts\SettingDefaults;

/**
 * Mặc định theo luật Việt Nam; Admin đổi được từng cài đặt.
 */
final class VietnamSettingDefaults implements SettingDefaults
{
    public function countryCode(): string
    {
        return 'VN';
    }

    public function defaults(): array
    {
        return [
            // Mức giảm giá tối đa: Điều 7 Nghị định 81/2018/NĐ-CP.
            'pricing.max_discount_percent' => 50,
            // Giờ gửi tin nhắn quảng cáo: khoản 6 Điều 13 Nghị định 91/2020/NĐ-CP.
            'notification.marketing_hours' => ['from' => '07:00', 'to' => '22:00'],
        ];
    }
}
