<?php

declare(strict_types=1);

namespace Modules\Pricing\Application;

use Modules\Extension\Facades\Hook;

/**
 * Cảnh báo của plugin trên giá (EP v3 X4, vd. "Dưới giá vốn") qua hook `vani.pricing.bulk.warnings_batch`: một lượt cho cả
 * tập dòng (trang làm việc bảng giá, tóm tắt, xem trước, tổng quan giá) — plugin đọc dữ liệu của mình theo lô.
 */
final class PluginPriceWarnings
{
    public const string HOOK = 'vani.pricing.bulk.warnings_batch';

    /**
     * @param  array<int|string, array{variant_id: int, list_amount: int|null, amount: int, price_list: string}>  $rows
     * @return array<int|string, list<string>> khoá của `$rows` → nhãn (không trùng); dòng không có cảnh báo không có khoá
     */
    public function for(array $rows): array
    {
        if ($rows === [] || ! Hook::hasListeners(self::HOOK)) {
            return [];
        }
        $keys = array_keys($rows);
        $result = Hook::filter(self::HOOK, [], array_values($rows));
        $result = is_array($result) ? $result : [];

        $labels = [];
        foreach ($keys as $index => $key) {
            $warnings = $result[$index] ?? [];
            $valid = is_array($warnings) ? array_values(array_unique(array_filter($warnings, fn (mixed $warning): bool => is_string($warning) && $warning !== ''))) : [];
            if ($valid !== []) {
                $labels[$key] = $valid;
            }
        }

        return $labels;
    }
}
