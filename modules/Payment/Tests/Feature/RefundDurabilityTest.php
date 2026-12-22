<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Payment\Application\GatewayRegistry;
use Modules\Payment\Contracts\Data\RefundOutcome;
use Modules\Payment\Events\PaymentCaptured;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Persistence\Models\Refund;
use Modules\Payment\Tests\Feature\Fixtures\FakeOnlineGateway;

/*
| Tiền đã thu phải trả lại khách (đơn đã huỷ, hoặc đơn đã trả bằng lượt khác) thì lệnh hoàn được ghi cùng transaction với
| việc ghi nhận tiền: tiến trình chết ngay sau commit không làm mất lệnh hoàn (L122). Mô phỏng bằng listener sau commit
| ném lỗi — mọi callback sau commit đăng ký sau nó không chạy, kể cả lệnh gọi cổng.
*/

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    app(Extensions::class)->tag([FakeOnlineGateway::class], GatewayRegistry::TAG);
    FakeOnlineGateway::$refunds = [];
    FakeOnlineGateway::$queryResult = null;
    FakeOnlineGateway::$refundOutcome = RefundOutcome::Succeeded;
    FakeOnlineGateway::$refundStatus = null;
    config(['vani.bank-transfer.account' => ['bank' => 'Vietcombank', 'account_number' => '0123456789', 'account_name' => 'CONG TY VANI']]);
    ['s' => $variant] = C::store();
    $this->api = '/api/storefront/v1';

    /** @return array{Payment, array<string, string>} khoản thanh toán của đơn vừa đặt và header xem đơn */
    $this->place = function (string $method) use ($variant): array {
        $created = $this->postJson("{$this->api}/carts")->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $variant->id, 'quantity' => 1], $headers)->assertOk();
        $placed = $this->postJson("{$this->api}/checkout/{$cart}/orders", C::orderPayload(['payment_method' => $method, 'expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => "k-{$cart}"])->assertCreated();

        return [Payment::query()->where('public_id', $placed->json('data.payment.id'))->sole(), ['X-Vani-Order-Token' => $placed->json('data.access_token')]];
    };
    $this->callback = fn (Payment $payment, string $transaction, string $status = 'paid') => $this->postJson('/api/payments/fake_online/callback', FakeOnlineGateway::callbackPayload($payment->public_id, $transaction, $status, 330_000));
    $this->expire = function (Payment $payment): void {
        $payment->update(['expires_at' => now()->subMinute()]);
        $this->artisan('vani:payment:expire')->assertSuccessful();
    };
    $this->dieAfterCapture = fn () => Event::listen(PaymentCaptured::class, static function (): never {
        throw new RuntimeException('tiến trình chết sau commit');
    });
    $this->unrefunded = fn () => DB::table('reconciliation_entries')->where('reference', 'like', 'unrefunded:%')->orderBy('id')->get(['source', 'status', 'payment_id', 'expected', 'actual'])->map(fn (mixed $row) => (array) $row)->all();
});

it('tiền về sau khi đơn hết hạn, tiến trình chết sau commit → lệnh hoàn còn nguyên, job hoàn chốt đúng một lần', function () {
    [$payment] = ($this->place)('fake_online');
    ($this->expire)($payment);
    ($this->dieAfterCapture)();

    ($this->callback)($payment, 'TXN-LATE')->assertStatus(500);
    ($this->callback)($payment, 'TXN-LATE')->assertOk();

    $refund = Refund::query()->sole();
    expect($refund->reason)->toBe('late_payment_after_cancel')
        ->and($refund->amount)->toBe(330_000)
        ->and($refund->status)->toBe('processing')
        ->and(FakeOnlineGateway::$refunds)->toBe([])
        ->and($payment->fresh()->status->value)->toBe('refunded')
        ->and(Order::query()->sole()->payment_status)->toBe('refunded');

    $this->travel(11)->minutes();
    $this->artisan('vani:payment:refunds')->assertSuccessful();
    $this->travel(11)->minutes();
    $this->artisan('vani:payment:refunds')->assertSuccessful();

    expect($refund->fresh()->status)->toBe('completed')
        ->and(FakeOnlineGateway::$refunds)->toHaveCount(1);
});

it('khoản thu trùng, tiến trình chết sau commit → lệnh hoàn còn nguyên, đơn giữ trạng thái đã thanh toán', function () {
    [$first, $headers] = ($this->place)('fake_online');
    ($this->callback)($first, 'TXN-FAIL', 'failed')->assertOk();
    $order = Order::query()->sole();
    $retried = $this->postJson("{$this->api}/orders/{$order->public_id}/payment/retry", [], $headers)->assertOk()->json('data.id');
    ($this->callback)($first, 'TXN-FIRST')->assertOk();
    $second = Payment::query()->where('public_id', $retried)->sole();
    ($this->dieAfterCapture)();

    ($this->callback)($second, 'TXN-SECOND')->assertStatus(500);

    $refund = Refund::query()->sole();
    expect($refund->payment_id)->toBe($second->id)
        ->and($refund->reason)->toBe('duplicate_payment')
        ->and($refund->status)->toBe('processing')
        ->and($first->fresh()->status->value)->toBe('paid')
        ->and($order->fresh()->payment_status)->toBe('paid');
});

it('nhân viên xác nhận chuyển khoản của đơn đã hết hạn, tiến trình chết sau commit → khoản hoàn chờ nhân viên chuyển trả', function () {
    [$payment] = ($this->place)('manual_bank_transfer');
    ($this->expire)($payment);
    expect(Order::query()->sole()->order_status->value)->toBe('cancelled');
    ($this->dieAfterCapture)();
    $this->actingAs(T::staff(['admin.access', 'payments.view', 'payments.confirm']), 'staff');

    $this->post("/admin/payment/payments/{$payment->id}/confirm", ['note' => 'VCB 123'])->assertStatus(500);

    $refund = Refund::query()->sole();
    expect($refund->status)->toBe('requested')
        ->and($refund->amount)->toBe(330_000)
        ->and($payment->fresh()->refunded_amount)->toBe(330_000);
});

it('vani:payment:verify đưa tiền còn giữ của đơn đã huỷ vào "Đối soát lệch" một lần, không tự hoàn', function () {
    [$payment] = ($this->place)('manual_bank_transfer');
    ($this->expire)($payment);
    // Dữ liệu có từ trước khi lệnh hoàn được ghi cùng transaction: đã thu, đơn huỷ, không có lệnh hoàn.
    $payment->update(['status' => 'paid', 'paid_at' => now()]);

    $this->artisan('vani:payment:verify')->assertFailed();
    $this->artisan('vani:payment:verify')->assertSuccessful();

    expect(($this->unrefunded)())->toBe([['source' => 'payment', 'status' => 'mismatch', 'payment_id' => $payment->id, 'expected' => 0, 'actual' => 330_000]])
        ->and(Refund::query()->count())->toBe(0);
});

it('vani:payment:verify chỉ báo lượt thu sau của đơn bị thu trùng', function () {
    [$first] = ($this->place)('manual_bank_transfer');
    $first->update(['status' => 'paid', 'paid_at' => now()->subHour()]);
    $second = $first->replicate()->fill(['public_id' => (string) str()->ulid(), 'paid_at' => now()]);
    $second->save();

    $this->artisan('vani:payment:verify')->assertFailed();

    expect(array_column(($this->unrefunded)(), 'payment_id'))->toBe([$second->id]);
});

it('vani:payment:verify không báo đơn đã trả bình thường và đơn huỷ đã hoàn đủ', function () {
    [$paid] = ($this->place)('manual_bank_transfer');
    $paid->update(['status' => 'paid', 'paid_at' => now()]);
    [$refunded] = ($this->place)('fake_online');
    ($this->expire)($refunded);
    ($this->callback)($refunded, 'TXN-LATE')->assertOk();

    $this->artisan('vani:payment:verify');

    expect($refunded->fresh()->status->value)->toBe('refunded')
        ->and(($this->unrefunded)())->toBe([]);
});
