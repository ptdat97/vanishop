<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Products\ApplyProductImportSetsJob;
use Modules\Catalog\Application\Products\ProductFile;
use Modules\Catalog\Application\Products\VariantComponentEditor;
use Modules\Catalog\Contracts\VariantComponents;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Context\ContextScope;

require_once __DIR__.'/CatalogTestHelpers.php';
require_once __DIR__.'/../../../Pricing/Tests/Feature/PricingTestHelpers.php';

/*
| File sản phẩm có món của set (ADR-059, L121): hai cột "Món trong set" và "Giảm giá set (%)"; ô trống giữ nguyên, "-" là bỏ.
*/
beforeEach(function () {
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage', 'pricing.view', 'pricing.manage']), 'staff');
    [$this->top] = P::variants(T::product(null, ['product_code' => 'TOP']), ['S']);
    [$this->sock] = P::variants(T::product(null, ['product_code' => 'SOCK']), ['S']);
    [$this->set] = P::variants(T::product(null, ['product_code' => 'ASET']), ['S']);
    P::priceList(['code' => 'base'], [$this->top->id => [300_000], $this->sock->id => [50_000]]);

    $this->import = function (array $rows): array {
        $lines = array_map(fn (array $row): string => implode(',', array_map(fn (mixed $cell): string => '"'.str_replace('"', '""', (string) $cell).'"', $row)), $rows);
        $props = $this->post('/admin/catalog/products/import', ['file' => UploadedFile::fake()->createWithContent('san-pham.csv', implode("\n", $lines))])->assertOk()->viewData('page')['props'];
        $response = $props['urls']['apply'] === null ? null : $this->post($props['urls']['apply']);

        return [collect($props['preview']['products'])->pluck('errors', 'code')->all(), $response];
    };
    /** Một dòng cho SKU set: [món, giảm giá]. */
    $this->importSet = fn (string $items, string $discount = ''): array => ($this->import)([
        ['Mã sản phẩm', 'Tuỳ chọn 1', 'Giá trị 1', 'Tuỳ chọn 2', 'Giá trị 2', 'SKU', 'Món trong set', 'Giảm giá set (%)'],
        [...array_map(fn (int $index) => ($this->exported)($this->set->sku)[$index], [0, 7, 8, 9, 10]), $this->set->sku, $items, $discount],
    ]);
    $this->exported = function (string $sku): array {
        $rows = app(ProductFile::class)->export();

        return collect($rows)->first(fn (array $row): bool => $row[array_search('SKU', $rows[0], true)] === $sku);
    };
    $this->components = fn (int $setId): array => array_column(app(VariantComponents::class)->of([$setId])[$setId] ?? [], 'quantity', 'variantId');
    $this->price = fn (): int => (int) DB::table('prices')->where('variant_id', $this->set->id)->value('amount');
});

it('xuất món và phần trăm giảm; nhập lại file không sửa gì thì không ghi lại set', function () {
    T::seed(fn () => app(VariantComponentEditor::class)->replace($this->set->id, [$this->top->id => 1, $this->sock->id => 2], 10));
    $rows = app(ProductFile::class)->export();
    $row = ($this->exported)($this->set->sku);
    $audits = DB::table('audit_logs')->where('action', 'catalog.variant.components_changed')->count();

    expect($row[array_search('Món trong set (SKU x số lượng, cách nhau bằng |)', $rows[0], true)])->toBe("{$this->top->sku} x 1 | {$this->sock->sku} x 2")
        ->and($row[array_search('Giảm giá set (%)', $rows[0], true)])->toBe(10)
        ->and(($this->exported)($this->top->sku)[array_search('Giảm giá set (%)', $rows[0], true)])->toBeNull();

    // Giá áo tăng trong file: giá set cũ trong file không bị coi là sửa tay giá tự tính.
    $rows = array_map(fn (array $cells): array => $cells[array_search('SKU', $rows[0], true)] === $this->top->sku ? array_replace($cells, [array_search('Giá: Giá bán (niêm yết)', $rows[0], true) => 400_000]) : $cells, $rows);
    [, $response] = ($this->import)($rows);
    $response->assertSessionHasNoErrors();

    expect(($this->price)())->toBe(450_000) // (400.000 + 2 × 50.000) − 10%
        ->and(DB::table('audit_logs')->where('action', 'catalog.variant.components_changed')->count())->toBe($audits);
});

it('nhập món kèm giá tự tính, đổi món giữ phần trăm, "-" bỏ giá tự tính rồi bỏ cả set', function () {
    ($this->importSet)("{$this->top->sku} x 1 | {$this->sock->sku} x 2", '10')[1]->assertSessionHasNoErrors();
    expect(($this->components)($this->set->id))->toBe([$this->top->id => 1, $this->sock->id => 2])->and(($this->price)())->toBe(360_000);

    ($this->importSet)(strtolower($this->top->sku))[1]->assertSessionHasNoErrors();
    expect(($this->components)($this->set->id))->toBe([$this->top->id => 1])->and(($this->price)())->toBe(270_000);

    ($this->importSet)('', '-')[1]->assertSessionHasNoErrors();
    expect(($this->components)($this->set->id))->toBe([$this->top->id => 1])->and(app(VariantComponents::class)->discounts([$this->set->id]))->toBe([]);

    ($this->importSet)('-')[1]->assertSessionHasNoErrors();
    expect(($this->components)($this->set->id))->toBe([]);
});

it('ô set sai thì báo ở bước xem trước', function (string $items, string $discount, string $message) {
    [$errors, $response] = ($this->importSet)(str_replace(['TOP-SKU', 'SET-SKU'], [$this->top->sku, $this->set->sku], $items), $discount);

    expect($errors['ASET'])->toHaveCount(1)->and($errors['ASET'][0])->toContain($message)->and($response)->toBeNull();
})->with([
    'SKU không có' => ['KHONG-CO x 1', '', 'không có SKU KHONG-CO'],
    'sai cách ghi' => ['TOP-SKU x hai', '', 'không đọc được món'],
    'trùng SKU' => ['TOP-SKU | TOP-SKU x 2', '', 'không đọc được món'],
    'số lượng 0' => ['TOP-SKU x 0', '', 'phải từ 1 đến 99'],
    'món là chính sản phẩm set' => ['SET-SKU x 1', '', 'thuộc chính sản phẩm set này'],
    'phần trăm sai' => ['TOP-SKU', '100', 'từ 0 đến 99'],
]);

it('lỗi chỉ biết khi ghi (set chứa set): sản phẩm vẫn cập nhật, món không đổi và có báo lỗi', function () {
    T::seed(fn () => app(VariantComponentEditor::class)->replace($this->top->id, [$this->sock->id => 1]));

    ($this->importSet)("{$this->top->sku} x 1")[1]->assertSessionHasErrors('import.0');

    expect(($this->components)($this->set->id))->toBe([]);
});

it('món và set cùng tạo trong một file, set đứng trước; file lớn chạy nền cũng vậy', function (int $fillers) {
    $rows = [['Mã sản phẩm', 'Tên sản phẩm', 'SKU', 'Món trong set'], ['NSET', 'Set mới', 'NSET-1', 'ZTOP-1 x 1 | 99001 x 2']];
    foreach ($fillers === 0 ? [] : range(1, $fillers) as $index) {
        $rows[] = [sprintf('P%03d', $index), "Áo {$index}", "P{$index}", ''];
    }
    $rows[] = ['SAI', 'Set sai', 'SAI-1', 'KHONG-CO'];
    $rows[] = ['ZSOCK', 'Tất mới', '99001', ''];
    $rows[] = ['ZTOP', 'Áo mới', 'ZTOP-1', ''];

    [$errors, $response] = ($this->import)($rows);
    $response->assertRedirect();

    $ids = Variant::query()->whereIn('sku', ['NSET-1', 'ZTOP-1', '99001'])->pluck('id', 'sku');
    expect($errors['SAI'])->toHaveCount(1)->and($errors['NSET'])->toBe([])
        ->and(($this->components)($ids['NSET-1']))->toBe([$ids['ZTOP-1'] => 1, $ids['99001'] => 2])
        ->and(Variant::query()->where('sku', 'SAI-1')->exists())->toBeFalse();
    if ($fillers > 0) {
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);
        $run = $this->getJson(route('admin.catalog.products.import.runs.show', $query['import_run']))->assertOk()->json('data');
        expect($run['finished'])->toBeTrue()->and($run['errors'])->toHaveCount(1)->and($run['errors'][0])->toStartWith('SAI: ');
    }
})->with(['ghi ngay' => 0, 'chạy nền' => 200]);

it('bước ghi set chờ mọi lô sản phẩm khác xong; lô đã lỗi không giữ chân nó', function (int $pending, int $failed, bool $waits) {
    [$job] = (new ApplyProductImportSetsJob([['Mã sản phẩm']], ContextScope::system('test')))->withFakeBatch(totalJobs: 3, pendingJobs: $pending, failedJobs: $failed);
    $job->withFakeQueueInteractions();

    app()->call([$job, 'handle']);

    $waits ? $job->assertReleased(5) : $job->assertNotReleased();
})->with(['còn lô đang chạy' => [2, 0, true], 'chỉ còn bước này' => [1, 0, false], 'lô kia đã lỗi' => [2, 1, false]]);
