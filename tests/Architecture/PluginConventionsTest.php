<?php

require_once __DIR__.'/conventions.php';

/*
| Quy tắc cho người viết plugin (docs/05-plugin/plugin-system.md §10, .ai/rules/plugins.md) trước đây chỉ dựa vào review:
| - có README đặc tả (§10.5);
| - implement contract Core có bộ contract test (`Modules\*\Testing\<Interface>Contract`) thì gọi `…Contract::define()` trong
|   Tests của plugin (§10.4, R26);
| - quy ước code như Core: file class có `strict_types`, class cụ thể `final` (trừ lớp cha);
| - action của route Admin (`Http/routes/admin*.php`) kiểm tra quyền.
*/

/**
 * @return list<string> thư mục plugin (tên ngắn)
 */
function pluginDirectories(): array
{
    return array_keys(pluginPaths());
}

it('mỗi plugin có README đặc tả', function () {
    $missing = array_values(array_filter(pluginDirectories(), fn (string $plugin): bool => ! is_file(pluginPaths()[$plugin].'/README.md')));

    expect($missing)->toBe([]);
});

it('plugin implement contract Core có bộ contract test thì chạy bộ đó', function () {
    $contracts = [];
    foreach (glob(base_path('modules/*/Testing/*Contract.php')) ?: [] as $path) {
        $contracts[basename($path, 'Contract.php')] = true;
    }

    $missing = [];
    foreach (pluginDirectories() as $plugin) {
        $tests = implode("\n", array_map(fn (string $path): string => (string) file_get_contents($path), glob(pluginPaths()[$plugin].'/Tests/*/*.php') ?: []));
        foreach (conventionSources(pluginPaths()[$plugin]) as $source) {
            if (preg_match('/^(?:final\s+)?(?:readonly\s+)?class\s+\w+[^{]*?\bimplements\s+([^{]+)/m', $source, $match) !== 1) {
                continue;
            }
            foreach (array_map(trim(...), explode(',', $match[1])) as $interface) {
                $short = class_basename($interface);
                $fromCore = preg_match('/^use\s+Modules\\\\[\w\\\\]+\\\\'.preg_quote($short, '/').';/m', $source) === 1;
                if ($fromCore && isset($contracts[$short]) && ! str_contains($tests, "{$short}Contract::define(")) {
                    $missing[] = "{$plugin}: {$short}";
                }
            }
        }
    }

    expect(array_values(array_unique($missing)))->toBe([]);
});

it('file class của plugin có strict_types; class cụ thể là final, trừ lớp cha', function () {
    $extended = extendedClassNames();
    $offenders = [];
    foreach (pluginConventionSources() as $path => $source) {
        if (preg_match(DECLARES_TYPE, $source) === 1 && ! str_contains($source, 'declare(strict_types=1);')) {
            $offenders[] = "{$path} strict_types";
        }
        if (preg_match('/^(?:readonly\s+)?class\s+(\w+)/m', $source, $match) === 1 && ! isset($extended[$match[1]])) {
            $offenders[] = "{$path} final";
        }
    }

    expect($offenders)->toBe([]);
});

it('action của route Admin trong plugin kiểm tra quyền', function () {
    $offenders = [];
    foreach (pluginGlob('Http/routes/admin*.php') as $routes) {
        $source = (string) file_get_contents($routes);
        preg_match_all('/\[(\w+)::class,\s*\'(\w+)\'\]/', $source, $actions, PREG_SET_ORDER);
        foreach ($actions as [, $controller, $action]) {
            $controllerSource = referencedClassSource($source, $controller);
            if (! actionAuthorizes($controllerSource, $action)) {
                $offenders[] = str_replace(base_path().'/', '', $routes)." {$controller}::{$action}";
            }
        }
    }

    expect(array_values(array_unique($offenders)))->toBe([]);
});

it('ADR-063: build quét cả hai thư mục plugin (thiếu một thì trang hoặc style của plugin mất mà build vẫn xanh)', function () {
    $files = [base_path('resources/css/admin.css'), base_path('resources/js/admin.ts'), base_path('resources/js/admin/Components/RichTextField.vue'),
        base_path('tsconfig.json'), ...(glob(base_path('custom/theme/*/css/app.css')) ?: [])];
    $missing = [];
    foreach ($files as $file) {
        preg_match_all('#[\'"]([^\'"\n]*/)?(plugin|plugin-base)(/\*/[^\'"\n]*)[\'"]#', $source = (string) file_get_contents($file), $patterns, PREG_SET_ORDER);
        expect($patterns)->not->toBeEmpty(basename($file).' không quét plugin nào?');
        foreach ($patterns as [, $prefix, $directory, $rest]) {
            $other = $prefix.($directory === 'plugin' ? 'plugin-base' : 'plugin').$rest;
            if (! str_contains($source, $other)) {
                $missing[] = str_replace(base_path().'/', '', $file).": {$other}";
            }
        }
    }

    expect($missing)->toBe([]);
});
