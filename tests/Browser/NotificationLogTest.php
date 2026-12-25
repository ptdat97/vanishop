<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Notification\Persistence\Models\NotificationLog;

require_once __DIR__.'/../../modules/Catalog/Tests/Feature/CatalogTestHelpers.php';

it('nhật ký gửi tin: chọn tin lỗi rồi gửi lại', function () {
    $log = NotificationLog::query()->create([
        'idempotency_key' => 'order_placed:1:mail', 'type' => 'order_placed', 'category' => 'transactional', 'channel' => 'mail', 'recipient' => 'lan@example.com',
        'subject' => 'Đã nhận đơn', 'body' => 'Nội dung', 'status' => 'failed', 'attempts' => 5, 'error' => 'SMTP hỏng', 'created_at' => now(),
    ]);
    $this->actingAs(T::staff(['admin.access', 'notifications.view', 'notifications.manage']), 'staff');

    visit('/admin/notifications/logs?status=failed')
        ->assertSee('SMTP hỏng')
        ->click('tbody input[type="checkbox"]')
        ->click('[data-resend-notifications]')
        ->assertSee(__('notification::admin.logs_index.resend_confirm_title'))
        ->click('[role="alertdialog"] button[type="submit"]')
        ->assertSee('Đã xếp hàng gửi lại 1 tin.')
        ->assertNoJavaScriptErrors();

    expect($log->fresh()->status)->toBe('sent');
})->group('browser');
