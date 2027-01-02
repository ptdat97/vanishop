<?php

require_once __DIR__.'/../plugins.php';

/*
| Quy ước thành phần UI (kế hoạch .ai/plans/2026-12-10-ui-basecoat.md): lớp `vani-*` của theme vani-base là API giao diện
| cho plugin; JS Basecoat là chi tiết nội bộ của theme. View storefront và JS public của plugin:
| - không dùng lớp móc / thuộc tính của Basecoat (theme đổi markup hay bỏ Basecoat thì plugin không vỡ);
| - lớp `vani-*` dùng làm class phải là lớp theme định nghĩa (đổi tên / gỡ lớp → test đỏ, ghi CHANGELOG-extension).
*/

/**
 * Token trong class của view storefront và JS public của mọi plugin: `class="…"`, chuỗi trong `@class([...])`, `className`.
 *
 * @return array<string, list<string>> token → file (đường dẫn tương đối)
 */
function pluginClassTokens(): array
{
    $files = array_merge(
        pluginGlob('Resources/views/{,*/,*/*/}*.blade.php', GLOB_BRACE),
        pluginGlob('public/{,*/}*.js', GLOB_BRACE),
    );
    $tokens = [];
    foreach ($files as $file) {
        $source = (string) file_get_contents($file);
        preg_match_all('/\bclass(?:Name)?\s*=\s*(["\'`])(.*?)\1/s', $source, $attributes);
        preg_match_all('/@class\(\[(.*?)\]\)/s', $source, $conditional);
        $strings = $attributes[2];
        foreach ($conditional[1] as $list) {
            preg_match_all('/([\'"])(.*?)\1/s', $list, $literals);
            $strings = [...$strings, ...$literals[2]];
        }
        foreach ($strings as $string) {
            $plain = (string) preg_replace('/\{\{.*?\}\}|\$\{.*?\}/s', ' ', $string);
            foreach (preg_split('/\s+/', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
                $tokens[$token][] = str_replace(base_path().'/', '', $file);
            }
        }
    }

    return $tokens;
}

it('view và JS của plugin không dùng lớp móc / thuộc tính của Basecoat (chỉ theme dùng)', function () {
    $hooks = ['navigation-menu', 'dropdown-menu', 'accordion', 'tabs', 'popover', 'menubar', 'drawer', 'sidebar', 'toaster'];
    $offenders = array_map(fn (string $hook): string => $hook.': '.implode(', ', array_unique(pluginClassTokens()[$hook])), array_values(array_filter($hooks, fn (string $hook): bool => isset(pluginClassTokens()[$hook]))));

    foreach (array_merge(pluginGlob('Resources/views/{,*/,*/*/}*.blade.php', GLOB_BRACE), pluginGlob('public/{,*/}*.js', GLOB_BRACE)) as $file) {
        if (preg_match('/\bdata-popover\b|window\.basecoat|basecoat-css/', (string) file_get_contents($file)) === 1) {
            $offenders[] = str_replace(base_path().'/', '', $file);
        }
    }

    expect($offenders)->toBe([]);
});

it('lớp vani-* plugin dùng làm class đều do theme vani-base định nghĩa', function () {
    $css = implode("\n", array_map('file_get_contents', glob(base_path('custom/theme/vani-base/css/parts/*.css')) ?: []));
    $missing = [];
    foreach (pluginClassTokens() as $token => $files) {
        if (str_starts_with($token, 'vani-') && preg_match('/\.'.preg_quote($token, '/').'(?![\w-])/', $css) !== 1) {
            $missing[] = $token.': '.implode(', ', array_unique($files));
        }
    }

    expect(array_filter(array_keys(pluginClassTokens()), fn (string $token): bool => str_starts_with($token, 'vani-')))->not->toBeEmpty()
        ->and($missing)->toBe([]);
});

it('storefront chỉ dùng hai độ đậm chữ mà font có: font-normal và font-semibold', function () {
    $files = array_merge(
        glob(base_path('custom/theme/vani-base/{views,css,js}/{,*/,*/*/}*.{php,css,js}'), GLOB_BRACE) ?: [],
        glob(base_path('modules/Storefront/resources/views/{,*/,*/*/}*.blade.php'), GLOB_BRACE) ?: [],
        pluginGlob('Resources/views/{,*/,*/*/}*.blade.php', GLOB_BRACE),
        pluginGlob('public/{,*/}*.{css,js}', GLOB_BRACE),
    );
    $offenders = array_filter($files, fn (string $file): bool => preg_match('/\bfont-(thin|extralight|light|medium|bold|extrabold|black)\b|font-weight:\s*(?!400|600|inherit|normal)\w/', (string) file_get_contents($file)) === 1);

    expect($files)->not->toBeEmpty()
        ->and(array_values(array_map(fn (string $file): string => str_replace(base_path().'/', '', $file), $offenders)))->toBe([]);
});
