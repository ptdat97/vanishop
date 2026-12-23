<?php

/*
| Danh mục bất biến (docs/07-database/database.md §2) là nơi duy nhất liệt kê bất biến thương mại. Test giữ danh mục không
| lệch code: mã không trùng, module sở hữu có thật, tên CHECK có trong migration, mỗi dòng dẫn tới file test có thật.
*/

/**
 * @return list<list<string>> các ô của từng dòng: mã, bất biến, sở hữu, DB, App, test
 */
function invariantRows(): array
{
    $source = (string) file_get_contents(base_path('docs/07-database/database.md'));
    preg_match('/^## 2\. Danh mục bất biến$(.*?)^## 3\./msu', $source, $section);
    preg_match_all('/^\| (BB\d+ \|.*) \|$/mu', $section[1] ?? '', $rows);

    return array_map(fn (string $row): array => array_map(trim(...), explode(' | ', $row)), $rows[1]);
}

it('danh mục bất biến: mã liên tục, đủ cột, module sở hữu có thật', function () {
    $rows = invariantRows();
    $owners = [...require base_path('config/modules.php'), 'Module có sổ'];

    expect($rows)->not->toBeEmpty()
        ->and(array_column($rows, 0))->toBe(array_map(fn (int $i): string => sprintf('BB%02d', $i), range(1, count($rows))))
        ->and(array_values(array_filter($rows, fn (array $row): bool => count($row) !== 6)))->toBe([])
        ->and(array_values(array_diff(array_column($rows, 2), $owners)))->toBe([]);
});

it('danh mục bất biến: CHECK có trong migration, test dẫn tới có thật', function () {
    $migrations = '';
    foreach (glob(base_path('modules/*/Persistence/Database/migrations/*.php')) as $file) {
        $migrations .= file_get_contents($file);
    }

    $broken = [];
    foreach (invariantRows() as [$code, , , $database, , $tests]) {
        if (str_starts_with($database, 'CHECK ')) {
            preg_match_all('/`(\w+)`/', $database, $constraints);
            foreach ($constraints[1] as $constraint) {
                if (! str_contains($migrations, "ADD CONSTRAINT {$constraint} CHECK")) {
                    $broken[] = "{$code}: không có CHECK {$constraint}";
                }
            }
        }
        preg_match_all('/\]\(\.\.\/\.\.\/([^)]+Test\.php)\)/', $tests, $files);
        if ($files[1] === []) {
            $broken[] = "{$code}: chưa có test";
        }
        foreach ($files[1] as $file) {
            if (! is_file(base_path($file)) || preg_match('/^\s*(?:it|test)\(/m', (string) file_get_contents(base_path($file))) !== 1) {
                $broken[] = "{$code}: {$file} không có test";
            }
        }
    }

    expect($broken)->toBe([]);
});
