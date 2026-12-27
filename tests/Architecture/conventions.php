<?php

require_once __DIR__.'/../plugins.php';

/*
| Quét mã nguồn cho ModuleConventionsTest và PluginConventionsTest. File hỗ trợ, nạp bằng require_once.
*/

/** Lời gọi kiểm tra quyền: Gate, policy, hoặc service phân quyền theo nhóm cài đặt (`canManage`, `authorizeSave`). */
const AUTHORIZATION_CALL = '/Gate::(authorize|allows|denies|check|any|inspect)\(|\$this->authorize\(|->can\(|->cannot\(|->canManage\(|->authorizeSave\(/';

/** File khai class/interface/trait/enum (khác file route, hooks.php, config). */
const DECLARES_TYPE = '/^(?:final\s+|abstract\s+|readonly\s+)*(?:class|interface|trait|enum)\s+\w+/m';

/**
 * File PHP dưới một thư mục, bỏ test, view, bản dịch, migration.
 *
 * @return array<string, string> đường dẫn tương đối (từ thư mục đó) => nội dung
 */
function conventionSources(string $directory): array
{
    $root = (string) realpath($directory);
    $sources = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
        if (! str_ends_with($relative, '.php') || str_ends_with($relative, '.blade.php') || preg_match('#/(Tests|lang|migrations)/#', "/{$relative}") === 1) {
            continue;
        }
        $sources[$relative] = (string) file_get_contents($file->getPathname());
    }
    ksort($sources);

    return $sources;
}

/**
 * Thân method (tới dấu `}` đóng ở mức thụt lề của class).
 */
function methodBody(string $source, string $method): ?string
{
    if (preg_match('/function '.preg_quote($method, '/').'\(([^)]*)\)[^{]*\{/', $source, $match, PREG_OFFSET_CAPTURE) !== 1) {
        return null;
    }
    $start = $match[0][1] + strlen($match[0][0]);
    $end = strpos($source, "\n    }\n", $start);

    return substr($source, $start, $end === false ? null : $end - $start);
}

/**
 * Nội dung class mà một file tham chiếu bằng tên ngắn: theo `use` của file, không có thì cùng namespace. Chuỗi rỗng khi
 * class nằm ngoài `modules/`, thư mục plugin hoặc không tìm thấy.
 */
function referencedClassSource(string $source, string $shortName): string
{
    if (preg_match('/^use\s+([\w\\\\]+\\\\'.preg_quote($shortName, '/').')(?:\s+as\s+\w+)?;/m', $source, $import) === 1) {
        $class = $import[1];
    } elseif (preg_match('/^namespace\s+([\w\\\\]+);/m', $source, $namespace) === 1) {
        $class = $namespace[1].'\\'.$shortName;
    } else {
        return '';
    }
    $path = match (true) {
        str_starts_with($class, 'Modules\\') => base_path('modules/'.str_replace('\\', '/', substr($class, 8)).'.php'),
        str_starts_with($class, 'Plugin\\') => pluginClassFile($class),
        default => '',
    };

    return $path !== '' && is_file($path) ? (string) file_get_contents($path) : '';
}

/**
 * Action kiểm tra quyền: trong thân action, trong `authorize()` của FormRequest nó nhận (kể cả qua trait), hoặc trong
 * helper `$this->…()` của controller.
 */
function actionAuthorizes(string $controllerSource, string $action): bool
{
    $authorizes = fn (?string $body): bool => $body !== null && preg_match(AUTHORIZATION_CALL, $body) === 1;
    if (preg_match('/public function '.preg_quote($action, '/').'\(([^)]*)\)/', $controllerSource, $signature) !== 1) {
        return false;
    }
    $body = methodBody($controllerSource, $action);
    if ($authorizes($body)) {
        return true;
    }
    preg_match_all('/(\w+Request)\s+\$/', $signature[1], $requests);
    foreach ($requests[1] as $request) {
        $requestSource = referencedClassSource($controllerSource, $request);
        preg_match_all('/^\s+use\s+(\w+);/m', $requestSource, $traits);
        if ($authorizes(methodBody($requestSource, 'authorize'))
            || array_any($traits[1], fn (string $trait): bool => $authorizes(methodBody(referencedClassSource($requestSource, $trait), 'authorize')))) {
            return true;
        }
    }
    preg_match_all('/\$this->(\w+)\(/', (string) $body, $helpers);

    return array_any(array_unique($helpers[1]), fn (string $helper): bool => $authorizes(methodBody($controllerSource, $helper)));
}

/**
 * Tên ngắn của các class được class khác (Core, plugin, app) kế thừa.
 *
 * @return array<string, true>
 */
function extendedClassNames(): array
{
    $extended = [];
    foreach ([base_path('modules'), ...pluginPaths(), base_path('app')] as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php' && preg_match_all('/\bextends\s+\\\\?([\w\\\\]+)/', (string) file_get_contents($file->getPathname()), $matches) > 0) {
                foreach ($matches[1] as $parent) {
                    $extended[class_basename($parent)] = true;
                }
            }
        }
    }

    return $extended;
}

/**
 * @return array<string, string> đường dẫn (`<Plugin>/…`) => nội dung, của mọi plugin
 */
function pluginConventionSources(): array
{
    $sources = [];
    foreach (pluginPaths() as $plugin => $directory) {
        foreach (conventionSources($directory) as $path => $source) {
            $sources["{$plugin}/{$path}"] = $source;
        }
    }

    return $sources;
}
