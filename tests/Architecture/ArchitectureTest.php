<?php

/*
| Architecture rules — docs/01-principles/architecture-rules.md
*/

require_once __DIR__.'/plugin-api.php';

$modules = require __DIR__.'/../../config/modules.php';

/** Nợ đã biết của R29 (xử lý ở đợt refactor vòng 0): danh sách chỉ được ngắn lại. */
const RING0_COMMERCE_DEBT = [];

arch('R4: Core không phụ thuộc Plugin')
    ->expect('Modules')
    ->not->toUse('Plugin');

arch('R4: seeder của dự án không phụ thuộc Plugin (dữ liệu demo của plugin nằm trong plugin — DemoContent)')
    ->expect('Database\\Seeders')
    ->not->toUse('Plugin');

arch('R5: plugin không dùng seeder của dự án (chỉ DemoContent, DemoStore)')
    ->expect('Plugin')
    ->not->toUse('Database\\Seeders');

arch('R4: app/ không phụ thuộc Plugin')
    ->expect('App')
    ->not->toUse('Plugin');

foreach ($modules as $module) {
    arch("R8: Domain của {$module} không phụ thuộc framework/hạ tầng")
        ->expect("Modules\\{$module}\\Domain")
        ->not->toUse(['Illuminate\\Database', 'Illuminate\\Support\\Facades', 'Illuminate\\Http', 'Inertia']);

    arch("R9: Controller của {$module} không chứa logic persistence trực tiếp qua DB facade")
        ->expect("Modules\\{$module}\\Http\\Controllers")
        ->not->toUse('Illuminate\\Support\\Facades\\DB');
}

// Vòng 0 (microkernel, ADR-029) không biết thương mại: không dùng module nào ngoài vòng 0, kể cả Contracts/Events.
// Test của vòng 0 được dùng helper/fixture thương mại để kiểm tra tích hợp.
$ring0 = ['Shared', 'Identity', 'Extension'];
$commerce = array_map(fn (string $module): string => "Modules\\{$module}", array_values(array_diff($modules, $ring0)));
foreach ($ring0 as $module) {
    arch("R29: vòng 0 {$module} không phụ thuộc module thương mại")
        ->expect("Modules\\{$module}")
        ->not->toUse($commerce)
        ->ignoring("Modules\\{$module}\\Tests");
}

// arch() của Pest chỉ xét class: file route, file hook không được kiểm. Quét token tên class
// trong mọi file .php của vòng 0 để ranh giới R29 không phụ thuộc loại file.
it('R29: mọi file PHP của vòng 0 (kể cả file hàm, route, hook) không tham chiếu module thương mại', function () use ($ring0, $modules) {
    $commerceModules = array_values(array_diff($modules, $ring0));
    $offenders = [];
    foreach ($ring0 as $module) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path("modules/{$module}"), FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = (string) $file;
            if (! str_ends_with($path, '.php') || str_ends_with($path, '.blade.php') || str_contains($path, '/Tests/')) {
                continue;
            }
            foreach (token_get_all((string) file_get_contents($path)) as $token) {
                if (! is_array($token) || ! in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
                    continue;
                }
                $segments = explode('\\', ltrim($token[1], '\\'));
                if ($segments[0] === 'Modules' && in_array($segments[1] ?? '', $commerceModules, true)) {
                    $offenders[] = substr($path, strlen(base_path()) + 1).":{$token[2]} {$token[1]}";
                }
            }
        }
    }

    expect($offenders)->toBe(RING0_COMMERCE_DEBT);
});

// Plugin chỉ được dùng Contracts/, Events/ và PluginServiceProvider — không dùng tầng nội bộ của module.
// Ngoại lệ có chủ đích: Modules\Shared\Domain\Money là value object của shared kernel, mọi contract
// (PaymentGateway, ShippingCarrier, Promotion…) đều dùng nên plugin phải dùng được.
$pluginForbiddenLayers = [];
foreach ($modules as $module) {
    foreach (['Application', 'Persistence', 'Infrastructure', 'Domain'] as $layer) {
        if ($module === 'Shared' && $layer === 'Domain') {
            continue;
        }
        $pluginForbiddenLayers[] = "Modules\\{$module}\\{$layer}";
    }
}

arch('R5: Plugin chỉ dùng API public của Core')
    ->expect('Plugin')
    ->not->toUse($pluginForbiddenLayers);

// Danh sách cấm theo tầng ở trên để lọt class ngoài 4 tầng đó (Support, Facades, Http…). Kiểm theo danh sách cho phép:
// class #[PluginApi] (ADR-048 — Contracts/Events còn lại là API giữa module), Testing, Shared\Domain,
// PluginServiceProvider và PLUGIN_PUBLIC_SUPPORT (đều có trong plugin-api.snapshot).
it('R5: plugin chỉ tham chiếu class Core thuộc API cho plugin (danh sách cho phép)', function () {
    $pluginApi = pluginApiClasses();
    $offenders = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('custom/plugin'), FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = (string) $file;
        if (! str_ends_with($path, '.php') || str_ends_with($path, '.blade.php') || str_contains($path, '/Tests/')) {
            continue;
        }
        foreach (token_get_all((string) file_get_contents($path)) as $token) {
            if (! is_array($token) || ! in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
                continue;
            }
            $name = ltrim($token[1], '\\');
            if (! str_starts_with($name, 'Modules\\')
                || isset($pluginApi[$name])
                || preg_match('/^Modules\\\\\w+\\\\Testing(\\\\|$)/', $name) === 1
                || str_starts_with($name, 'Modules\\Shared\\Domain\\')
                || $name === 'Modules\\Extension\\PluginServiceProvider'
                || in_array($name, PLUGIN_PUBLIC_SUPPORT, true)) {
                continue;
            }
            $offenders[] = substr($path, strlen(base_path()) + 1).":{$token[2]} {$name}";
        }
    }

    expect($offenders)->toBe([]);
});

// Module chỉ gọi Contracts/Events của module khác: tests/Architecture/ModuleBoundaryTest.php (M4 — mọi module, mọi tầng).

arch('R12: Checkout không gọi HTTP ra ngoài (tích hợp đi qua outbox)')
    ->expect('Modules\\Checkout')
    ->not->toUse('Illuminate\\Support\\Facades\\Http');

arch('Class của module dùng strict types')
    ->expect('Modules')
    ->toUseStrictTypes()
    ->ignoring('Modules\\Extension\\Tests');

arch('Không dùng hàm debug')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

it('Tag extension point chỉ được định nghĩa trong Contracts (plugin tham chiếu được, R5)', function () {
    $offenders = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('modules')));
    foreach ($files as $file) {
        $path = (string) $file;
        if (! str_ends_with($path, '.php') || str_contains($path, '/Contracts/') || str_contains($path, '/Tests/')) {
            continue;
        }
        if (preg_match("/const\\s+[A-Z_]*TAG\\s*=\\s*'vani\\./", (string) file_get_contents($path)) === 1) {
            $offenders[] = str_replace(base_path().'/', '', $path);
        }
    }

    expect($offenders)->toBe([]);
});

it('ADR-037: hàm toàn cục chỉ ở modules/helpers.php (danh sách đóng) và chỉ view Blade gọi; class PHP dùng LocalizedUrls/Phones/StoreClock/MoneyFormatter hoặc contract', function () {
    $allowed = ['vani_date', 'vani_number', 'vani_phone', 'vani_route'];
    preg_match_all('/function (\w+)\(/', (string) file_get_contents(base_path('modules/helpers.php')), $declared);
    sort($declared[1]);
    $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);
    $offenders = [];
    foreach (['modules', 'custom', 'app', 'resources/views', 'database'] as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory), FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = (string) $file;
            if (! str_ends_with($path, '.php') || str_contains($path, '/node_modules/')) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($path, strlen(base_path()) + 1));
            if ($relative === 'modules/helpers.php') {
                continue;
            }
            $source = (string) file_get_contents($path);
            $isView = str_ends_with($path, '.blade.php');
            preg_match_all('/\bvani_[a-z_]+(?=\()/', $source, $calls);
            if (basename($path) === 'helpers.php' || array_diff($calls[0], $isView ? $allowed : []) !== [] || ($isView && str_contains($source, 'LocalizedUrls'))) {
                $offenders[] = $relative;
            }
        }
    }

    expect($offenders)->toBe([])
        ->and($declared[1])->toBe($allowed)
        ->and($composer['autoload']['files'] ?? [])->toBe(['modules/helpers.php']);
});
