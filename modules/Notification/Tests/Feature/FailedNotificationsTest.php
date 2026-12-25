<?php

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Notification\Application\SendNotificationJob;
use Modules\Notification\Persistence\Models\NotificationLog;

require_once __DIR__.'/../../../Catalog/Tests/Feature/CatalogTestHelpers.php';

/*
| Tin gửi lỗi: hiện ở Tổng quan, nhân viên có quyền gửi lại đúng nội dung cũ.
*/
beforeEach(function () {
    $this->log = fn (string $key, array $with = []): NotificationLog => NotificationLog::query()->create([
        'idempotency_key' => $key, 'type' => 'order_placed', 'category' => 'transactional', 'channel' => 'mail', 'recipient' => 'lan@example.com',
        'subject' => 'Tiêu đề cũ', 'body' => 'Nội dung cũ', 'status' => 'failed', 'attempts' => 5, 'error' => 'SMTP hỏng', 'created_at' => now(), ...$with,
    ]);
    $this->as = fn (string ...$permissions) => $this->actingAs(T::staff(['admin.access', ...$permissions]), 'staff');
});

it('gửi lại tin lỗi với nội dung cũ; tin đã gửi trong danh sách chọn không bị gửi lần nữa', function () {
    ($this->as)('notifications.view', 'notifications.manage');
    $failed = ($this->log)('a');
    $sent = ($this->log)('b', ['status' => 'sent', 'attempts' => 1, 'error' => null]);

    $this->post('/admin/notifications/logs/resend', ['ids' => [$failed->id, $sent->id]])->assertSessionHas('success', 'Đã xếp hàng gửi lại 1 tin.');

    $mails = Mail::mailer('array')->getSymfonyTransport()->messages()->all();
    expect($mails)->toHaveCount(1)
        ->and($mails[0]->getOriginalMessage()->getTextBody())->toContain('Nội dung cũ')
        ->and($failed->fresh())->status->toBe('sent')->attempts->toBe(1)->error->toBeNull()
        ->and($sent->fresh())->attempts->toBe(1)
        ->and(DB::table('audit_logs')->where('action', 'notification.resent')->count())->toBe(1);

    $this->post('/admin/notifications/logs/resend', ['ids' => [$failed->id]])->assertSessionHas('error');
});

it('hàng đợi lỗi: tin trở về trạng thái lỗi để bấm lại được', function () {
    ($this->as)('notifications.view', 'notifications.manage');
    $failed = ($this->log)('a');
    Bus::shouldReceive('dispatch')->with(Mockery::type(SendNotificationJob::class))->andThrow(new RuntimeException('Redis hỏng'));

    $this->post('/admin/notifications/logs/resend', ['ids' => [$failed->id]])->assertServerError();

    expect($failed->fresh())->status->toBe('failed')->error->toBe('Redis hỏng');
});

it('Tổng quan đếm tin lỗi trong 7 ngày; người chỉ được xem thì không có ô này và không gửi lại được', function () {
    $failed = ($this->log)('a');
    ($this->log)('b', ['created_at' => now()->subDays(8)]);
    $count = function (): ?int {
        $tasks = null;
        $this->get('/admin')->assertOk()->assertInertia(function (Assert $page) use (&$tasks): void {
            $tasks = $page->toArray()['props']['tasks'] ?? [];
        });

        return collect($tasks)->firstWhere('key', 'notifications.failed')['count'] ?? null;
    };

    ($this->as)('notifications.view', 'notifications.manage');
    expect($count())->toBe(1);

    ($this->as)('notifications.view');
    expect($count())->toBeNull();
    $this->post('/admin/notifications/logs/resend', ['ids' => [$failed->id]])->assertForbidden();
    expect($failed->fresh()->status)->toBe('failed');
});
