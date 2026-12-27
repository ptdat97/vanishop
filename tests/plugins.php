<?php

/*
| Nơi chứa plugin (ADR-063): `custom/plugin-base` = plugin hệ thống đi cùng Core, `custom/plugin` = plugin tuỳ chọn, có thể vắng mặt.
| Test quét mã plugin lấy danh sách từ đây, không tự glob: thư mục mới mà test không biết sẽ lọt khỏi kiểm tra mà không báo.
| File hỗ trợ, nạp bằng require_once; không cần app đã boot.
*/

const PLUGIN_ROOTS = ['custom/plugin-base', 'custom/plugin'];

/** Có mã nguồn plugin tuỳ chọn hay không (CI chạy cả hai cấu hình). */
function hasOptionalPlugins(): bool
{
    return glob(dirname(__DIR__).'/custom/plugin/*/vanishop.json') !== [];
}

/**
 * Thư mục có `vanishop.json` (bỏ `tests/`, `.git` của repo plugin).
 *
 * @return array<string, string> tên thư mục => đường dẫn tuyệt đối
 */
function pluginPaths(): array
{
    $paths = [];
    foreach (PLUGIN_ROOTS as $root) {
        foreach (glob(dirname(__DIR__)."/{$root}/*/vanishop.json") ?: [] as $manifest) {
            $name = basename(dirname($manifest));
            if (isset($paths[$name])) {
                throw new RuntimeException("Plugin {$name} có ở cả hai thư mục plugin: trùng namespace Plugin\\{$name}.");
            }
            $paths[$name] = dirname($manifest);
        }
    }
    ksort($paths);

    return $paths;
}

/**
 * `glob` trong từng plugin, vd. `pluginGlob('Http/routes/*.php')`.
 *
 * @return list<string>
 */
function pluginGlob(string $pattern, int $flags = 0): array
{
    return array_merge([], ...array_map(fn (string $path): array => glob("{$path}/{$pattern}", $flags) ?: [], array_values(pluginPaths())));
}

/**
 * Mọi file của mọi plugin.
 *
 * @return iterable<SplFileInfo>
 */
function pluginFiles(): iterable
{
    foreach (pluginPaths() as $path) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $file) {
            yield $file;
        }
    }
}

/**
 * @return list<string> đường dẫn từ gốc dự án, vd. `custom/plugin-base/Cod`
 */
function pluginRelativePaths(): array
{
    return array_values(array_map(fn (string $path): string => substr($path, strlen(dirname(__DIR__)) + 1), pluginPaths()));
}

/** File khai class `Plugin\\<Tên>\\…`; chuỗi rỗng khi không có plugin đó. */
function pluginClassFile(string $class): string
{
    [, $plugin, $rest] = [...explode('\\', $class, 3), ''];
    $path = pluginPaths()[$plugin] ?? null;

    return $path === null ? '' : "{$path}/".str_replace('\\', '/', $rest).'.php';
}
