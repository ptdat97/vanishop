<?php

require_once __DIR__.'/../plugins.php';

/*
| R16: tiền là số nguyên minor unit — không cột FLOAT/DOUBLE/DECIMAL, không `float` trong chữ ký hàm về tiền (money.md §5).
| R17: sổ (ledger) là append-only — không UPDATE/DELETE. Model của sổ chặn `updating`/`deleting`, nhưng lệnh hàng loạt
| (`Model::query()->update()`, `DB::table()->delete()`) bỏ qua event model; test này chặn chúng trong mã nguồn. Lưu trữ
| sang bảng `*_archive` (`vani:audit:archive`) không tính là xoá.
*/

const LEDGER_TABLES = ['stock_movements', 'audit_logs', 'price_history', 'order_events', 'return_events', 'shipment_events', 'payment_transactions', 'customer_consent_events', 'plg_loyalty_ledger'];

const LEDGER_MODELS = ['StockMovement', 'AuditLog', 'PriceHistory', 'LoyaltyLedgerEntry', 'Entry'];

/**
 * File PHP trong các thư mục, bỏ test và (tuỳ chọn) migration.
 *
 * @param  list<string>  $paths
 * @return array<string, string> đường dẫn tương đối => nội dung
 */
function ledgerSources(array $paths, bool $migrations): array
{
    $root = realpath(__DIR__.'/../..');
    $sources = [];
    foreach ($paths as $path) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$path}", FilesystemIterator::SKIP_DOTS)) as $file) {
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
            $isMigration = str_contains($relative, '/migrations/');
            if ($file->getExtension() !== 'php' || str_contains($relative, '/Tests/') || $isMigration !== $migrations) {
                continue;
            }
            $sources[$relative] = (string) file_get_contents($file->getPathname());
        }
    }

    return $sources;
}

it('R16: migration của module/plugin không tạo cột FLOAT/DOUBLE/DECIMAL (tiền là số nguyên minor unit)', function () {
    // database/migrations chỉ chứa bảng của framework/package (Pulse có cột decimal thống kê).
    $offenders = [];
    foreach (ledgerSources(['modules', ...pluginRelativePaths()], migrations: true) as $path => $source) {
        if (preg_match_all('/->\s*(?:unsigned)?(?:decimal|float|double)\s*\(/i', $source, $matches, PREG_OFFSET_CAPTURE) > 0) {
            foreach ($matches[0] as [$match, $offset]) {
                $offenders[] = "{$path}:".(substr_count($source, "\n", 0, $offset) + 1)." {$match}";
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('R16: chữ ký hàm về tiền không nhận hoặc trả float', function () {
    $offenders = [];
    $found = 0;
    foreach (ledgerSources(['app', 'modules', ...pluginRelativePaths()], migrations: false) as $path => $source) {
        preg_match_all('/function\s+(\w+)\s*\(([^{};]*?)\)\s*(?::\s*([\w\\\\|?]+))?\s*[{;]/', $source, $functions, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($functions as $function) {
            [$name, $parameters, $return] = [$function[1][0], $function[2][0], $function[3][0] ?? ''];
            $money = preg_match('/price|amount|total/i', $name) === 1;
            $found += $money ? 1 : 0;
            if (preg_match('/\bfloat\b[\w|]*\s+&?\$\w*(?:price|amount|total)/i', $parameters) === 1
                || ($money && preg_match('/\bfloat\b/', $parameters.' '.$return) === 1)) {
                $offenders[] = "{$path}:".(substr_count($source, "\n", 0, $function[0][1]) + 1)." {$name}()";
            }
        }
    }

    expect($found)->toBeGreaterThan(50, 'Không thấy hàm nào về tiền — mẫu tìm kiếm đã lỗi thời?')
        ->and($offenders)->toBe([]);
});

it('R17: không UPDATE/DELETE hàng loạt trên bảng sổ (chỉ chuyển sang *_archive)', function () {
    $tables = implode('|', LEDGER_TABLES);
    $models = implode('|', LEDGER_MODELS);
    // Câu lệnh bắt đầu từ bảng/model của sổ, kéo tới dấu `;` kế tiếp.
    $statement = "/(?:table\(\s*'(?:{$tables})'\s*\)|\b(?:{$models})::|ChunkedPrune::olderThan\(\s*'(?:{$tables})')[^;]*;/";
    $writes = '/->\s*(?:update|updateOrInsert|upsert|delete|forceDelete|truncate|increment|decrement)\s*\(/';

    $offenders = [];
    foreach (ledgerSources(['app', 'modules', ...pluginRelativePaths()], migrations: false) as $path => $source) {
        preg_match_all($statement, $source, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as [$code, $offset]) {
            $prunes = str_starts_with($code, 'ChunkedPrune::');
            if (($prunes && ! str_contains($code, '_archive')) || (! $prunes && preg_match($writes, $code) === 1)) {
                $offenders[] = "{$path}:".(substr_count($source, "\n", 0, $offset) + 1);
            }
        }
    }

    expect($offenders)->toBe([]);
});
