<?php

use Illuminate\Support\Facades\Queue;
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
