<?php

use Illuminate\Support\Facades\Mail;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Notification\Application\StaffAlertSettings;
use Modules\Notification\Persistence\Models\NotificationLog;
use Modules\Ordering\Events\OrderPlaced;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Tests\Feature\OrderEditHelpers as H;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../../../Ordering/Tests/Feature/OrderEditHelpers.php';

/*
| L153: khách đặt đơn → nhân viên nhận email. Đơn S 300.000 + phí giao 30.000.
*/
beforeEach(function () {
    H::prepare($this);
    $this->notify = fn (string $emails) => app(Settings::class)->set('core', StaffAlertSettings::NEW_ORDER_EMAILS, $emails);
    $this->alerts = fn (): array => array_values(array_filter(
        array_map(fn (mixed $sent) => $sent->getOriginalMessage(), Mail::mailer('array')->getSymfonyTransport()->messages()->all()),
        fn (mixed $mail): bool => str_starts_with((string) $mail->getSubject(), 'Đơn mới'),
    ));
    $this->again = fn (Order $order) => OrderPlaced::dispatch($order->id, $order->public_id, $order->number, $order->customer_id, (int) $order->total_amount, $order->currency_code);
});

it('mỗi địa chỉ một email có món, tiền, cách thu và link mở đơn; không chép SĐT, địa chỉ khách; chạy lại event không gửi trùng', function () {
    ($this->notify)('chu@example.com, Kho@example.com;chu@example.com');
    $order = ($this->place)();

    $alerts = ($this->alerts)();
    expect(array_map(fn (mixed $mail): string => $mail->getTo()[0]->getAddress(), $alerts))->toBe(['chu@example.com', 'kho@example.com'])
        ->and($alerts[0]->getSubject())->toBe("Đơn mới {$order->number}: 330.000 ₫")
        ->and($alerts[0]->getTextBody())->toContain('Khách: Nguyễn Thị Lan')->toContain('- 1 × Đầm lụa')->toContain('Thu khi giao hàng: 330.000 ₫')
        ->toContain(route('admin.orders.orders.show', ['order' => $order->id]))
        ->not->toContain('912345678')->not->toContain($order->shipping_address['street_line'] ?? '12 Lê Lợi');

    ($this->again)($order);
    expect(($this->alerts)())->toHaveCount(2);
});

it('đơn trả online chưa trả tiền: email nói rõ đang chờ khách trả', function () {
    ($this->notify)('chu@example.com');
    ($this->place)(['payment_method' => 'fake_online']);

    expect(($this->alerts)()[0]->getTextBody())->toContain('Chưa thanh toán, đang chờ khách trả tiền.')->not->toContain('Thu khi giao');
});

it('để trống địa chỉ, đơn nhân viên tạo hộ, đơn đổi hàng: không báo nhân viên', function (string $emails, string $source) {
    $order = ($this->place)();
    ($this->notify)($emails);
    $order->update(['source' => $source]);
    ($this->again)($order);

    expect(NotificationLog::query()->where('type', 'staff_order_placed')->count())->toBe(0);
})->with([
    'để trống' => ['', 'web'],
    'nhân viên tạo hộ' => ['chu@example.com', 'admin'],
    'đơn đổi hàng' => ['chu@example.com', 'exchange'],
]);

it('Admin: lưu được danh sách địa chỉ, địa chỉ sai bị từ chối', function () {
    $this->actingAs(T::staff(['admin.access', 'settings.manage']), 'staff');
    $save = fn (string $value) => $this->put('/admin/settings', ['namespace' => 'core', 'values' => [StaffAlertSettings::NEW_ORDER_EMAILS => $value]]);

    $save('chu@example.com, kho')->assertSessionHasErrors('values.'.StaffAlertSettings::NEW_ORDER_EMAILS);
    $save('chu@example.com, kho@example.com')->assertSessionHasNoErrors();
    expect(app(StaffAlertSettings::class)->newOrderEmails())->toBe(['chu@example.com', 'kho@example.com']);
});
