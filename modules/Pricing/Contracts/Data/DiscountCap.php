<?php

declare(strict_types=1);

namespace Modules\Pricing\Contracts\Data;

use Modules\Tenancy\Contracts\Settings;

/**
 * Mức giảm tối đa so với giá niêm yết, cho giá sale của bảng giá và khuyến mãi. Một nguồn duy nhất: Admin → Cài đặt →
 * Bán hàng & thuế (`core`, theo phần trăm). Không đặt được bằng .env hay config.
 */
final class DiscountCap
{
    public const string SETTING = 'pricing.max_discount_percent';

    /** Khi Admin để trống (VN: 50%, NĐ 81/2018). */
    public const int DEFAULT_PERCENT = 50;

    /** Trần đang có hiệu lực, theo basis point (10 000 = không giới hạn). Giá trị lưu ngoài 1–100 → mặc định. */
    public static function basisPoints(Settings $settings): int
    {
        $percent = filter_var($settings->get('core', self::SETTING), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);

        return ($percent === false ? self::DEFAULT_PERCENT : $percent) * 100;
    }
}
