<?php

require_once __DIR__.'/../plugins.php';

/*
| Ranh giới module (R7, R11).
|
| Quét token tên class trong mọi file .php (class, route, hook, helper) — không chỉ class như arch() của Pest.
|   M4/R7: module chỉ dùng Contracts/Events của module thương mại khác (mọi module, mọi tầng kể cả Http).
|   M1:    module chỉ dùng Contracts của module đứng TRƯỚC nó trong config/modules.php; Events nghe được từ mọi module.
|   M5/R11: bảng thuộc module/plugin tạo ra nó (Schema::create); module/plugin khác không DB::table/join/exists: bảng đó.
*/

const BOUNDARY_RING0 = ['Shared', 'Identity', 'Extension'];

/** Nợ đã biết của M1 — chỉ được ngắn lại (Identity→AdminNavigation đã trả ở C1, 0.5.3). */
const MODULE_ORDER_DEBT = [];

/**
 * @return iterable<string> đường dẫn file .php (không gồm Blade, Tests)
 */
function boundaryFiles(string $directory): iterable
{
    if (! is_dir($directory)) {
        return;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = (string) $file;
        if (str_ends_with($path, '.php') && ! str_ends_with($path, '.blade.php') && ! str_contains($path, '/Tests/')) {
            yield $path;
        }
    }
}

/**
 * Tham chiếu `Modules\<Module>\<Layer>\...` trong file: [module, phần sau module, dòng].
 *
 * @return list<array{0: string, 1: string, 2: int}>
 */
function boundaryReferences(string $path): array
{
    $references = [];
    foreach (token_get_all((string) file_get_contents($path)) as $token) {
        if (! is_array($token) || ! in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
            continue;
        }
        $segments = explode('\\', ltrim($token[1], '\\'));
        if ($segments[0] === 'Modules' && count($segments) >= 3) {
            $references[] = [$segments[1], implode('\\', array_slice($segments, 2)), $token[2]];
        }
    }

    return $references;
}

function boundaryRelative(string $path): string
{
    return substr($path, strlen(base_path()) + 1);
}

it('M4/R7: module chỉ dùng Contracts/Events của module thương mại khác (mọi module, mọi tầng)', function () {
    $modules = require base_path('config/modules.php');
    $commerce = array_values(array_diff($modules, BOUNDARY_RING0));
    $offenders = [];
    foreach ($modules as $module) {
        foreach (boundaryFiles(base_path("modules/{$module}")) as $path) {
            foreach (boundaryReferences($path) as [$target, $rest, $line]) {
                $layer = explode('\\', $rest)[0];
                if ($target !== $module && in_array($target, $commerce, true) && ! in_array($layer, ['Contracts', 'Events'], true)) {
                    $offenders[] = boundaryRelative($path).":{$line} Modules\\{$target}\\{$rest}";
                }
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('M1: module chỉ dùng Contracts của module đứng trước trong config/modules.php (Events thì từ mọi module)', function () {
    $modules = require base_path('config/modules.php');
    $position = array_flip($modules);
    $found = [];
    $where = [];
    foreach ($modules as $module) {
        foreach (boundaryFiles(base_path("modules/{$module}")) as $path) {
            foreach (boundaryReferences($path) as [$target, $rest, $line]) {
                if (! isset($position[$target]) || $position[$target] <= $position[$module] || str_starts_with($rest, 'Events\\')) {
                    continue;
                }
                $key = "{$module} -> {$target}\\{$rest}";
                $found[$key] = true;
                $where[$key] = boundaryRelative($path).":{$line}";
            }
        }
    }

    $new = array_values(array_diff(array_keys($found), MODULE_ORDER_DEBT));
    expect(array_map(fn (string $key): string => "{$key} ({$where[$key]})", $new))->toBe([])
        ->and(array_values(array_diff(MODULE_ORDER_DEBT, array_keys($found))))->toBe([], 'Nợ đã trả — xoá khỏi MODULE_ORDER_DEBT.');
});

it('M5/R11: chỉ module/plugin sở hữu bảng mới truy vấn bảng đó', function () {
    $owners = [];
    $sources = [];
    foreach (glob(base_path('modules/*'), GLOB_ONLYDIR) as $directory) {
        $sources['module:'.basename($directory)] = $directory;
    }
    foreach (pluginPaths() as $directory) {
        $sources['plugin:'.basename($directory)] = $directory;
    }
    foreach ($sources as $owner => $directory) {
        foreach (boundaryFiles($directory) as $path) {
            if (str_contains($path, 'migrations/')) {
                preg_match_all("/Schema::create\\(\\s*'(\\w+)'/", (string) file_get_contents($path), $matches);
                foreach ($matches[1] as $table) {
                    $owners[$table] = $owner;
                }
            }
        }
    }
    expect($owners)->not->toBeEmpty();

    $offenders = [];
    foreach ($sources as $owner => $directory) {
        foreach (boundaryFiles($directory) as $path) {
            if (str_contains($path, 'migrations/') || str_contains($path, '/Database/')) {
                continue;
            }
            $code = (string) file_get_contents($path);
            preg_match_all("/(?:DB::table|join|leftJoin|rightJoin|from|whereExists)\\(\\s*'(\\w+)'|(?:exists|unique):(\\w+)|Rule::(?:exists|unique)\\(\\s*'(\\w+)'/", $code, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $table = $match[1] ?: ($match[2] ?? '') ?: ($match[3] ?? '');
                if (isset($owners[$table]) && $owners[$table] !== $owner) {
                    $offenders[] = boundaryRelative($path)." {$table} (của {$owners[$table]})";
                }
            }
        }
    }

    expect(array_values(array_unique($offenders)))->toBe([]);
});

/**
 * Điểm mở rộng và hook hiện chỉ plugin tuỳ chọn (custom/plugin) dùng. Core chạy một mình không thấy nơi dùng nên khai ở đây;
 * khi có mã plugin tuỳ chọn, test kiểm danh sách khớp thực tế: mục không còn ai dùng phải gỡ (kèm điểm mở rộng thừa, ADR-055).
 */
const CONTRACTS_USED_BY_OPTIONAL_PLUGINS = [
    'Modules\\Catalog\\Contracts\\ImageFormat', 'Modules\\Catalog\\Contracts\\VideoDriver',
    'Modules\\Extension\\Contracts\\DashboardWidget', 'Modules\\Extension\\Contracts\\ReportProvider',
    'Modules\\Inventory\\Contracts\\BackorderPolicy', 'Modules\\Inventory\\Contracts\\StockPageLink',
    'Modules\\Ordering\\Contracts\\OrderRiskSignal', 'Modules\\Pricing\\Contracts\\BulkPriceMode',
    'Modules\\Pricing\\Contracts\\PriceRounding', 'Modules\\Promotion\\Contracts\\PromotionRule',
];

const HOOKS_USED_BY_OPTIONAL_PLUGINS = [
    'vani.checkout.after_validate', 'vani.checkout.before_validate', 'vani.checkout.context', 'vani.fulfillment.before_push',
    'vani.inventory.low_stock_threshold', 'vani.order.before_confirm', 'vani.order.before_create', 'vani.pricing.bulk.warnings_batch',
    'vani.pricing.unit_costs', 'vani.service.checkout.totals', 'vani.service.notification.request', 'vani.storefront.structured_data.product',
];

/** @return list<string> thư mục plugin hệ thống, hoặc plugin tuỳ chọn */
function boundaryPluginPaths(bool $optional): array
{
    return array_values(array_filter(pluginPaths(), fn (string $path): bool => str_contains($path, '/custom/plugin/') === $optional));
}

it('P4/R26: mỗi điểm mở rộng có TAG có bộ contract test trong Testing/ và ít nhất một implementation chạy bộ đó', function () {
    $missing = [];
    $onlyOptional = [];
    $read = function (array $roots): string {
        $tests = '';
        foreach ($roots as $root) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
                if (str_ends_with((string) $file, 'Test.php')) {
                    $tests .= file_get_contents((string) $file);
                }
            }
        }

        return $tests;
    };
    $tests = $read([base_path('modules'), ...boundaryPluginPaths(optional: false), base_path('tests')]);
    $optionalTests = $read(boundaryPluginPaths(optional: true));
    foreach (glob(base_path('modules/*/Contracts/*.php')) ?: [] as $path) {
        $module = basename(dirname($path, 2));
        $name = basename($path, '.php');
        $interface = "Modules\\{$module}\\Contracts\\{$name}";
        // Chỉ interface tự khai báo TAG (CartContentRule kế thừa TAG của PromotionRule — dùng chung bộ test).
        if (! interface_exists($interface) || ! (new ReflectionClass($interface))->hasConstant('TAG')
            || (new ReflectionClass($interface))->getReflectionConstant('TAG')->getDeclaringClass()->getName() !== $interface) {
            continue;
        }
        $suite = "Modules\\{$module}\\Testing\\{$name}Contract";
        if (! class_exists($suite)) {
            $missing[] = "{$interface}: thiếu {$suite}";
        } elseif (! str_contains($tests, "{$name}Contract::define(")) {
            if (str_contains($optionalTests, "{$name}Contract::define(")) {
                $onlyOptional[] = $interface;
            } elseif (hasOptionalPlugins() || ! in_array($interface, CONTRACTS_USED_BY_OPTIONAL_PLUGINS, true)) {
                $missing[] = "{$interface}: chưa implementation nào chạy {$name}Contract::define()";
            }
        }
    }

    expect($missing)->toBe([]);
    if (hasOptionalPlugins()) {
        expect($onlyOptional)->toEqualCanonicalizing(CONTRACTS_USED_BY_OPTIONAL_PLUGINS);
    }
});

/**
 * Hook `filter`/`validate`/slot Admin chưa có listener trong repo, Owner cho giữ (ADR-055 §4) — chỉ được ngắn lại. Thêm hook
 * mới thì kèm Core hoặc plugin dùng nó, không thêm vào đây.
 */
const HOOKS_WITHOUT_LISTENER = [
    'vani.cart.validate_line', 'vani.catalog.listing.query', 'vani.checkout.payment_methods', 'vani.checkout.shipping_options',
    'vani.integration.order_payload', 'vani.payment.before_refund', 'vani.product.before_save', 'vani.returns.before_approve',
    'vani.service.customer.profile_attributes', 'vani.service.fulfillment.shipment_data',
];

it('R26: mỗi hook của Core có ít nhất một listener thật trong Core hoặc plugin (slot storefront: StorefrontTest kiểm theme có vẽ)', function () {
    $read = function (array $roots): string {
        $listeners = '';
        foreach ($roots as $root) {
            foreach (boundaryFiles($root) as $path) {
                $listeners .= file_get_contents($path);
            }
        }

        return $listeners;
    };
    $listeners = $read([base_path('modules'), ...boundaryPluginPaths(optional: false)]);
    $optionalListeners = $read(boundaryPluginPaths(optional: true));
    $unused = [];
    $onlyOptional = [];
    foreach (glob(base_path('modules/*/hooks.php')) ?: [] as $file) {
        foreach (require $file as $name => $hook) {
            $storefrontSlot = $hook['type'] === 'slot' && str_starts_with($name, 'vani.storefront.');
            $pattern = '/\bon(Filter|Validate|Slot)\(\s*\''.preg_quote($name, '/').'\'/';
            if ($storefrontSlot || preg_match($pattern, $listeners) === 1) {
                continue;
            }
            if (preg_match($pattern, $optionalListeners) === 1) {
                $onlyOptional[] = $name;
            } elseif (hasOptionalPlugins() || ! in_array($name, HOOKS_USED_BY_OPTIONAL_PLUGINS, true)) {
                $unused[] = $name;
            }
        }
    }
    sort($unused);

    expect($unused)->toBe(HOOKS_WITHOUT_LISTENER);
    if (hasOptionalPlugins()) {
        expect($onlyOptional)->toEqualCanonicalizing(HOOKS_USED_BY_OPTIONAL_PLUGINS);
    }
});

it('C1: module thương mại chỉ dùng API khai báo của Identity/Extension (Contracts, Events, Facades, Domain value type), không dùng Model của Shared (settings, pháp nhân)', function () {
    $modules = require base_path('config/modules.php');
    $offenders = [];
    foreach (array_diff($modules, BOUNDARY_RING0) as $module) {
        foreach (boundaryFiles(base_path("modules/{$module}")) as $path) {
            foreach (boundaryReferences($path) as [$target, $rest, $line]) {
                $layer = explode('\\', $rest)[0];
                if (in_array($target, ['Identity', 'Extension'], true) && ! in_array($layer, ['Contracts', 'Events', 'Facades', 'Domain', 'Testing', 'PluginServiceProvider'], true)) {
                    $offenders[] = boundaryRelative($path).":{$line} Modules\\{$target}\\{$rest}";
                }
                // Tenancy gộp vào Shared (ADR-055): bảng settings vẫn chỉ đọc/ghi qua Settings.
                if ($target === 'Shared' && str_starts_with($rest, 'Persistence\\Models\\')) {
                    $offenders[] = boundaryRelative($path).":{$line} Modules\\{$target}\\{$rest}";
                }
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('R9/D4: controller (Core và plugin) không tự truy vấn — không ::query(), DB::, gọi truy vấn tĩnh trên model (type-hint model cho route binding, hàm tiện ích tĩnh vẫn được)', function () {
    $offenders = [];
    foreach ([...(glob(base_path('modules/*/Http/Controllers')) ?: []), ...pluginGlob('Http/Controllers')] as $directory) {
        foreach (boundaryFiles($directory) as $path) {
            $code = (string) file_get_contents($path);
            preg_match_all('/^use ((?:Modules|Plugin)\\\\\w+\\\\Persistence\\\\(?:Models\\\\)?(\w+));/m', $code, $models);
            $patterns = ['/::query\(\)/', '/\bDB::/', '/->newQuery\(\)/'];
            foreach ($models[2] as $model) {
                $patterns[] = '/\b'.$model.'::(query|where\w*|find\w*|first\w*|all|create|update\w*|insert\w*|upsert|destroy|count|pluck|with|withCount|latest|oldest|orderBy\w*|select\w*|exists|doesntExist|sum|max|min|avg)\(/';
            }
            foreach ($patterns as $pattern) {
                if (preg_match_all($pattern, $code, $matches, PREG_OFFSET_CAPTURE) > 0) {
                    foreach ($matches[0] as [$text, $offset]) {
                        $offenders[] = boundaryRelative($path).':'.(substr_count(substr($code, 0, $offset), "\n") + 1)." {$text}";
                    }
                }
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('R9: controller (Core và plugin) không ghi model và không mở transaction — phần ghi ở service của Application', function () {
    $writes = '/->(?:update|forceFill|fill|create|insert|upsert|updateOrCreate|increment|decrement)\(\[|->(?:save|delete|forceDelete|restore)\(\)|\bDB::(?:transaction|beginTransaction)\(/';
    $offenders = [];
    foreach ([...(glob(base_path('modules/*/Http/Controllers')) ?: []), ...pluginGlob('Http/Controllers')] as $directory) {
        foreach (boundaryFiles($directory) as $path) {
            $code = (string) file_get_contents($path);
            preg_match_all($writes, $code, $matches, PREG_OFFSET_CAPTURE);
            foreach ($matches[0] as [$text, $offset]) {
                $offenders[] = boundaryRelative($path).':'.(substr_count(substr($code, 0, $offset), "\n") + 1)." {$text}";
            }
        }
    }

    expect($offenders)->toBe([]);
});

/** Tham chiếu ngược chiều được giữ (kèm lý do) — chỉ được ngắn lại. */
const INNER_LAYER_EXCEPTIONS = [
    'modules/Catalog/Persistence/Models/Media.php -> Application\\Media\\ImageCache' => 'url()/srcset() là lối tắt đọc cho view và Presenter; bỏ thì mọi nơi in ảnh phải tự gọi ImageCache',
];

it('bounded-contexts §4: phụ thuộc trong module/plugin đi một chiều Http → Application → Domain, Persistence → Domain', function () {
    $forbidden = [
        'Domain' => ['Application', 'Http', 'Persistence', 'Console'],
        'Persistence' => ['Application', 'Http', 'Console'],
        'Application' => ['Http', 'Console'],
        'Contracts' => ['Application', 'Http', 'Persistence', 'Console'],
        'Events' => ['Application', 'Http', 'Persistence', 'Console'],
    ];
    $found = [];
    foreach ([...(glob(base_path('modules/*'), GLOB_ONLYDIR) ?: []), ...array_values(pluginPaths())] as $directory) {
        $owner = (str_contains($directory, '/custom/') ? 'Plugin' : 'Modules').'\\'.basename($directory).'\\';
        foreach ($forbidden as $layer => $outer) {
            foreach (boundaryFiles("{$directory}/{$layer}") as $path) {
                foreach (token_get_all((string) file_get_contents($path)) as $token) {
                    if (! is_array($token) || ! in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
                        continue;
                    }
                    $name = ltrim($token[1], '\\');
                    if (str_starts_with($name, $owner) && in_array(explode('\\', $name)[2] ?? '', $outer, true)) {
                        $found[boundaryRelative($path).' -> '.substr($name, strlen($owner))] = true;
                    }
                }
            }
        }
    }

    expect(array_values(array_diff(array_keys($found), array_keys(INNER_LAYER_EXCEPTIONS))))->toBe([])
        ->and(array_values(array_diff(array_keys(INNER_LAYER_EXCEPTIONS), array_keys($found))))->toBe([], 'Đã hết — xoá khỏi INNER_LAYER_EXCEPTIONS.');
});

it('D5: mỗi module có README.md liệt kê đủ bảng sở hữu (không lệch khỏi migration)', function () {
    $modules = require base_path('config/modules.php');
    $problems = [];
    foreach ($modules as $module) {
        $readme = base_path("modules/{$module}/README.md");
        if (! is_file($readme)) {
            $problems[] = "{$module}: thiếu README.md";

            continue;
        }
        $content = (string) file_get_contents($readme);
        foreach (glob(base_path("modules/{$module}/Persistence/Database/migrations/*.php")) ?: [] as $migration) {
            preg_match_all("/Schema::create\\(\\s*'(\\w+)'/", (string) file_get_contents($migration), $matches);
            foreach ($matches[1] as $table) {
                if (! str_contains($content, "`{$table}`")) {
                    $problems[] = "{$module}: README thiếu bảng `{$table}`";
                }
            }
        }
    }

    expect($problems)->toBe([]);
});
