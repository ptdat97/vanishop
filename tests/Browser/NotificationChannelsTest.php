<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Contracts\Extensions;
use Modules\Notification\Application\DeliverySettings;
use Modules\Notification\Contracts\NotificationChannel;
use Modules\Notification\Persistence\Models\NotificationTemplate;
use Modules\Notification\Tests\Feature\Fixtures\FakeSmsChannel;

require_once __DIR__.'/../../modules/Catalog/Tests/Feature/CatalogTestHelpers.php';

it('kênh gửi: tắt một sự kiện ở một kênh, chọn gửi lần lượt; kênh chưa có mẫu thì mở form tạo mẫu', function () {
    app(Extensions::class)->tag([FakeSmsChannel::class], NotificationChannel::TAG);
    $this->actingAs(T::staff(['admin.access', 'notifications.view', 'notifications.manage']), 'staff');

    visit('/admin/notifications/channels')
        ->assertSee(__('notification::admin.channels_index.subtitle'))
        ->click('[data-toggle="order_cancelled:mail"]')
        ->assertSee(__('notification::messages.channel_toggled'))
        ->click('[data-delivery-form] input[value="first"]')
        ->assertSee(__('notification::admin.channels_index.order'))
        ->fill('[data-marketing-hours] input >> nth=1', '21:00')
        ->screenshot(filename: 'marketing-hours')
        ->click('[data-form-save-bar] button[type="submit"]')
        ->assertSee(__('notification::messages.delivery_saved'))
        ->click('a[href*="type=order_placed&channel=sms"]')
        ->assertPresent('[data-template-form]')
        ->assertValue('[data-template-form] input[list="notification-channels"]', 'sms')
        ->assertNoJavaScriptErrors();

    expect(NotificationTemplate::query()->where('type', 'order_cancelled')->where('active', true)->exists())->toBeFalse()
        ->and(app(DeliverySettings::class)->mode())->toBe(DeliverySettings::FIRST)
        ->and(app(DeliverySettings::class)->marketingHours())->toBe(['from' => '07:00', 'to' => '21:00']);
})->group('browser');
