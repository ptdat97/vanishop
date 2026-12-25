<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Facades\Hook;

/*
| Tổng quan → "Việc cần làm" (L104): hàng đợi có việc là ô có số; hàng đợi trống gom vào một dòng mở ra được; ô của trang
| Thanh toán cuộn tới đúng phần cần xử lý.
*/

it('hàng đợi trống gom một dòng, mở ra bấm được; vừa màn hình điện thoại', function () {
    Hook::onSlot('vani.admin.dashboard.tasks', fn (): array => [
        ['key' => 'test.busy', 'label' => 'Hàng đợi bận', 'count' => 3, 'url' => '/admin'],
        ['key' => 'test.idle', 'label' => 'Hàng đợi rảnh', 'count' => 0, 'url' => '/admin'],
    ]);
    $this->actingAs(T::staff(['admin.access']), 'staff');

    $page = visit('/admin')->resize(390, 844)->assertVisible('[data-task="test.busy"]')->assertMissing('[data-task="test.idle"]')
        ->assertSee('1 hàng đợi không có việc')->click('[data-idle-tasks] summary')->assertVisible('[data-task="test.idle"]')->assertNoJavaScriptErrors();

    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
});

it('ô "Lệch đối soát" mở trang Thanh toán ngay tại phần đối soát', function () {
    foreach (range(1, 30) as $i) {
        DB::table('reconciliation_entries')->insert(['source' => 'test', 'reference' => "R{$i}", 'status' => 'mismatch', 'note' => 'Lệch', 'created_at' => now()]);
    }
    $this->actingAs(T::staff(['admin.access', 'payments.view']), 'staff');

    $page = visit('/admin')->resize(390, 500)->click('[data-task="payments.reconciliation_mismatch"]')->assertVisible('#reconciliation')->assertNoJavaScriptErrors();

    expect($page->script('() => location.hash'))->toBe('#reconciliation')
        ->and($page->script('() => new Promise((resolve) => setTimeout(() => { const top = document.querySelector("#reconciliation").getBoundingClientRect().top; resolve(top >= 0 && top < 160); }, 500))'))->toBeTrue();
});

it('số đếm tự cập nhật khi đang mở trang, không tải lại cả trang', function () {
    Hook::onSlot('vani.admin.dashboard.tasks', fn (): array => [
        ['key' => 'test.live', 'label' => 'Đơn cần xác nhận', 'count' => DB::table('reconciliation_entries')->count(), 'url' => '/admin'],
    ]);
    $row = fn (string $reference): array => ['source' => 'test', 'reference' => $reference, 'status' => 'mismatch', 'note' => 'Lệch', 'created_at' => now()];
    DB::table('reconciliation_entries')->insert($row('R1'));
    $this->actingAs(T::staff(['admin.access']), 'staff');

    $page = visit('/admin')->assertSeeIn('[data-task="test.live"]', '1');
    $page->script('() => { window.sameDocument = true; }');
    DB::table('reconciliation_entries')->insert($row('R2'));
    // Tua đồng hồ của trình duyệt quá một nhịp rồi chạm vào trang.
    $page->script('() => { const real = Date.now; Date.now = () => real() + 61000; window.dispatchEvent(new Event("pointerdown")); }');

    $page->assertSeeIn('[data-task="test.live"]', '2')->assertNoJavaScriptErrors();
    expect($page->script('() => window.sameDocument === true'))->toBeTrue();
});
