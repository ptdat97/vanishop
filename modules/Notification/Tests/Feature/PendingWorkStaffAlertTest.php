<?php

use Modules\Inventory\Events\StockRanLow;
use Modules\Notification\Application\StaffAlertSettings;
use Modules\Notification\Persistence\Models\NotificationLog;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Tests\Feature\OrderEditHelpers as H;
use Modules\Payment\Contracts\Data\RefundOutcome;
use Modules\Payment\Contracts\Payments;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Persistence\Models\Refund;
use Modules\Payment\Tests\Feature\Fixtures\FakeOnlineGateway;
use Modules\Returns\Contracts\Returns;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\Money;

require_once __DIR__.'/../../../Ordering/Tests/Feature/OrderEditHelpers.php';

/*
| Email báo nhân viên việc đang chờ họ. Đơn S 300.000 + phí giao 30.000.
*/
beforeEach(function () {
    H::prepare($this);
    $this->notify = fn (string $list, string $emails = 'chu@example.com') => app(Settings::class)->set('core', $list, $emails);
    $this->mails = fn (string $type): array => NotificationLog::query()->where('type', $type)->orderBy('id')->get()->all();
    $this->refund = function (Order $order, string $key): void {
        $payment = Payment::query()->where('order_id', $order->id)->sole();
        ($this->system)(fn () => app(Payments::class)->refund($payment->id, Money::of(100_000, 'VND'), 'thử', $key));
    };
});

it('khách gửi yêu cầu đổi/trả: nhân viên nhận email có món, lý do, link; nhân viên tạo hộ thì không báo', function (string $source, int $expected) {
    ($this->notify)(StaffAlertSettings::RETURN_EMAILS, 'cskh@example.com, chu@example.com');
    $order = ($this->place)();
    ($this->deliver)($order);
    ($this->system)(fn () => app(Returns::class)->request($order->id, [(int) $order->lines()->value('id') => 1], 'wrong_size', 'gọi tôi 0912345678', $source));

    $mails = ($this->mails)('staff_return_requested');
    expect($mails)->toHaveCount($expected);
    if ($expected > 0) {
        $return = ReturnRequest::query()->sole();
        expect($mails[0]->subject)->toBe("Yêu cầu đổi/trả {$return->number}")
            ->and($mails[0]->body)->toContain($order->number)->toContain('- 1 × Đầm lụa')->toContain(route('admin.returns.returns.show', $return))
            ->not->toContain('0912345678')->not->toContain('Nguyễn Thị Lan')->not->toContain('{{');
    }
})->with(['khách' => ['customer', 2], 'nhân viên' => ['staff', 0]]);

it('khoản hoàn phải tự chuyển: báo một lần; cổng tự hoàn được thì không báo, cổng lỗi thì báo', function () {
    ($this->notify)(StaffAlertSettings::REFUND_EMAILS);
    $cod = ($this->place)();
    ($this->system)(fn () => app(Payments::class)->collectCodManually(Payment::query()->where('order_id', $cod->id)->sole()->id, 'đã thu'));
    ($this->refund)($cod, 'k1');
    ($this->refund)($cod, 'k1');

    $mails = ($this->mails)('staff_refund_waiting');
    expect($mails)->toHaveCount(1)
        ->and($mails[0]->subject)->toBe("Cần hoàn 100.000 ₫ cho đơn {$cod->number}")
        ->and($mails[0]->body)->toContain(route('admin.payment.payments.index').'#refunds')->not->toContain('{{');

    $online = ($this->place)(['payment_method' => 'fake_online']);
    $payment = Payment::query()->where('order_id', $online->id)->sole();
    $this->postJson('/api/payments/fake_online/callback', FakeOnlineGateway::callbackPayload($payment->public_id, 'TX1', 'paid', 330_000))->assertOk();
    FakeOnlineGateway::$refundOutcome = RefundOutcome::Succeeded;
    ($this->refund)($online, 'k2');
    expect(Refund::query()->where('idempotency_key', 'k2')->value('status'))->toBe('completed')
        ->and(($this->mails)('staff_refund_waiting'))->toHaveCount(1);

    FakeOnlineGateway::$refundOutcome = RefundOutcome::Failed;
    ($this->refund)($online, 'k3');
    FakeOnlineGateway::$refundOutcome = RefundOutcome::Succeeded;
    expect(Refund::query()->where('idempotency_key', 'k3')->value('status'))->toBe('requested')
        ->and(($this->mails)('staff_refund_waiting'))->toHaveCount(2);
});

it('hàng sắp hết: một email gộp ghi số còn lại; để trống địa chỉ thì không báo', function () {
    $order = ($this->place)();
    $variantId = (int) $order->lines()->value('variant_id');
    StockRanLow::dispatch('batch-0', [$variantId => 1]);
    expect(($this->mails)('staff_low_stock'))->toBe([]);

    ($this->notify)(StaffAlertSettings::LOW_STOCK_EMAILS, 'kho@example.com');
    StockRanLow::dispatch('batch-1', [$variantId => 2]);
    StockRanLow::dispatch('batch-1', [$variantId => 2]);
    StockRanLow::dispatch('batch-2', [$variantId => 0]);

    $mails = ($this->mails)('staff_low_stock');
    expect($mails)->toHaveCount(2)
        ->and($mails[0]->body)->toContain('Đầm lụa')->toContain('còn 2')->toContain('filter=low')->not->toContain('{{')
        ->and($mails[1]->body)->toContain('hết hàng')->toContain('filter=out');
});
