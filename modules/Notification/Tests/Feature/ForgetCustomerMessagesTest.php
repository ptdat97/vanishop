<?php

use Illuminate\Support\Facades\Mail;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Customer\Application\AccountLifecycle;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Testing\PersonalDataProviderContract;
use Modules\Notification\Application\MessagesPersonalData;
use Modules\Notification\Application\SendNotificationJob;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Contracts\Notifier;
use Modules\Notification\Persistence\Models\NotificationLog;
use Modules\Ordering\Tests\Feature\OrderEditHelpers as H;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../../../Ordering/Tests/Feature/OrderEditHelpers.php';

/*
| L157: ẩn danh khách xoá dữ liệu cá nhân trong nhật ký gửi tin, giữ dòng nhật ký.
*/
beforeEach(function () {
    H::prepare($this);
    $this->anonymize = fn (int $customerId) => ($this->system)(fn () => app(AccountLifecycle::class)->anonymize($customerId, 'staff'));
    $this->log = fn (int $customerId, array $with = []): NotificationLog => NotificationLog::query()->create([
        'idempotency_key' => uniqid('k', true), 'type' => 'order_placed', 'category' => 'transactional', 'channel' => 'mail', 'customer_id' => $customerId,
        'recipient' => 'lan@example.com', 'subject' => 'Chào Lan', 'body' => 'Nội dung', 'meta' => ['ten' => 'Lan'], 'status' => 'sent', 'created_at' => now(), ...$with,
    ]);
    $this->erased = fn (NotificationLog $log): bool => $log->fresh()->only(['recipient', 'subject', 'body', 'meta']) === ['recipient' => '', 'subject' => null, 'body' => null, 'meta' => null];
    $this->sentMails = fn (): int => count(Mail::mailer('array')->getSymfonyTransport()->messages()->all());
});

it('xoá người nhận và nội dung mọi tin của khách, cả tin báo nhân viên; tin của khách khác giữ nguyên', function () {
    app(Settings::class)->set('core', 'orders.new_order_emails', 'chu@example.com');
    $order = ($this->place)();
    $other = ($this->log)(Customer::query()->create(['public_id' => '01JAAAAAAAAAAAAAAAAAAAAAAA', 'phone' => '+84911111111', 'full_name' => 'Người khác'])->id);
    $staffOther = ($this->log)(0, ['customer_id' => null, 'type' => 'staff_order_placed', 'idempotency_key' => "staff_order_placed:{$order->id}9:abc:mail"]);
    $logs = NotificationLog::query()->whereNotIn('id', [$other->id, $staffOther->id])->get();
    expect($logs->pluck('type')->sort()->values()->all())->toBe(['order_placed', 'staff_order_placed']);

    ($this->anonymize)((int) $order->customer_id);

    expect($logs->every($this->erased))->toBeTrue()
        ->and($logs->map(fn (NotificationLog $log): string => $log->fresh()->status)->unique()->all())->toBe(['sent'])
        ->and($other->fresh()->body)->toBe('Nội dung')
        ->and($staffOther->fresh()->body)->toBe('Nội dung');
});

it('tin chờ gửi và tin lỗi thành bỏ qua, không gửi và không gửi lại được', function () {
    $order = ($this->place)();
    $queued = ($this->log)((int) $order->customer_id, ['status' => 'queued']);
    $failed = ($this->log)((int) $order->customer_id, ['status' => 'failed', 'error' => 'từ chối lan@example.com']);
    ($this->anonymize)((int) $order->customer_id);
    $mails = ($this->sentMails)();

    SendNotificationJob::dispatchSync($queued->id);
    // Lần gửi đang chạy đúng lúc ẩn danh trả tin về hàng đợi: lần thử sau thấy nội dung đã xoá thì dừng.
    $queued->fresh()->update(['status' => 'queued', 'error' => 'lan@example.com']);
    SendNotificationJob::dispatchSync($queued->id);
    $this->actingAs(T::staff(['admin.access', 'notifications.view', 'notifications.manage']), 'staff');
    $this->post('/admin/notifications/logs/resend', ['ids' => [$failed->id]])->assertSessionHas('error');

    expect(($this->sentMails)())->toBe($mails)
        ->and($queued->fresh())->status->toBe('skipped')->error->toBe('customer.anonymized')
        ->and($failed->fresh())->status->toBe('skipped')->error->toBe('customer.anonymized');
});

it('tin về đơn cũ gửi sau khi ẩn danh vẫn tới khách, nhật ký không giữ nội dung', function () {
    $order = ($this->place)();
    ($this->anonymize)((int) $order->customer_id);
    $mails = ($this->sentMails)();

    ($this->system)(fn () => app(Notifier::class)->notify(new NotificationRequest('refund_completed', 'refund_completed:1',
        new Recipient(email: 'lan@example.com', customerId: (int) $order->customer_id), ['order_number' => $order->number])));

    $log = NotificationLog::query()->where('type', 'refund_completed')->sole();
    expect(($this->sentMails)())->toBe($mails + 1)->and($log->status)->toBe('sent')->and(($this->erased)($log))->toBeTrue();
});

it('gộp hồ sơ rồi ẩn danh thì xoá cả tin của hồ sơ cũ; mất sự kiện thì vani:customers:replay chạy bù', function () {
    $target = (int) ($this->place)()->customer_id;
    $source = Customer::query()->create(['public_id' => '01JBBBBBBBBBBBBBBBBBBBBBBB', 'phone' => '+84922222222', 'full_name' => 'Lan cũ'])->id;
    $old = ($this->log)($source);
    ($this->system)(fn () => app(AccountLifecycle::class)->merge($source, $target));
    expect($old->fresh()->customer_id)->toBe($target);
    ($this->anonymize)($target);
    expect(($this->erased)($old))->toBeTrue();

    // Cả hai sự kiện mất ngay sau commit.
    $missed = [($this->log)($source), ($this->log)($target)];
    $this->travel(11)->minutes();
    $this->artisan('vani:customers:replay')->assertSuccessful();

    // Hồ sơ gộp trỏ tới hồ sơ đã ẩn danh: chuyển trước, xoá sau trong cùng lần chạy.
    expect(array_filter($missed, $this->erased))->toHaveCount(2);
});

PersonalDataProviderContract::define('messages', fn () => app(MessagesPersonalData::class), customer: function (): int {
    ($this->log)(501);

    return 501;
});

it('L161: bản sao dữ liệu cá nhân ghi loại tin và kênh của tin đã gửi, không có nội dung; tin chưa gửi thì không có', function () {
    ($this->log)(501, ['body' => 'Mã riêng 9911']);
    ($this->log)(501, ['status' => 'failed']);
    ($this->log)(502);

    $entries = app(MessagesPersonalData::class)->entries(501);
    expect($entries)->toHaveCount(1)->and($entries[0]->content)->toBe('Email')->and($entries[0]->item)->not->toBe('order_placed')
        ->and(json_encode($entries))->not->toContain('9911', 'lan@example.com');
});
