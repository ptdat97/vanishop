<?php

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Extension\Contracts\Extensions;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Notification\Application\ChannelRegistry;
use Modules\Notification\Application\CustomerMessages;
use Modules\Notification\Application\DeliveryFallback;
use Modules\Notification\Application\DeliverySettings;
use Modules\Notification\Application\FailedNotifications;
use Modules\Notification\Application\SendNotificationJob;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Data\NotificationType;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Contracts\Data\SendResult;
use Modules\Notification\Contracts\NotificationCatalog;
use Modules\Notification\Contracts\NotificationChannel;
use Modules\Notification\Contracts\Notifier;
use Modules\Notification\Persistence\Models\NotificationLog;
use Modules\Notification\Persistence\Models\NotificationTemplate;
use Modules\Notification\Tests\Feature\Fixtures\FakeSmsChannel;

/*
| Cách gửi khi một tin có nhiều kênh: gửi hết, hoặc lần lượt theo thứ tự ưu tiên có kênh dự phòng.
*/
beforeEach(function () {
    FakeSmsChannel::$sent = [];
    FakeSmsChannel::$results = [];
    app(Extensions::class)->tag([FakeSmsChannel::class], NotificationChannel::TAG);
    foreach (['mail' => 'Tiêu đề', 'sms' => null] as $channel => $subject) {
        NotificationTemplate::query()->create(['type' => 'order_ready', 'channel' => $channel, 'locale' => 'vi', 'subject' => $subject, 'body' => 'Đơn {{ number }}']);
    }
    $this->notify = fn (string $key = 'order_ready:1', ?string $email = 'lan@example.com', ?string $phone = '+84912345678'): array => app(Notifier::class)
        ->notify(new NotificationRequest('order_ready', $key, new Recipient(phone: $phone, email: $email), ['number' => 'VN1']));
    $this->mails = fn (): int => Mail::mailer('array')->getSymfonyTransport()->messages()->count();
    $this->states = fn (string $key = 'order_ready:1'): array => NotificationLog::query()->where('idempotency_key', 'like', "{$key}:%")->pluck('status', 'channel')->all();
    $this->staff = fn (array $permissions = ['notifications.view', 'notifications.manage']) => $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', ...$permissions])->create(), 'staff');
    $this->oneByOne = fn (array $order = ['sms', 'mail']) => app(DeliverySettings::class)->save(DeliverySettings::FIRST, $order);
});

it('mặc định gửi mọi kênh đang bật', function () {
    expect(($this->notify)())->toBe(['mail', 'sms'])
        ->and(($this->states)())->toBe(['mail' => 'sent', 'sms' => 'sent']);
});

it('gửi lần lượt: chỉ kênh ưu tiên đầu gửi, kênh sau không dùng tới; gọi lại không gửi thêm', function () {
    ($this->oneByOne)();
    expect(($this->notify)())->toBe(['sms'])
        ->and(FakeSmsChannel::$sent)->toHaveCount(1)
        ->and(($this->mails)())->toBe(0)
        ->and(($this->states)())->toEqual(['sms' => 'sent', 'mail' => 'skipped']);

    // Đổi thứ tự rồi event chạy lại: vẫn không gửi trùng qua kênh khác.
    ($this->oneByOne)(['mail', 'sms']);
    expect(($this->notify)())->toBe([])->and(($this->mails)())->toBe(0);
});

it('kênh đầu không liên lạc được với khách thì dùng kênh sau ngay', function () {
    ($this->oneByOne)();
    expect(($this->notify)(phone: null))->toBe(['mail'])->and(($this->mails)())->toBe(1);
});

it('kênh đầu báo không gửi được: tin chuyển sang kênh sau, không tính là tin lỗi cần gửi lại', function () {
    ($this->oneByOne)();
    FakeSmsChannel::$results = [SendResult::permanent('invalid phone')];
    ($this->notify)();

    expect(($this->states)())->toEqual(['sms' => 'skipped', 'mail' => 'sent'])
        ->and(($this->mails)())->toBe(1)
        ->and(NotificationLog::query()->where('channel', 'sms')->value('error'))->toBe(DeliveryFallback::REPLACED.'invalid phone')
        ->and(app(FailedNotifications::class)->recentCount())->toBe(0);
});

it('lỗi tạm thời: thử lại một lần rồi mới chuyển kênh; kênh cuối vẫn đủ lịch thử lại', function () {
    Queue::fake();
    ($this->oneByOne)();
    ($this->notify)();
    FakeSmsChannel::$results = [SendResult::retryable('503'), SendResult::retryable('503')];
    $sms = NotificationLog::query()->where('channel', 'sms')->sole();
    $run = fn (NotificationLog $log) => (new SendNotificationJob($log->id))->handle(app(ChannelRegistry::class), app(CustomerMessages::class), app(DeliveryFallback::class));

    $run($sms);
    expect(($this->states)())->toEqual(['sms' => 'queued', 'mail' => 'standby']);
    $run($sms);
    expect(($this->states)())->toEqual(['sms' => 'skipped', 'mail' => 'queued']);
    Queue::assertPushed(SendNotificationJob::class, 2);
});

it('mọi kênh đều lỗi: tin cuối ở trạng thái lỗi để nhân viên gửi lại', function () {
    ($this->oneByOne)(['mail', 'sms']);
    FakeSmsChannel::$results = [SendResult::permanent('blocked')];
    Mail::shouldReceive('send')->andThrow(new RuntimeException('smtp down'));
    Queue::fake();
    ($this->notify)();
    $run = fn (string $channel) => (new SendNotificationJob((int) NotificationLog::query()->where('channel', $channel)->value('id')))->handle(app(ChannelRegistry::class), app(CustomerMessages::class), app(DeliveryFallback::class));
    $run('mail');
    $run('mail');
    $run('sms');

    expect(($this->states)())->toEqual(['mail' => 'skipped', 'sms' => 'failed'])
        ->and(app(FailedNotifications::class)->recentCount())->toBe(1);
});

it('ẩn danh khách: kênh dự phòng đang chờ cũng bị xoá nội dung và không gửi', function () {
    Queue::fake();
    ($this->oneByOne)();
    app(Notifier::class)->notify(new NotificationRequest('order_ready', 'order_ready:9', new Recipient(phone: '+84912345678', email: 'lan@example.com', customerId: 77), ['number' => 'VN1']));
    app(CustomerMessages::class)->forget(77, []);

    expect(($this->states)('order_ready:9'))->toEqual(['sms' => 'skipped', 'mail' => 'skipped'])
        ->and(NotificationLog::query()->pluck('recipient')->unique()->all())->toBe(['']);
});

it('Admin: bảng sự kiện × kênh bật tắt được; tắt loại tin dùng mẫu mặc định thì thôi gửi', function () {
    app(NotificationCatalog::class)->define(new NotificationType('plugin_hello', 'Chào', [], ['mail' => ['subject' => 'Chào', 'body' => 'Xin chào']]));
    ($this->staff)();
    $cell = fn (string $type, string $channel): string => collect($this->get('/admin/notifications/channels')->assertOk()->viewData('page')['props']['rows'])->firstWhere('type', $type)['channels'][$channel];
    $toggle = fn (string $type, string $channel, bool $on) => $this->post('/admin/notifications/channels/toggle', compact('type', 'channel', 'on'));

    $this->get('/admin/notifications/channels')->assertInertia(fn (Assert $page) => $page->component('Notification::Channels/Index')
        ->where('mode', 'all')->where('channels', [['code' => 'mail', 'label' => 'Email'], ['code' => 'sms', 'label' => 'sms']]));
    expect($cell('order_placed', 'mail'))->toBe('on')->and($cell('order_placed', 'sms'))->toBe('missing')->and($cell('plugin_hello', 'mail'))->toBe('on');

    $toggle('order_placed', 'mail', false)->assertSessionHas('success');
    expect($cell('order_placed', 'mail'))->toBe('off');
    $toggle('order_placed', 'mail', true);
    expect($cell('order_placed', 'mail'))->toBe('on');
    $toggle('order_placed', 'sms', true)->assertSessionHas('error');

    $toggle('plugin_hello', 'mail', false)->assertSessionHas('success');
    expect($cell('plugin_hello', 'mail'))->toBe('off')
        ->and(app(Notifier::class)->notify(new NotificationRequest('plugin_hello', 'hello:1', new Recipient(email: 'lan@example.com'), [])))->toBe([]);
    $toggle('plugin_hello', 'mail', true);
    expect(app(Notifier::class)->notify(new NotificationRequest('plugin_hello', 'hello:2', new Recipient(email: 'lan@example.com'), [])))->toBe(['mail']);
});

it('Admin: lưu cách gửi và thứ tự kênh; kênh lạ bị từ chối; chỉ người có quyền sửa', function () {
    ($this->staff)();
    $this->put('/admin/notifications/channels', ['mode' => 'first', 'order' => ['sms', 'mail']])->assertSessionHasNoErrors();
    expect(app(DeliverySettings::class)->mode())->toBe('first')->and(app(DeliverySettings::class)->order())->toBe(['sms', 'mail']);
    $this->put('/admin/notifications/channels', ['mode' => 'first', 'order' => ['fax']])->assertSessionHasErrors('order.0');

    ($this->staff)(['notifications.view']);
    $this->get('/admin/notifications/channels')->assertOk();
    $this->put('/admin/notifications/channels', ['mode' => 'all', 'order' => ['mail', 'sms']])->assertForbidden();
    $this->post('/admin/notifications/channels/toggle', ['type' => 'order_placed', 'channel' => 'mail', 'on' => false])->assertForbidden();
});
