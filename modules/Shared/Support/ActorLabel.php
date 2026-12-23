<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

/**
 * Tên hiển thị của người hoặc nguồn đã làm một việc trong lịch sử Admin: `staff#2` → tên nhân viên, `guest` → "Khách",
 * `system:vani.workflow` → "Hệ thống". Mã lạ giữ nguyên (plugin tự đặt tên nguồn).
 */
final class ActorLabel
{
    /**
     * @param  array<int, string>  $staffNames  id => tên (StaffNames::names)
     */
    public static function of(?string $code, array $staffNames = []): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }
        [$type, $id] = self::parse($code);
        if ($type === 'staff' && isset($staffNames[$id])) {
            return $staffNames[$id];
        }
        $label = ((array) __('shared::texts.actors'))[$type] ?? null;

        return is_string($label) ? $label : $code;
    }

    /**
     * Id nhân viên có trong các mã, để tra tên một lần.
     *
     * @param  list<?string>  $codes
     * @return list<int>
     */
    public static function staffIds(array $codes): array
    {
        $ids = [];
        foreach ($codes as $code) {
            [$type, $id] = self::parse((string) $code);
            if ($type === 'staff' && $id > 0) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * @return array{string, int}
     */
    private static function parse(string $code): array
    {
        $parts = preg_split('/[#:]/', $code, 2) ?: [$code];

        return [$parts[0], (int) ($parts[1] ?? 0)];
    }
}
