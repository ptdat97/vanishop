<?php

/*
| Danh sách plugin cho test quét mã, lấy từ đây chứ không tự glob: thư mục mới mà test không biết sẽ lọt khỏi kiểm tra mà không báo.
| Test Core chỉ thấy plugin hệ thống (`custom/plugin-base`), kể cả khi máy có plugin khác. Repo plugin chạy chính các test này trên mã
| của mình bằng cách thêm thư mục vào `VANI_PLUGINS_PATHS` (ADR-063).
| File hỗ trợ, nạp bằng require_once; không cần app đã boot.
*/

const BUNDLED_PLUGIN_ROOT = 'custom/plugin-base';

/** @return list<string> thư mục chứa plugin, từ gốc dự án */
function pluginRoots(): array
{
    return array_values(array_filter(explode(',', getenv('VANI_PLUGINS_PATHS') ?: BUNDLED_PLUGIN_ROOT)));
}

/** @return list<string> plugin và theme: phần của `custom/` mà test quét mã nhìn thấy */
function customRoots(): array
{
    return [...pluginRoots(), 'custom/theme'];
}

/** @return list<string> đường dẫn tuyệt đối của plugin hệ thống */
function bundledPluginPaths(): array
{
    return array_values(array_filter(pluginPaths(), fn (string $path): bool => str_contains($path, '/'.BUNDLED_PLUGIN_ROOT.'/')));
}

/**
 * Thư mục có `vanishop.json` (bỏ `tests/`, `.git` của repo plugin).
 *
 * @return array<string, string> tên thư mục => đường dẫn tuyệt đối
 */
function pluginPaths(): array
{
    $paths = [];
    foreach (pluginRoots() as $root) {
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

/**
 * Phần `$key` trong `Tests/architecture.php` của từng plugin: plugin tự khai điều test kiến trúc cần biết, Core không ghi tên plugin.
 *
 * @return array<string, array<string, mixed>> thư mục plugin từ gốc dự án => khai báo
 */
function pluginDeclarations(string $key): array
{
    $declared = [];
    foreach (pluginGlob('Tests/architecture.php') as $file) {
        $declared[substr(dirname($file, 2), strlen(dirname(__DIR__)) + 1)] = (require $file)[$key] ?? [];
    }

    return array_filter($declared);
}

/** @return list<string> namespace gốc của từng plugin mà test nhìn thấy */
function pluginNamespaces(): array
{
    return array_map(fn (string $path): string => 'Plugin\\'.basename($path), array_values(pluginPaths()));
}
