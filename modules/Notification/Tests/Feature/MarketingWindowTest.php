<?php

use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Customer\Application\ConsentService;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Extension\Contracts\Extensions;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Notification\Application\DeliverySettings;
use Modules\Notification\Application\FailedNotifications;
use Modules\Notification\Application\MarketingWindow;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Contracts\NotificationChannel;
use Modules\Notification\Contracts\Notifier;
use Modules\Notification\Persistence\Models\NotificationLog;
use Modules\Notification\Persistence\Models\NotificationTemplate;
use Modules\Notification\Tests\Feature\Fixtures\FakeSmsChannel;

require_once __DIR__.'/../../../Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Tin quảng cáo chỉ gửi trong khung giờ của cửa hàng (giờ cửa hàng; mặc định theo quy định của nước cửa hàng); ngoài giờ nằm chờ rồi tự gửi. Tin giao
| dịch không bị giữ.
*/
beforeEach(function () {
    FakeSmsChannel::$sent = [];
    FakeSmsChannel::$results = [];
    app(Extensions::class)->tag([FakeSmsChannel::class], NotificationChannel::TAG);
    NotificationTemplate::query()->create(['type' => 'promo', 'channel' => 'sms', 'locale' => 'vi', 'subject' => null, 'body' => 'Giảm 30%']);
    $this->customer = H::account();
    app(ConsentService::class)->set($this->customer->id, 'sms', 'marketing', true, 'test');
    $this->at = fn (string $time) => $this->travelTo(Carbon::parse($time, 'Asia/Ho_Chi_Minh'));
    $this->send = fn (string $key = 'promo:1', string $category = NotificationRequest::MARKETING): array => app(Notifier::class)
        ->notify(new NotificationRequest('promo', $key, new Recipient(phone: $this->customer->phone, customerId: $this->customer->id), [], $category));
    $this->log = fn (string $key = 'promo:1'): NotificationLog => NotificationLog::query()->where('idempotency_key', "{$key}:sms")->sole();
});

it('gửi ngay trong giờ, giữ lại ngoài giờ; mốc cuối không được gửi', function (string $time, bool $sent) {
    ($this->at)("2026-12-26 {$time}");
    ($this->send)();

    expect(FakeSmsChannel::$sent)->toHaveCount($sent ? 1 : 0)
        ->and(($this->log)()->only(['status', 'attempts', 'error']))->toBe($sent
            ? ['status' => 'sent', 'attempts' => 1, 'error' => null]
            : ['status' => 'queued', 'attempts' => 0, 'error' => MarketingWindow::WAITING]);
})->with([['06:59', false], ['07:00', true], ['21:59', true], ['22:00', false], ['00:30', false]]);

it('tới giờ thì gửi đúng một lần; chưa tới giờ lệnh không làm gì', function () {
    ($this->at)('2026-12-26 23:00');
    ($this->send)();
    $this->artisan('vani:notifications:release-marketing')->assertSuccessful();
    expect(FakeSmsChannel::$sent)->toBe([])->and(app(FailedNotifications::class)->recentCount())->toBe(0);

    ($this->at)('2026-12-27 07:00');
    $this->artisan('vani:notifications:release-marketing')->assertSuccessful();
    $this->artisan('vani:notifications:release-marketing')->assertSuccessful();
    expect(FakeSmsChannel::$sent)->toHaveCount(1)->and(($this->log)()->status)->toBe('sent')->and(($this->log)()->error)->toBeNull();
});

it('khách huỷ nhận tin trong lúc chờ thì không gửi', function () {
    ($this->at)('2026-12-26 23:00');
    ($this->send)();
    app(ConsentService::class)->set($this->customer->id, 'sms', 'marketing', false, 'test');

    ($this->at)('2026-12-27 08:00');
    app(MarketingWindow::class)->release();
    expect(FakeSmsChannel::$sent)->toBe([])->and(($this->log)()->only(['status', 'error']))->toBe(['status' => 'skipped', 'error' => 'consent.missing']);
});

it('tin giao dịch gửi ngay cả ban đêm', function () {
    ($this->at)('2026-12-26 23:00');
    ($this->send)('order:1', NotificationRequest::TRANSACTIONAL);
    expect(FakeSmsChannel::$sent)->toHaveCount(1);
});

it('Admin đổi khung giờ: có tác dụng ngay với tin đang chờ; giờ sai bị từ chối; lưu cách gửi không mất khung giờ', function () {
    ($this->at)('2026-12-26 22:30');
    ($this->send)();
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'notifications.view', 'notifications.manage'])->create(), 'staff');
    $url = '/admin/notifications/channels';
    $save = fn (array $hours) => $this->put($url, ['mode' => 'all', 'order' => ['mail', 'sms'], ...$hours]);

    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('marketingHours', ['from' => '07:00', 'to' => '22:00']));
    $this->get('/admin/notifications/logs')->assertInertia(fn (Assert $page) => $page->where('logs.0.error', __('notification::labels.log_error')[MarketingWindow::WAITING]));
    $save(['marketing_hours' => ['from' => '22:00', 'to' => '07:00']])->assertSessionHasErrors('marketing_hours.to');
    $save(['marketing_hours' => ['from' => '8h', 'to' => '20:00']])->assertSessionHasErrors('marketing_hours.from');
    $save(['marketing_hours' => ['from' => '08:00', 'to' => '23:00']])->assertSessionHasNoErrors();
    $save([])->assertSessionHasNoErrors();
    $save(['marketing_hours' => ['from' => '08:00', 'to' => '']])->assertSessionHasErrors('marketing_hours.to');
    expect(app(DeliverySettings::class)->marketingHours())->toBe(['from' => '08:00', 'to' => '23:00'])
        ->and(app(MarketingWindow::class)->release())->toBe(1)->and(FakeSmsChannel::$sent)->toHaveCount(1);
});

it('không quy định nào và Admin để trống: gửi mọi lúc; để trống cả hai ô thì bỏ khung giờ riêng', function () {
    config(['vanishop.locale.country' => 'US']);
    ($this->at)('2026-12-26 23:00');
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'notifications.view', 'notifications.manage'])->create(), 'staff');
    $save = fn (string $from, string $to) => $this->put('/admin/notifications/channels', ['mode' => 'all', 'order' => ['mail', 'sms'], 'marketing_hours' => ['from' => $from, 'to' => $to]])->assertSessionHasNoErrors();

    $save('08:00', '20:00');
    expect(app(DeliverySettings::class)->marketingAllowedNow())->toBeFalse();
    $save('', '');
    expect(app(DeliverySettings::class)->marketingHours())->toBeNull();
    ($this->send)();
    expect(FakeSmsChannel::$sent)->toHaveCount(1);
});
