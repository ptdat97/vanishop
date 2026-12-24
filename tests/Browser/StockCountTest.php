<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Identity\Application\SavedFilters;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/../../modules/Inventory/Tests/Feature/InventoryTestHelpers.php';
require_once __DIR__.'/../../modules/Pricing/Tests/Feature/PricingTestHelpers.php';

/*
| Stabilization A7: kiểm kê trên trình duyệt thật — quét nhanh liên tiếp không mất mã (hàng đợi), áp dụng ghi phần chênh.
*/

beforeEach(function () {
    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'inventory.adjust']), 'staff');
    $this->location = I::location(['code' => 'KHO-CHINH']);
    [$this->s] = P::variants(T::product(null, ['product_code' => 'DAM01']), ['S']);
    I::stock($this->location, $this->s->id, 5);
});

it('mở phiên → quét 3 lần liên tiếp → số đếm 3, lệch −2 → áp dụng → tồn 3', function () {
    $page = visit('/admin/inventory/counts');
    $page->click('[data-start-count] button[type="submit"]')->assertSee('Kiểm kê KK');

    foreach (range(1, 3) as $ignored) {
        $page->type('[data-scan]', $this->s->sku)->keys('[data-scan]', 'Enter');
    }
    $page->assertSee('1 SKU lệch (+0 / -2)')
        ->click('[data-apply]')
        ->click('[role="alertdialog"] button[type="submit"]')
        ->assertSee('1 SKU đổi tồn');

    $page->assertNoJavaScriptErrors();
    expect((int) DB::table('stock_levels')->where('variant_id', $this->s->id)->value('on_hand'))->toBe(3);
});

it('phiên lớn: bảng vẽ 200 dòng đầu, cuộn tới cuối thì vẽ thêm; ô tìm SKU lọc ngay (L110)', function () {
    $countId = DB::table('stock_counts')->insertGetId(['number' => 'KK-LON', 'location_id' => $this->location->id, 'status' => 'counting', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('stock_count_lines')->insert(array_map(fn (int $i): array => [
        'stock_count_id' => $countId, 'variant_id' => 900_000 + $i, 'counted' => 1, 'on_hand_at_count' => 1, 'counted_at' => now(),
    ], range(1, 450)));

    $page = visit("/admin/inventory/counts/{$countId}")->assertSeeIn('[data-count-more]', '250');
    expect($page->script('() => document.querySelectorAll("tbody tr").length'))->toBe(200);

    $page->script('() => document.querySelector("[data-count-more]").scrollIntoView()');
    expect($page->script('() => new Promise((r) => setTimeout(() => r(document.querySelectorAll("tbody tr").length), 300))'))->toBeGreaterThan(200);

    $page->type('[data-count-find]', '#900450');
    expect($page->script('() => new Promise((r) => setTimeout(() => r(document.querySelectorAll("tbody tr").length), 200))'))->toBe(1);
    $page->assertMissing('[data-count-more]')->assertNoJavaScriptErrors();
});

it('kiểm kê trên máy tính bảng dọc: ô số đếm đủ rộng để gõ; điện thoại ô rộng hết nửa thẻ', function () {
    $countId = DB::table('stock_counts')->insertGetId(['number' => 'KK-TABLET', 'location_id' => $this->location->id, 'status' => 'counting', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('stock_count_lines')->insert(['stock_count_id' => $countId, 'variant_id' => $this->s->id, 'counted' => 4, 'on_hand_at_count' => 5, 'counted_at' => now()]);
    $width = '() => document.querySelector(".vani-table input[type=number]").getBoundingClientRect().width';

    $page = visit("/admin/inventory/counts/{$countId}")->resize(768, 1024);
    $page->refresh()->assertPresent('.vani-table input[type=number]');
    expect($page->script($width))->toBeGreaterThanOrEqual(96);

    $page->resize(390, 844);
    $page->refresh()->assertPresent('.vani-table input[type=number]');
    expect($page->script($width))->toBeGreaterThan(120)
        ->and($page->script('() => document.documentElement.scrollWidth'))->toBeLessThanOrEqual(390);
    $page->assertNoJavaScriptErrors();
});

it('lưới tồn: còn ô chưa lưu thì hỏi trước khi mở bộ lọc lưu sẵn, huỷ thì giữ số đang nhập (L116)', function () {
    app(SavedFilters::class)->save((int) auth('staff')->id(), 'admin.inventory.stock.index', 'Đầm', 'q=DAM01');
    $dialog = '[role="alertdialog"]';

    $page = visit('/admin/inventory/stock')->fill('[data-cell="0-0"]', '9')
        ->click('[data-saved-filter-open]')->assertVisible($dialog)
        ->click($dialog.' button[type="button"]')->assertNotPresent($dialog)
        ->assertValue('[data-cell="0-0"]', '9');
    expect($page->script('() => location.search'))->not->toContain('q=');

    $page->click('[data-saved-filter-open]')->click($dialog.' button[type="submit"]')
        ->assertPresent('[data-filter-chip="q"]')
        ->assertValue('[data-cell="0-0"]', '5')
        ->assertNoJavaScriptErrors();
});
