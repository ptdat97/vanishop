<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Application\Operations\RunOperationTaskJob;

/*
| Admin → Hệ thống → Tác vụ vận hành trên trình duyệt thật: lọc theo loại chạy, hộp xác nhận ghi rõ loại chạy.
*/

it('lọc theo loại chạy; hộp xác nhận ghi tác vụ nào chạy luôn, tác vụ nào chạy ngầm', function () {
    Queue::fake();
    $this->actingAs(T::staff(['admin.access', 'system.monitor', 'system.operations.run']), 'staff');
    $now = __('payment::texts.operations.expire.label');
    $background = __('catalog::texts.operations.rebuild_listing.label');

    visit('/admin/operations')
        ->assertSee($now)->assertSee($background)
        ->click('button[role=combobox][aria-label="Loại chạy"]')->click('[role="option"] >> text=Chạy ngầm')
        ->assertDontSee($now)->assertSee($background)
        ->click('button[role=combobox][aria-label="Loại chạy"]')->click('[role="option"] >> text=Mọi loại chạy')
        ->click('input[aria-label="Chọn '.$now.'"]')->click('input[aria-label="Chọn '.$background.'"]')
        ->click('[data-operations-run]')
        ->assertSeeIn('[data-confirm-details]', 'Chạy luôn, trang chờ đến khi xong: '.$now)
        ->assertSeeIn('[data-confirm-details]', 'Chạy ngầm, xem kết quả sau: '.$background)
        ->press('Thôi')
        ->click('input[aria-label="Chọn '.$now.'"]')
        ->click('[data-operations-run]')
        ->click('[role="alertdialog"] button[type="submit"]')
        ->assertSee('Đang chạy ngầm 1 tác vụ')
        ->assertNoJavaScriptErrors();

    Queue::assertPushed(RunOperationTaskJob::class, 1);
});

it('tab Việc nền bị lỗi: việc chỉ chạy một lần không có nút chạy lại, việc còn lại chạy lại được', function () {
    foreach (['Modules\\Fulfillment\\Application\\BookShipmentJob' => 3, 'Modules\\Inventory\\Application\\ApplyStockChunkJob' => 1] as $class => $tries) {
        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => json_encode(['displayName' => $class, 'maxTries' => $tries, 'attempts' => 1, 'data' => []]), 'exception' => 'RuntimeException: hãng không trả lời', 'failed_at' => now()]);
    }
    $this->actingAs(T::staff(['admin.access', 'system.monitor', 'system.operations.run']), 'staff');

    visit('/admin/operations')
        ->click('Việc nền bị lỗi')
        ->assertSee('hãng không trả lời')->assertCount('[data-not-retryable]', 1)
        ->click('input[aria-label="Chọn Apply Stock Chunk Job"]')->assertDisabled('[data-failed-jobs-retry]')
        ->click('input[aria-label="Chọn Apply Stock Chunk Job"]')
        ->click('input[aria-label="Chọn Book Shipment Job"]')
        ->click('[data-failed-jobs-retry]')
        ->click('[role="alertdialog"] button[type="submit"]')
        ->assertSee('Đã xếp hàng chạy lại 1 việc')
        ->assertDontSee('Book Shipment Job')->assertSee('Apply Stock Chunk Job')
        ->assertNoJavaScriptErrors();
});

it('tab Bộ nhớ đệm: làm mới một trang, làm mới phần đã chọn, địa chỉ sai báo ngay tại ô', function () {
    $this->actingAs(T::staff(['admin.access', 'system.monitor', 'system.cache.clear', 'settings.manage']), 'staff');

    visit('/admin/operations')
        ->click('Bộ nhớ đệm')
        ->assertSee('Kho cache hoạt động')
        ->fill('input[name="url"]', 'https://cua-hang-khac.example/')->click('[data-cache-page]')
        ->assertSee('Địa chỉ này không thuộc cửa hàng.')
        ->fill('input[name="url"]', '/')->click('[data-cache-page]')
        ->assertSee('Đã làm mới trang /.')
        ->click('input[aria-label="Chọn Trang sản phẩm"]')
        ->click('[data-cache-refresh]')
        ->assertSeeIn('[data-confirm-details]', 'Trang sản phẩm')
        ->click('[role="alertdialog"] button[type="submit"]')
        ->assertSee('Đã làm mới: Trang sản phẩm.')
        ->assertNoJavaScriptErrors();
});
