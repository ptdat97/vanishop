<?php

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Extension\Contracts\Extensions;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Notification\Application\DeliverySettings;
use Modules\Notification\Application\Mail\MailSettings;
use Modules\Notification\Application\SendNotificationJob;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Contracts\NotificationChannel;
use Modules\Notification\Contracts\Notifier;
use Modules\Notification\Persistence\Models\NotificationLog;
use Modules\Notification\Persistence\Models\NotificationTemplate;
use Modules\Notification\Tests\Feature\Fixtures\FakeSmsChannel;
use Modules\Shared\Contracts\Settings;
use Symfony\Component\Mailer\Exception\TransportException;

/*
| `vanishop.live_delivery`: bản thử chạy trên DB chép từ cửa hàng thật không được gửi tin tới khách, dù DB có sẵn SMTP và
| plugin kênh tin đang bật.
*/
beforeEach(function () {
    // SMTP nhập ở Admin trỏ tới cổng không có ai nghe: dùng tới là lỗi kết nối.
    $settings = app(Settings::class);
    foreach ([MailSettings::TRANSPORT => MailSettings::SMTP, MailSettings::HOST => '127.0.0.1', MailSettings::PORT => 1, MailSettings::ENCRYPTION => 'none'] as $key => $value) {
        $settings->set('core', $key, $value);
    }
    $this->mails = fn (): int => Mail::mailer('array')->getSymfonyTransport()->messages()->count();
    $this->sendMail = fn () => Mail::raw('Nội dung', fn (Message $message) => $message->to('khach@example.com')->subject('Xin chào'));

    FakeSmsChannel::$sent = [];
    FakeSmsChannel::$results = [];
    app(Extensions::class)->tag([FakeSmsChannel::class], NotificationChannel::TAG);
    foreach (['mail' => 'Tiêu đề', 'sms' => null] as $channel => $subject) {
        NotificationTemplate::query()->create(['type' => 'order_ready', 'channel' => $channel, 'locale' => 'vi', 'subject' => $subject, 'body' => 'Đơn {{ number }}']);
    }
    $this->notify = fn (): array => app(Notifier::class)
        ->notify(new NotificationRequest('order_ready', 'order_ready:1', new Recipient(phone: '+84912345678', email: 'lan@example.com'), ['number' => 'VN1']));
    $this->states = fn (): array => NotificationLog::query()->pluck('status', 'channel')->all();
});

it('mặc định theo môi trường: chỉ production gửi thật; đặt VANI_LIVE_DELIVERY thì theo giá trị đặt', function (?string $flag, string $environment, bool $live) {
    $before = ['VANI_LIVE_DELIVERY' => $_ENV['VANI_LIVE_DELIVERY'] ?? null, 'APP_ENV' => $_ENV['APP_ENV'] ?? null];
    $write = function (array $values): void {
        foreach ($values as $name => $value) {
            if ($value === null) {
                unset($_ENV[$name], $_SERVER[$name]);
                putenv($name);
            } else {
                $_ENV[$name] = $_SERVER[$name] = $value;
                putenv("{$name}={$value}");
            }
        }
    };

    try {
        $write(['VANI_LIVE_DELIVERY' => $flag, 'APP_ENV' => $environment]);
        $config = require config_path('vanishop.php');
    } finally {
        $write($before);
    }

    expect($config['live_delivery'])->toBe($live);
})->with([
    'production' => [null, 'production', true],
    'staging' => [null, 'staging', false],
    'dev' => [null, 'local', false],
    'để trống ở production' => ['', 'production', true],
    'bật ở staging' => ['true', 'staging', true],
    'tắt trên bản sao chạy như production' => ['false', 'production', false],
]);

it('không gửi thật: email đi theo .env, bỏ qua SMTP nhập ở Admin', function () {
    config(['vanishop.live_delivery' => false]);
    ($this->sendMail)();

    expect(($this->mails)())->toBe(1);
});

it('gửi thật: email đi qua SMTP nhập ở Admin', function () {
    expect(fn () => ($this->sendMail)())->toThrow(TransportException::class)
        ->and(($this->mails)())->toBe(0);
});

it('không gửi thật: không gọi kênh ngoài email, nhật ký ghi lý do đọc được', function () {
    config(['vanishop.live_delivery' => false]);
    ($this->notify)();

    expect(FakeSmsChannel::$sent)->toBe([])
        ->and(($this->states)())->toEqual(['mail' => 'sent', 'sms' => 'skipped'])
        ->and(NotificationLog::query()->where('channel', 'sms')->sole()->only(['error', 'attempts']))->toBe(['error' => SendNotificationJob::NOT_LIVE, 'attempts' => 0]);

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'notifications.view', 'notifications.manage'])->create(), 'staff');
    $this->get('/admin/notifications/logs')->assertInertia(fn (Assert $page) => $page
        ->where('logs', fn (mixed $logs): bool => collect($logs)->firstWhere('channel', 'sms')['error'] === 'Bản chạy thử không gửi tin thật'));
});

it('không gửi thật, gửi lần lượt: kênh sau là email nhận thay', function () {
    config(['vanishop.live_delivery' => false]);
    app(DeliverySettings::class)->save(DeliverySettings::FIRST, ['sms', 'mail']);
    ($this->notify)();

    expect(FakeSmsChannel::$sent)->toBe([])
        ->and(($this->states)())->toEqual(['sms' => 'skipped', 'mail' => 'sent'])
        ->and(($this->mails)())->toBe(1);
});

it('gửi thật: kênh ngoài email được gọi', function () {
    app(Settings::class)->forget('core', MailSettings::TRANSPORT);
    ($this->notify)();

    expect(FakeSmsChannel::$sent)->toHaveCount(1)->and(($this->states)())->toEqual(['mail' => 'sent', 'sms' => 'sent']);
});

it('trang Email gửi đi báo SMTP không được dùng khi không gửi thật', function (bool $live, string $help) {
    config(['vanishop.live_delivery' => $live]);
    MailSettings::define(app(Settings::class));
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'settings.manage'])->create(), 'staff');

    $this->get('/admin/settings/mail')->assertInertia(fn (Assert $page) => $page
        ->where('fields', fn (mixed $fields): bool => str_contains((string) collect($fields)->firstWhere('key', MailSettings::TRANSPORT)['help'], $help)));
})->with([
    'bản thử' => [false, 'Bản chạy thử'],
    'gửi thật' => [true, 'Theo máy chủ'],
]);
