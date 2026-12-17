<?php

/*
| ADR-058: ngân sách JS của Admin, đo trên `public/build/manifest.json` (chạy sau `npm run build`; chưa build thì bỏ qua).
| - JS mọi trang Admin phải tải (entry `resources/js/admin.ts` + import tĩnh) ≤ 200 KB gzip.
| - Mỗi chunk chỉ tải ở trang cần (trang, Tiptap, ECharts…) ≤ 350 KB gzip.
| - ECharts chỉ nằm trong chunk nạp lười của `Components/Charts/AdminChart.vue`.
*/

const ADMIN_ENTRY = 'resources/js/admin.ts';
const ADMIN_INITIAL_JS_BUDGET_KB = 200;
const ADMIN_CHUNK_JS_BUDGET_KB = 350;

/**
 * @return array<string, array{file: string, imports?: list<string>, dynamicImports?: list<string>, src?: string}>|null
 */
function adminManifest(): ?array
{
    $path = public_path('build/manifest.json');

    return is_file($path) ? json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : null;
}

/**
 * Khoá manifest đi tới được từ `$keys`: chỉ import tĩnh, hoặc cả import động.
 *
 * @param  array<string, array<string, mixed>>  $manifest
 * @param  list<string>  $keys
 * @return list<string>
 */
function adminChunkGraph(array $manifest, array $keys, bool $withDynamic): array
{
    $seen = [];
    while ($keys !== []) {
        $key = array_pop($keys);
        if (isset($seen[$key]) || ! isset($manifest[$key])) {
            continue;
        }
        $seen[$key] = true;
        array_push($keys, ...($manifest[$key]['imports'] ?? []), ...($withDynamic ? $manifest[$key]['dynamicImports'] ?? [] : []));
    }

    return array_keys($seen);
}

function gzipKb(string $file): float
{
    return strlen((string) gzencode((string) file_get_contents(public_path("build/{$file}")), 9)) / 1024;
}

beforeEach(function () {
    $this->manifest = adminManifest();
    if ($this->manifest === null || ! isset($this->manifest[ADMIN_ENTRY])) {
        $this->markTestSkipped('Chưa có public/build/manifest.json — chạy `npm run build` trước.');
    }
});

it('JS mọi trang Admin phải tải nằm trong ngân sách, không chứa ECharts', function () {
    $initial = adminChunkGraph($this->manifest, [ADMIN_ENTRY], withDynamic: false);
    $files = array_map(fn (string $key): string => $this->manifest[$key]['file'], $initial);
    $kb = array_sum(array_map(gzipKb(...), $files));

    expect($kb)->toBeLessThanOrEqual(ADMIN_INITIAL_JS_BUDGET_KB, sprintf('JS Admin ban đầu %.1f KB gzip', $kb))
        ->and(array_filter($initial, fn (string $key): bool => preg_match('/echarts|AdminChart/i', $key) === 1))->toBe([]);
});

it('mỗi chunk Admin nạp theo trang nằm trong ngân sách; ECharts nạp lười', function () {
    $all = adminChunkGraph($this->manifest, [ADMIN_ENTRY], withDynamic: true);
    $over = [];
    foreach ($all as $key) {
        $file = $this->manifest[$key]['file'];
        if (str_ends_with($file, '.js') && ($kb = gzipKb($file)) > ADMIN_CHUNK_JS_BUDGET_KB) {
            $over[] = sprintf('%s: %.1f KB gzip', $key, $kb);
        }
    }

    expect($over)->toBe([])
        ->and($all)->toContain('resources/js/admin/Components/Charts/AdminChart.vue');
});
