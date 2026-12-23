<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Plugins;

use Illuminate\Support\Facades\DB;
use Modules\Extension\Domain\Plugin\PluginManifest;

/** Migration có trong mã nguồn plugin nhưng chưa chạy trên DB này — `vani:plugin:upgrade` và `vani:plugin:doctor` dùng chung. */
final class PluginMigrations
{
    /**
     * @param  list<string>|null  $ran  migration đã chạy, khi nơi gọi đã đọc sẵn cho nhiều plugin
     * @return list<string>
     */
    public static function pending(PluginManifest $manifest, ?array $ran = null): array
    {
        $files = glob($manifest->path.'/Database/migrations/*.php') ?: [];
        if ($files === []) {
            return [];
        }

        return array_values(array_diff(array_map(fn (string $file): string => basename($file, '.php'), $files), $ran ?? self::ran()));
    }

    /**
     * @return list<string>
     */
    public static function ran(): array
    {
        return array_values(DB::table('migrations')->pluck('migration')->map(fn (mixed $name): string => (string) $name)->all());
    }
}
