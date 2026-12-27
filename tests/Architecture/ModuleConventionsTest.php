<?php

require_once __DIR__.'/conventions.php';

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
    'Identity/Http/Controllers/Admin/StaffPhoneSessionController.php' => '*', // đăng nhập bằng mã (chưa đăng nhập)
    'Identity/Http/Controllers/Admin/StaffPasswordController.php' => '*', // quên mật khẩu, lời mời (chưa đăng nhập)
    'Identity/Http/Controllers/Admin/ProfileController.php' => '*', // hồ sơ của chính nhân viên
    'Identity/Http/Controllers/Admin/AdminLocaleController.php' => '*', // ngôn ngữ Admin của chính nhân viên
    'Storefront/Http/Controllers/Admin/BuilderController.php' => 'home', // chỉ chuyển hướng sang trang có kiểm quyền
];

it('mọi file class của module khai báo strict_types', function () {
    // File route, hooks.php là file khai báo (không class) — theo quy ước hiện có, không bắt buộc.
    $missing = array_keys(array_filter(
        conventionSources(base_path('modules')),
        fn (string $source): bool => preg_match(DECLARES_TYPE, $source) === 1 && ! str_contains($source, 'declare(strict_types=1);'),
    ));

    expect($missing)->toBe([]);
});

it('class cụ thể trong module là final, trừ class được class khác kế thừa', function () {
    $extended = extendedClassNames();
    $offenders = [];
    foreach (conventionSources(base_path('modules')) as $path => $source) {
        if (preg_match('/^(?:readonly\s+)?class\s+(\w+)/m', $source, $match) === 1 && ! isset($extended[$match[1]])) {
            $offenders[] = "{$path} {$match[1]}";
        }
    }

    expect($offenders)->toBe([]);
});

it('action Admin kiểm tra quyền (trực tiếp, FormRequest, helper hoặc service phân quyền)', function () {
    $offenders = [];
    foreach (conventionSources(base_path('modules')) as $path => $source) {
        if (! str_contains($path, '/Http/Controllers/Admin/')) {
            continue;
        }
        $allowed = ADMIN_ACTIONS_WITHOUT_PERMISSION[$path] ?? null;
        preg_match_all('/public function (\w+)\(/', $source, $actions);
        foreach ($actions[1] as $action) {
            if ($action !== '__construct' && $allowed !== '*' && $allowed !== $action && ! actionAuthorizes($source, $action)) {
                $offenders[] = "{$path}::{$action}";
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('job chạy quá 80 giây (timeout của worker giao dịch) nằm ở queue bulk', function () {
    // Job dài ở queue `default` chiếm worker đang gửi tin, đặt vận đơn (production §6). Job `Batchable` vào `bulk` qua BulkRun.
    $found = 0;
    $offenders = [];
    foreach ([base_path('modules'), ...pluginPaths()] as $directory) {
        foreach (conventionSources($directory) as $path => $source) {
            if (preg_match('/public int \$timeout = (\d+);/', $source, $match) !== 1 || (int) $match[1] <= 80) {
                continue;
            }
            $found++;
            if (! str_contains($source, "onQueue('bulk')") && preg_match('/^    use [^;]*\bBatchable\b/m', $source) !== 1) {
                $offenders[] = str_replace(base_path().'/', '', "{$directory}/{$path}");
            }
        }
    }

    expect($found)->toBeGreaterThanOrEqual(3, 'Không thấy job dài — mẫu tìm kiếm đã lỗi thời?')
        ->and($offenders)->toBe([]);
});
