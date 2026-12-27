<?php

require_once __DIR__.'/../plugins.php';

/*
| Native storefront (storefront §6, R10): controller chỉ dùng tầng Application/Contracts, không chạm Persistence/Domain
| của module nào; view của theme không truy vấn DB.
*/

$modules = require __DIR__.'/../../config/modules.php';

arch('Controller storefront không dùng Persistence/Domain của module')
    ->expect('Modules\\Storefront\\Http\\Controllers')
    ->not->toUse(array_merge(...array_map(fn (string $module): array => ["Modules\\{$module}\\Persistence", "Modules\\{$module}\\Domain"], $modules)));

it('view của theme không truy vấn DB', function () {
    $offenders = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../custom/theme', FilesystemIterator::SKIP_DOTS)) as $file) {
        if (str_ends_with($file->getFilename(), '.blade.php') && preg_match('/DB::|::query\(|->get\(\)|Persistence\\\\/', (string) file_get_contents($file->getPathname())) === 1) {
            $offenders[] = $file->getFilename();
        }
    }

    expect($offenders)->toBe([]);
});

it('plugin và theme không dựng URL file gốc trên disk media: ảnh lấy qua MediaUrls/MediaDirectory (bản đã xử lý)', function () {
    $root = dirname(__DIR__, 2);
    $offenders = [];
    foreach (customRoots() as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$directory}", FilesystemIterator::SKIP_DOTS)) as $file) {
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
            if (preg_match('#/(Tests|tests|node_modules|dist|build)/#', $relative) === 1 || preg_match('/\.(php|js|ts|vue)$/', $relative) !== 1) {
                continue;
            }
            if (preg_match('/Storage::|asset\(\s*[\'"]\/?storage|[\'"`]\/storage\/|vanishop\.media\.disk/', (string) file_get_contents($file->getPathname())) === 1) {
                $offenders[] = $relative;
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('mọi slot storefront đã khai báo đều được theme vani-base render (khai báo = public API)', function () {
    $views = '';
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../custom/theme/vani-base/views', FilesystemIterator::SKIP_DOTS)) as $file) {
        $views .= file_get_contents($file->getPathname());
    }

    $slots = array_keys(array_filter(require __DIR__.'/../../modules/Storefront/hooks.php', fn (array $hook): bool => $hook['type'] === 'slot'));
    $missing = array_values(array_filter($slots, fn (string $slot): bool => ! str_contains($views, "name=\"{$slot}\"")));

    expect($missing)->toBe([]);
});

it('view storefront của plugin chỉ in dữ liệu: không gọi lớp Core, không @php, không đọc request/session (provider/khối dựng sẵn)', function () {
    $offenders = [];
    foreach (pluginGlob('Resources/views/{,*/,*/*/}*.blade.php', GLOB_BRACE) as $file) {
        $source = (string) file_get_contents($file);
        foreach (['Modules\\', '@php', 'request()', 'session('] as $needle) {
            if (str_contains($source, $needle)) {
                $offenders[] = str_replace(base_path().'/', '', $file).": {$needle}";
            }
        }
    }

    expect($offenders)->toBe([]);
});
