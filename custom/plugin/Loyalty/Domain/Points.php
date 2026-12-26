<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Domain;

/**
 * Phép tính điểm thuần (spec §3, §4) — làm tròn xuống, không bao giờ cho khách nhiều hơn.
 */
final class Points
{
    /** Điểm tích của một đơn: `floor(cơ sở / đơn vị) × hệ số hạng` (hệ số theo phần vạn, 10.000 = ×1). */
    public static function earn(int $base, int $unit, int $multiplierBp): int
    {
        if ($base <= 0 || $unit <= 0) {
            return 0;
        }

        return intdiv(intdiv($base, $unit) * max(0, $multiplierBp), 10_000);
    }

    /** Số điểm tối đa được dùng cho đơn: X% tiền hàng và số tiền các dòng còn giảm được, quy ra điểm, không vượt số dư. */
    public static function redeemable(int $merchandise, int $percent, int $pointValue, int $available, int $room): int
    {
        if ($merchandise <= 0 || $pointValue <= 0) {
            return 0;
        }

        $amount = min($room, intdiv($merchandise * max(0, min(100, $percent)), 100));

        return max(0, min($available, intdiv($amount, $pointValue)));
    }

    /** Phần điểm theo tỷ lệ tiền (thu hồi/trả lại khi huỷ một phần, trả hàng). */
    public static function share(int $points, int $part, int $whole): int
    {
        if ($points <= 0 || $part <= 0 || $whole <= 0) {
            return 0;
        }

        return min($points, intdiv($points * min($part, $whole), $whole));
    }
}
