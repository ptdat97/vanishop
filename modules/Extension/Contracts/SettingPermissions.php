<?php

declare(strict_types=1);

namespace Modules\Extension\Contracts;

use Modules\Shared\Contracts\Data\SettingGroup;

/**
 * Quyền của Admin → Cài đặt: `settings.manage` = toàn bộ; từng nhóm của Cài đặt hệ thống `settings.<nhóm>` (vd.
 * `settings.seo`); thị trường và tỷ giá `settings.markets`; bộ nhớ đệm
 * `settings.cache`; từng plugin `settings.plugin.<plugin id>`. Ô `secret` (mật khẩu, khoá API) chỉ `settings.manage` sửa.
 */
final class SettingPermissions
{
    public const string ALL = 'settings.manage';

    /** Thị trường và tỷ giá (ADR-061). */
    public const string MARKETS = 'settings.markets';

    /** Xem và làm mới từng phần bộ nhớ đệm; xoá toàn bộ cần `settings.manage`. */
    public const string CACHE = 'settings.cache';

    public static function forGroup(SettingGroup $group): string
    {
        return "settings.{$group->value}";
    }

    public static function forPlugin(string $pluginId): string
    {
        return "settings.plugin.{$pluginId}";
    }
}
