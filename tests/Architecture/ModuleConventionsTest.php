<?php

/*
| Quy ước backend của module (.ai/conventions/backend.md, .ai/rules/modules.md) trước đây chỉ dựa vào review:
| - `declare(strict_types=1);` trong mọi file class của module;
| - class cụ thể `final` mặc định (trừ class được class khác trong repo kế thừa);
| - action Admin bắt đầu bằng kiểm tra quyền — trực tiếp (`Gate::authorize`, `abort_unless(Gate::allows…)`), qua
|   `authorize()` của FormRequest (kể cả trait như `AuthorizesCatalogManage`), qua helper private của controller, hoặc qua
|   service phân quyền theo nhóm cài đặt (`canManage`, `authorizeSave`).
*/

/** Action Admin không cần quyền module: chỉ cần đăng nhập (hoặc là trang đăng nhập/khôi phục mật khẩu). */
const ADMIN_ACTIONS_WITHOUT_PERMISSION = [
    'Identity/Http/Controllers/Admin/StaffSessionController.php' => '*', // đăng nhập/đăng xuất
    'Identity/Http/Controllers/Admin/StaffPasswordController.php' => '*', // quên mật khẩu, lời mời (chưa đăng nhập)
    'Identity/Http/Controllers/Admin/ProfileController.php' => '*', // hồ sơ của chính nhân viên
    'Identity/Http/Controllers/Admin/AdminLocaleController.php' => '*', // ngôn ngữ Admin của chính nhân viên
    'Storefront/Http/Controllers/Admin/BuilderController.php' => 'home', // chỉ chuyển hướng sang trang có kiểm quyền
];

const AUTHORIZATION_CALL = '/Gate::(authorize|allows|denies|check|any|inspect)\(|\$this->authorize\(|->can\(|->cannot\(|->canManage\(|->authorizeSave\(/';

/**
 * @return array<string, string> đường dẫn tương đối (từ modules/) => nội dung, bỏ test, view, bản dịch, migration
 */
function moduleSources(): array
{
    $root = realpath(__DIR__.'/../../modules');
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

it('mọi file class của module khai báo strict_types', function () {
    // File route, hooks.php, helpers.php là file khai báo (không class) — theo quy ước hiện có, không bắt buộc.
    $declaresType = fn (string $source): bool => preg_match('/^(?:final\s+|abstract\s+|readonly\s+)*(?:class|interface|trait|enum)\s+\w+/m', $source) === 1;
    $missing = array_keys(array_filter(moduleSources(), fn (string $source): bool => $declaresType($source) && ! str_contains($source, 'declare(strict_types=1);')));

    expect($missing)->toBe([]);
});

it('class cụ thể trong module là final, trừ class được class khác kế thừa', function () {
    $extended = [];
    foreach ([base_path('modules'), base_path('custom/plugin'), base_path('app')] as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php' && preg_match_all('/\bextends\s+\\\\?([\w\\\\]+)/', (string) file_get_contents($file->getPathname()), $matches) > 0) {
                foreach ($matches[1] as $parent) {
                    $extended[class_basename($parent)] = true;
                }
            }
        }
    }

    $offenders = [];
    foreach (moduleSources() as $path => $source) {
        if (preg_match('/^(?:readonly\s+)?class\s+(\w+)/m', $source, $match) === 1 && ! isset($extended[$match[1]])) {
            $offenders[] = "{$path} {$match[1]}";
        }
    }

    expect($offenders)->toBe([]);
});

it('action Admin kiểm tra quyền (trực tiếp, FormRequest, helper hoặc service phân quyền)', function () {
    $sources = moduleSources();
    /** @var array<string, string> $classes tên class => nội dung (để đọc FormRequest và trait) */
    $classes = [];
    foreach ($sources as $source) {
        if (preg_match('/^(?:final\s+|abstract\s+|readonly\s+)*(?:class|trait)\s+(\w+)/m', $source, $match) === 1) {
            $classes[$match[1]] = $source;
        }
    }
    $authorizes = function (?string $body): bool {
        return $body !== null && preg_match(AUTHORIZATION_CALL, $body) === 1;
    };
    $requestAuthorizes = function (string $request) use ($classes, $authorizes): bool {
        $source = $classes[$request] ?? null;
        if ($source === null) {
            return false;
        }
        if ($authorizes(methodBody($source, 'authorize'))) {
            return true;
        }
        preg_match_all('/^\s+use\s+(\w+);/m', $source, $traits);

        return array_any($traits[1], fn (string $trait): bool => $authorizes(methodBody($classes[$trait] ?? '', 'authorize')));
    };

    $offenders = [];
    foreach ($sources as $path => $source) {
        if (! str_contains($path, '/Http/Controllers/Admin/')) {
            continue;
        }
        $allowed = ADMIN_ACTIONS_WITHOUT_PERMISSION[$path] ?? null;
        preg_match_all('/public function (\w+)\(([^)]*)\)/', $source, $actions, PREG_SET_ORDER);
        foreach ($actions as [, $action, $parameters]) {
            if ($action === '__construct' || $allowed === '*' || $allowed === $action) {
                continue;
            }
            $body = methodBody($source, $action);
            preg_match_all('/(\w+Request)\s+\$/', $parameters, $requests);
            preg_match_all('/\$this->(\w+)\(/', (string) $body, $helpers);
            $ok = $authorizes($body)
                || array_any($requests[1], $requestAuthorizes)
                || array_any(array_unique($helpers[1]), fn (string $helper): bool => $authorizes(methodBody($source, $helper)));
            if (! $ok) {
                $offenders[] = "{$path}::{$action}";
            }
        }
    }

    expect($offenders)->toBe([]);
});
