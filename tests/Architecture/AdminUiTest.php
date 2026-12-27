<?php

require_once __DIR__.'/../plugins.php';

/*
| ADR-039: Admin dùng Reka UI qua bộ component `@admin/Components`. Trang và component của module/plugin chỉ dùng bộ
| component đó (đổi thư viện bên dưới không làm vỡ trang plugin), không dùng hộp thoại của trình duyệt, không ghi cứng
| ngôn ngữ/ký hiệu tiền (MoneyText, useMoney, useDateTime) và — với module Core — không ghi cứng nhãn trạng thái
| (server dịch qua `<module>::labels`).
*/

/**
 * @return list<string> đường dẫn tương đối của mọi file .vue/.ts thuộc Admin
 */
function adminUiFiles(): array
{
    $root = realpath(__DIR__.'/../..');
    $files = [];
    foreach ([...glob("{$root}/modules/*/resources/js", GLOB_ONLYDIR), ...pluginGlob('Resources/js', GLOB_ONLYDIR), "{$root}/resources/js/admin"] as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (in_array($file->getExtension(), ['vue', 'ts'], true)) {
                $files[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }
    }

    return $files;
}

/**
 * File (ngoài bộ component dùng chung) có dòng khớp mẫu.
 *
 * @return list<string>
 */
function adminUiOffenders(string $pattern, bool $coreOnly = false): array
{
    $offenders = [];
    foreach (adminUiFiles() as $file) {
        if (str_starts_with($file, 'resources/js/admin/') || ($coreOnly && ! str_starts_with($file, 'modules/'))) {
            continue;
        }
        foreach (file(base_path($file)) ?: [] as $number => $line) {
            if (preg_match($pattern, $line) === 1) {
                $offenders[] = "{$file}:".($number + 1);
            }
        }
    }

    return $offenders;
}

it('chỉ bộ component @admin/Components được import reka-ui', function () {
    $offenders = array_values(array_filter(
        adminUiFiles(),
        fn (string $file): bool => ! str_starts_with($file, 'resources/js/admin/Components/') && str_contains((string) file_get_contents(base_path($file)), "from 'reka-ui'"),
    ));

    expect($offenders)->toBe([]);
});

it('kéo-thả chỉ qua Sortable: chỉ component này import vuedraggable/sortablejs; trang không tự viết cơ chế kéo-thả', function () {
    $offenders = array_values(array_filter(
        adminUiFiles(),
        fn (string $file): bool => $file !== 'resources/js/admin/Components/Sortable.vue' && preg_match("/from '(vuedraggable|sortablejs)'/", (string) file_get_contents(base_path($file))) === 1,
    ));

    expect($offenders)->toBe([])
        ->and(adminUiOffenders('/\\bdraggable=|@drag(start|over|end)|aria-label="(Lên|Xuống|Lên trước|Ra sau)"/'))->toBe([], 'Dùng Sortable + SortHandle từ @admin/Components')
        // Nút chỉ có mũi tên để đổi chỗ (↑ ↓ ← →), kể cả khi không có aria-label — lỗi sót ở ảnh sản phẩm 2026-11-11.
        ->and(adminUiOffenders('/<button[^>]*>\\s*[↑↓←→]\\s*<\\/button>/u'))->toBe([], 'Dùng Sortable + SortHandle từ @admin/Components');
});

it('biểu đồ chỉ qua Components/Charts: chỉ thư mục này import echarts/vue-echarts (ADR-058)', function () {
    $offenders = array_values(array_filter(
        adminUiFiles(),
        fn (string $file): bool => ! str_starts_with($file, 'resources/js/admin/Components/Charts/') && preg_match("/from '(echarts|vue-echarts)[^']*'|import\\('(echarts|vue-echarts)/", (string) file_get_contents(base_path($file))) === 1,
    ));

    expect($offenders)->toBe([], 'Dùng InsightView (dữ liệu Series/Breakdown/Heatmap) — không import ECharts trực tiếp');
});

it('giao diện Admin không ghi cứng ngôn ngữ hay ký hiệu tiền tệ', function () {
    $offenders = array_values(array_filter(adminUiFiles(), fn (string $file): bool => preg_match('/vi-VN|₫/u', (string) file_get_contents(base_path($file))) === 1));

    expect($offenders)->toBe([])
        ->and(adminUiOffenders('/\bIntl\.|\.toLocale(String|DateString|TimeString)\(/'))->toBe([], 'Định dạng tiền/ngày: MoneyText, useMoney() hoặc useDateTime()');
});

it('trang module/plugin dùng component chung thay cho phần tử thô và hộp thoại của trình duyệt', function () {
    expect(adminUiOffenders('/<(select|table)[\s>]/'))->toBe([], 'Dùng Select/MultiSelect/Combobox/DataTable')
        ->and(adminUiOffenders('/type="(date|datetime-local)"/'))->toBe([], 'Dùng DateInput')
        ->and(adminUiOffenders('/(?<![\w.`])(window\.)?(confirm|prompt|alert)\(/'))->toBe([], 'Dùng confirmAction() hoặc promptFields()')
        ->and(adminUiOffenders('/type="file"/'))->toBe([], 'Dùng FileInput (kiểm loại/dung lượng trước khi gửi, thanh tiến độ)')
        ->and(adminUiOffenders('/<Teleport\b|role="dialog"|aria-modal/'))->toBe([], 'Dùng Dialog/FullscreenDialog (focus trap, trả focus, hỏi lại khi đóng còn dữ liệu chưa lưu)');
});

it('không structuredClone dữ liệu trang (props của Inertia là Proxy phản ứng → DataCloneError, lỗi menu 2026-11-05)', function () {
    expect(adminUiOffenders('/\\bstructuredClone\\(/'))->toBe([], 'Chép dữ liệu JSON bằng JSON.parse(JSON.stringify(...)) hoặc toRaw() rồi chép');
});

it('module Core không ghi cứng bảng nhãn trạng thái (server dịch qua <module>::labels)', function () {
    expect(adminUiOffenders('/(Labels|labels)\s*(:[^=]*)?=\s*\{/', coreOnly: true))->toBe([]);
});

it('thông báo chung chỉ qua toast: trang không tự vẽ lỗi chung (errors.business, errors.product, lock_version…) hay khung flash', function () {
    // Toaster (AdminLayout) hiện `flash.success` và lỗi chung trong `GENERAL_ERROR_KEYS` của @admin/toast; trang gọi `toast()`.
    expect(adminUiOffenders('/errors\??\.(business|product|lock_version|category|link_type|campaign|changes|option_type|option_value)\b|FlashMessage/'))->toBe([]);
});

it('form tạo/sửa theo Admin Form Standard (useAdminForm): chống gửi lặp, lock_version, trạng thái sau khi lưu, cảnh báo chưa lưu', function () {
    $forms = array_values(array_filter(adminUiFiles(), fn (string $file): bool => preg_match('#/js/Pages/.*Form\.vue$#', $file) === 1));
    $offenders = array_values(array_filter($forms, fn (string $file): bool => ! str_contains((string) file_get_contents(base_path($file)), 'useAdminForm(')));

    expect($forms)->not->toBe([])
        ->and($offenders)->toBe([], 'Dùng useAdminForm từ @admin/forms')
        ->and(adminUiOffenders("/\\bsyncLockVersion\\b|addEventListener\\('beforeunload'/"))->toBe([], 'Dùng useAdminForm / useLeaveGuard từ @admin/forms');
});

it('form có lock_version truyền lockVersion cho useAdminForm (lưu liên tiếp không báo nhầm xung đột)', function () {
    $offenders = array_values(array_filter(adminUiFiles(), function (string $file): bool {
        $source = (string) file_get_contents(base_path($file));

        return str_contains($source, 'useAdminForm(') && preg_match('/^\s*lock_version:/m', $source) === 1 && ! str_contains($source, 'lockVersion:');
    }));

    expect($offenders)->toBe([]);
});

it('mở trang từ DataTable bằng row-url; row-click chỉ cho thao tác tại chỗ', function () {
    $offenders = array_values(array_filter(
        adminUiFiles(),
        fn (string $file): bool => preg_match('/:row-click="[^"]*router\./', (string) file_get_contents(base_path($file))) === 1,
    ));

    expect($offenders)->toBe([]);
});

/**
 * Chữ cố định trong template Vue của Admin: nội dung giữa các thẻ, thuộc tính hiển thị tĩnh (`title="…"`) và thuộc tính bind chỉ là
 * một chuỗi (`:placeholder="'…'"`). Chữ không dấu ("Xem", "Kho") và tiếng Anh ("Priority") lọt qua luật 5 của TranslationKeysTest.
 *
 * @return list<string> `file:dòng: chữ`
 */
function adminHardCodedTexts(): array
{
    // Thuật ngữ giữ nguyên ở mọi ngôn ngữ; mã/đường dẫn/lệnh nhận ra bằng mẫu bên dưới.
    $allowed = ['SKU', 'Email', 'Email:', 'SEO', 'Barcode', 'Video', '▶ Video', 'Plugin', 'Lookbook', 'Menu', 'Tag', 'Size', 'Catalog', 'Link', 'File', 'Meta title', 'Meta description', 'Integration Client'];
    $technical = '~^([/#]|https?:|vani[.:]|php artisan|[a-z0-9_.*:-]+$)~';
    $attributes = 'title|subtitle|label|placeholder|aria-label|empty-text|empty-label|confirm-label|description|hint';
    $found = [];
    foreach (adminUiFiles() as $file) {
        if (! str_ends_with($file, '.vue')) {
            continue;
        }
        $source = (string) file_get_contents(base_path($file));
        if (preg_match('~<template>(.*)</template>~s', $source, $match, PREG_OFFSET_CAPTURE) !== 1) {
            continue;
        }
        [$template, $offset] = $match[1];
        $template = (string) preg_replace_callback('~<!--.*?-->~s', fn (array $m): string => str_repeat("\n", substr_count($m[0], "\n")), $template);
        $candidates = [];
        preg_match_all('~(?<![:\w@-])(?:'.$attributes.')="([^"]*)"~', $template, $static, PREG_OFFSET_CAPTURE);
        $candidates = [...$candidates, ...$static[1]];
        preg_match_all('~:(?:'.$attributes.')="\s*(?:\'([^\'`]*)\'|`([^`$]*)`)\s*"~', $template, $bound, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        foreach ($bound[0] as $index => $whole) {
            $candidates[] = $bound[1][$index][0] !== null ? $bound[1][$index] : $bound[2][$index];
        }
        // Nội dung giữa thẻ: bỏ giá trị thuộc tính (có thể chứa `>`) và `{{ … }}`, giữ nguyên vị trí dòng.
        $blank = fn (array $m): string => preg_replace('~[^\n]~', ' ', $m[0]);
        $markup = (string) preg_replace_callback('~"[^"]*"|\{\{.*?\}\}~s', $blank, $template);
        preg_match_all('~>([^<>]+)<~u', $markup, $texts, PREG_OFFSET_CAPTURE);
        $candidates = [...$candidates, ...$texts[1]];
        foreach ($candidates as [$raw, $position]) {
            $raw = (string) $raw;
            $text = trim((string) preg_replace('~\s+~u', ' ', $raw));
            $term = trim($text, ' ·:()-—,./');
            if (preg_match('~\p{L}{2,}~u', $text) !== 1 || in_array($text, $allowed, true) || in_array($term, $allowed, true) || preg_match($technical, $text) === 1) {
                continue;
            }
            $line = substr_count($source, "\n", 0, $offset + $position + strlen($raw) - strlen(ltrim($raw))) + 1;
            $found[] = "{$file}:{$line}: {$text}";
        }
    }

    return $found;
}

it('template Vue không ghi cứng chữ hiển thị: dùng t(\'<module>::admin.<trang>.<khoá>\')', function () {
    expect(adminHardCodedTexts())->toBe([]);
});
