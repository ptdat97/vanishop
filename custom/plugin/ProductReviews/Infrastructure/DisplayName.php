<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Infrastructure;

/**
 * Tên công khai của khách, không lộ họ tên đầy đủ (đặc tả §8 D4). Tên tiếng Việt đứng cuối: "Nguyễn Thị Lan" → "Lan N.";
 * ngôn ngữ khác tên đứng đầu: "Mary Ann Smith" → "Mary S.".
 */
final class DisplayName
{
    public static function of(?string $fullName, string $locale): ?string
    {
        $words = preg_split('/\s+/u', trim((string) $fullName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return null;
        }
        [$given, $family] = $locale === 'vi' ? [$words[count($words) - 1], $words[0]] : [$words[0], $words[count($words) - 1]];

        return mb_substr(count($words) === 1 ? $given : $given.' '.mb_strtoupper(mb_substr($family, 0, 1)).'.', 0, 120);
    }
}
