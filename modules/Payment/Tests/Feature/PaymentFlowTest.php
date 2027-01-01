<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Extension\Facades\Hook;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Ordering\Application\OrderCommands;
use Modules\Ordering\Application\OrderQueries;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderTransitionRejected;
use Modules\Ordering\Contracts\OrderTransitions;
use Modules\Ordering\Events\OrderCancellationRecorded;
use Modules\Ordering\Events\OrderCancelled;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Payment\Application\GatewayRegistry;
use Modules\Payment\Application\Listeners\OrderPaymentPanel;
use Modules\Payment\Application\PaymentLabels;
use Modules\Payment\Application\PaymentService;
use Modules\Payment\Application\ReconciliationLedger;
use Modules\Payment\Application\RefundService;
use Modules\Payment\Contracts\Data\GatewayPaymentStatus;
use Modules\Payment\Contracts\Data\GatewayStatus;
use Modules\Payment\Contracts\Data\RefundOutcome;
use Modules\Payment\Contracts\Data\RefundResult;
use Modules\Payment\Contracts\Payments;
use Modules\Payment\Contracts\RefundPayout;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Persistence\Models\Refund;
use Modules\Payment\Tests\Feature\Fixtures\FakeCollectOnDeliveryGateway;
use Modules\Payment\Tests\Feature\Fixtures\FakeOnlineGateway;
use Modules\Payment\Tests\Feature\Fixtures\FakeRespondingGateway;
use Modules\Payment\Tests\Fixtures\LimitedPayout;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\ExternalCallInTransaction;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    app(Extensions::class)->tag([FakeOnlineGateway::class], GatewayRegistry::TAG);
    FakeOnlineGateway::$refunds = [];
    FakeOnlineGateway::$queryResult = null;
    FakeOnlineGateway::$refundOutcome = RefundOutcome::Succeeded;
    FakeOnlineGateway::$refundStatus = null;
    FakeOnlineGateway::$lastContext = null;
    FakeOnlineGateway::$lastInitiated = null;
    config(['vani.bank-transfer.account' => ['bank' => 'Vietcombank', 'account_number' => '0123456789', 'account_name' => 'CONG TY VANI']]);

    ['brand' => $this->brand, 's' => $this->s] = C::store();
    $this->api = '/api/storefront/v1';
    $this->headers = [];
    $this->order = function (string $method, array $vouchers = [], int $expected = 330_000, string $key = 'order-key-0001') {
        $created = $this->postJson("{$this->api}/carts", [], $this->headers)->assertCreated();
        $headers = [...$this->headers, 'X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
        $this->putJson("{$this->api}/carts/{$cart}/vouchers", ['voucher_codes' => $vouchers], $headers)->assertOk();

        return $this->postJson("{$this->api}/checkout/{$cart}/orders", C::orderPayload(['payment_method' => $method, 'expected_total' => $expected]), [...$headers, 'Idempotency-Key' => $key]);
    };
    $this->callback = fn (string $paymentId, string $txn, string $status = 'paid', int $amount = 330_000) => $this->postJson('/api/payments/fake_online/callback', FakeOnlineGateway::callbackPayload($paymentId, $txn, $status, $amount));
    $this->orderRow = fn () => Order::query()->withoutGlobalScopes()->sole();
    $this->reserved = fn () => (int) DB::table('stock_levels')->where('variant_id', $this->s->id)->value('reserved');
});

it('quote liệt kê các cổng khả dụng', function () {
    $created = $this->postJson("{$this->api}/carts", [], $this->headers);
    $headers = [...$this->headers, 'X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->postJson("{$this->api}/carts/{$created->json('data.id')}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers);

    $methods = $this->postJson("{$this->api}/checkout/{$created->json('data.id')}/quote", [], $headers)->json('data.payment_methods');
    expect(array_column($methods, 'code'))->toBe(['manual_bank_transfer', 'cod', 'fake_online']);

    T::seed(function () {
        app(Settings::class)->set('vani.cod', 'max_amount', 100_000);
        app(Settings::class)->set('vani.bank-transfer', 'account_number', '');
    });
    $methods = $this->postJson("{$this->api}/checkout/{$created->json('data.id')}/quote", [], $headers)->json('data.payment_methods');
    expect(array_column($methods, 'code'))->toBe(['fake_online']);
});

it('COD mặc định: đơn chờ nhân viên xác nhận (ADR-046), payment chờ thu, không hết hạn, chưa có vận đơn', function () {
    ($this->order)('cod')->assertCreated()
        ->assertJsonPath('data.payment.method', 'cod')
        ->assertJsonPath('data.payment.status', 'pending')
        ->assertJsonPath('data.payment.action.type', 'none')
        ->assertJsonPath('data.payment.expires_at', null);

    expect(($this->orderRow)()->order_status->value)->toBe('pending')
        ->and(($this->orderRow)()->payment_status)->toBe('cod_pending')
        ->and(DB::table('order_events')->where('type', 'status_changed')->exists())->toBeFalse()
        ->and(DB::table('shipments')->exists())->toBeFalse();
});

it('COD bật tự xác nhận (điểm mở rộng): đơn xác nhận ngay với nguồn system, tạo vận đơn', function () {
    C::autoConfirmCod();
    ($this->order)('cod')->assertCreated();

    expect(($this->orderRow)()->order_status->value)->toBe('processing')
        ->and(DB::table('order_events')->where('type', 'status_changed')->where('to_status', 'confirmed')->first(['reason', 'source']))->toEqual((object) ['reason' => 'cod_auto_confirm', 'source' => 'system'])
        ->and(DB::table('shipments')->count())->toBe(1);
});

it('online: redirect → IPN hợp lệ → đơn đã thanh toán + xác nhận; IPN trùng không xử lý lại', function () {
    $response = ($this->order)('fake_online')->assertCreated()
        ->assertJsonPath('data.payment.action.type', 'redirect')
        ->assertJsonPath('data.payment.status', 'pending');
    $paymentId = $response->json('data.payment.id');
    expect($response->json('data.payment.action.url'))->toBe("https://pay.example/checkout/{$paymentId}")
        ->and($response->json('data.payment.expires_at'))->not->toBeNull()
        ->and(($this->orderRow)()->order_status->value)->toBe('pending')
        ->and(($this->orderRow)()->payment_status)->toBe('unpaid');

    ($this->callback)($paymentId, 'TXN-1')->assertOk()->assertExactJson(['RspCode' => '00']);
    ($this->callback)($paymentId, 'TXN-1')->assertOk();

    $order = ($this->orderRow)();
    expect($order->order_status->value)->toBe('processing')
        ->and($order->payment_status)->toBe('paid')
        ->and(DB::table('payment_transactions')->where('type', 'callback')->count())->toBe(1)
        ->and(DB::table('order_events')->where('order_id', $order->id)->where('type', 'status_changed')->where('to_status', 'confirmed')->value('source'))->toBe('gateway:fake_online');

    $this->getJson("{$this->api}/payments/{$paymentId}", $this->headers)->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.order.number', $order->number)->assertJsonPath('data.action', null);
});

it('online: thanh toán thành công giữ reservation khỏi job hết hạn', function () {
    $paymentId = ($this->order)('fake_online')->assertCreated()->json('data.payment.id');
    $reservationKey = (string) ($this->orderRow)()->reservation_key;
    DB::table('stock_reservations')->where('reservation_key', $reservationKey)->update(['expires_at' => now()->subMinute()]);

    ($this->callback)($paymentId, 'TXN-RETAIN')->assertOk();
    $this->artisan('vani:inventory:release-expired')->assertSuccessful();

    expect(DB::table('stock_reservations')->where('reservation_key', $reservationKey)->value('status'))->toBe('active')
        ->and(DB::table('stock_reservations')->where('reservation_key', $reservationKey)->value('expires_at'))->toBeNull()
        ->and(($this->reserved)())->toBe(1);
});

it('online: job hết hạn thanh toán chậm, hàng giữ đã tự nhả rồi IPN mới về → giữ lại hàng, xác nhận đơn (L80)', function () {
    $paymentId = ($this->order)('fake_online')->assertCreated()->json('data.payment.id');
    DB::table('stock_reservations')->update(['expires_at' => now()->subMinute()]);
    $this->artisan('vani:inventory:release-expired')->assertSuccessful();
    expect(($this->reserved)())->toBe(0)->and(($this->orderRow)()->order_status->value)->toBe('pending');

    ($this->callback)($paymentId, 'TXN-AFTER-RELEASE')->assertOk();

    $order = ($this->orderRow)();
    expect(($this->reserved)())->toBe(1)
        ->and(DB::table('stock_reservations')->where('reservation_key', $order->reservation_key)->where('status', 'active')->value('expires_at'))->toBeNull()
        ->and($order->order_status->value)->not->toBe('pending')->not->toBe('cancelled')
        ->and($order->payment_status)->toBe('paid')
        ->and(DB::table('refunds')->count())->toBe(0);
});

it('online: hàng giữ đã tự nhả và đã bán hết trước khi IPN về → huỷ đơn, tự hoàn tiền, không xác nhận im lặng (L80)', function () {
    $paymentId = ($this->order)('fake_online')->assertCreated()->json('data.payment.id');
    DB::table('stock_reservations')->update(['expires_at' => now()->subMinute()]);
    $this->artisan('vani:inventory:release-expired')->assertSuccessful();
    DB::table('stock_levels')->where('variant_id', $this->s->id)->update(['reserved' => DB::raw('on_hand')]);

    ($this->callback)($paymentId, 'TXN-SOLD-OUT')->assertOk();

    $order = ($this->orderRow)();
    expect($order->order_status->value)->toBe('cancelled')
        ->and(DB::table('order_events')->where('order_id', $order->id)->where('to_status', 'cancelled')->value('reason'))->toBe('stock_unavailable_after_payment')
        ->and(Payment::query()->withoutGlobalScopes()->sole()->status->value)->toBe('refunded')
        ->and(DB::table('refunds')->value('status'))->toBe('completed')
        ->and(DB::table('stock_reservations')->where('reservation_key', $order->reservation_key)->where('status', 'active')->count())->toBe(0);
});

it('online: callback pending được cập nhật thành paid khi cổng giữ nguyên mã giao dịch', function () {
    $paymentId = ($this->order)('fake_online')->assertCreated()->json('data.payment.id');

    ($this->callback)($paymentId, 'TXN-1', 'pending')->assertOk();
    ($this->callback)($paymentId, 'TXN-1', 'paid')->assertOk();
    ($this->callback)($paymentId, 'TXN-1', 'paid')->assertOk();

    expect(Payment::query()->withoutGlobalScopes()->sole()->status->value)->toBe('paid')
        ->and(DB::table('payment_transactions')->where('gateway_transaction_id', 'TXN-1')->count())->toBe(2)
        ->and(DB::table('payment_transactions')->where('gateway_transaction_id', 'TXN-1')->where('status', 'paid')->count())->toBe(1)
        ->and(($this->orderRow)()->payment_status)->toBe('paid');
});

it('cổng tự định dạng phản hồi (CallbackResponder): mọi kết quả đi qua cổng, HTTP 200 kèm mã riêng', function () {
    app(Extensions::class)->tag([FakeRespondingGateway::class], GatewayRegistry::TAG);
    $paymentId = ($this->order)('fake_responding')->json('data.payment.id');
    $send = fn (array $payload) => $this->postJson('/api/payments/fake_responding/callback', $payload)->assertOk();

    $send([...FakeOnlineGateway::callbackPayload($paymentId, 'TXN-1', 'paid', 330_000), 'amount' => '1'])->assertExactJson(['code' => 'invalid', 'txn' => null]);
    $send(FakeOnlineGateway::callbackPayload('01JUNKNOWNPAYMENT000000000', 'TXN-1', 'paid', 330_000))->assertJsonPath('code', 'not_found');
    $send(FakeOnlineGateway::callbackPayload($paymentId, 'TXN-1', 'paid', 1_000))->assertJsonPath('code', 'amount_mismatch');
    expect(Payment::query()->withoutGlobalScopes()->sole()->status->value)->toBe('pending');

    $send(FakeOnlineGateway::callbackPayload($paymentId, 'TXN-2', 'paid', 330_000))->assertExactJson(['code' => 'applied', 'txn' => 'TXN-2']);
    $send(FakeOnlineGateway::callbackPayload($paymentId, 'TXN-2', 'paid', 330_000))->assertJsonPath('code', 'duplicate');
    expect(Payment::query()->withoutGlobalScopes()->sole()->status->value)->toBe('paid');
});

it('online: chữ ký sai bị từ chối; sai số tiền vào đối soát và lần đúng được nhận', function () {
    $paymentId = ($this->order)('fake_online')->json('data.payment.id');

    $this->postJson('/api/payments/fake_online/callback', [...FakeOnlineGateway::callbackPayload($paymentId, 'TXN-1', 'paid', 330_000), 'amount' => '1'])
        ->assertStatus(400)->assertJsonPath('error.code', 'payment.invalid_callback');
    ($this->callback)($paymentId, 'TXN-2', 'paid', 1_000)->assertOk();

    expect(DB::table('payment_transactions')->where('gateway_transaction_id', 'TXN-2')->exists())->toBeFalse()
        ->and(DB::table('reconciliation_entries')->where('source', 'payment')->where('reference', "amount:{$paymentId}:1000VND")->exists())->toBeTrue();

    ($this->callback)($paymentId, 'TXN-2', 'paid', 330_000)->assertOk();
    $this->postJson('/api/payments/cod/callback', [])->assertNotFound();
    $this->postJson('/api/payments/khong-co/callback', [])->assertNotFound();

    expect(Payment::query()->withoutGlobalScopes()->sole()->status->value)->toBe('paid')
        ->and(($this->orderRow)()->payment_status)->toBe('paid')
        ->and(DB::table('payment_transactions')->where('gateway_transaction_id', 'TXN-2')->count())->toBe(1);
});

it('online: hết hạn thanh toán → huỷ đơn, nhả hàng, hoàn lượt voucher; IPN muộn → tự hoàn tiền', function () {
    C::promotion([], ['GIAM10' => 10]);
    $paymentId = ($this->order)('fake_online', ['GIAM10'], 300_000)->assertCreated()->json('data.payment.id');
    expect(($this->reserved)())->toBe(1)->and(DB::table('vouchers')->value('used_count'))->toEqual(1);

    $this->travel(16)->minutes();
    $this->artisan('vani:payment:expire')->assertSuccessful();

    $order = ($this->orderRow)();
    expect($order->order_status->value)->toBe('cancelled')
        ->and(DB::table('order_events')->where('to_status', 'cancelled')->value('reason'))->toBe('payment_timeout')
        ->and(($this->reserved)())->toBe(0)
        ->and(DB::table('vouchers')->value('used_count'))->toEqual(0)
        ->and(Payment::query()->withoutGlobalScopes()->sole()->status->value)->toBe('expired')
        ->and($order->payment_status)->toBe('voided');

    ($this->callback)($paymentId, 'TXN-LATE', 'paid', 300_000)->assertOk();

    $payment = Payment::query()->withoutGlobalScopes()->sole();
    expect($payment->status->value)->toBe('refunded')
        ->and(DB::table('refunds')->value('status'))->toBe('completed')
        ->and(DB::table('refunds')->value('reason'))->toBe('late_payment_after_cancel')
        ->and(($this->orderRow)()->payment_status)->toBe('refunded')
        ->and(($this->orderRow)()->order_status->value)->toBe('cancelled');
});

it('online: không nhận IPN → job truy vấn cổng ghi nhận thanh toán', function () {
    $paymentId = ($this->order)('fake_online')->json('data.payment.id');
    FakeOnlineGateway::$queryResult = new GatewayStatus(GatewayPaymentStatus::Paid, 'TXN-Q', Money::vnd(330_000));

    $this->artisan('vani:payment:reconcile')->assertSuccessful();
    expect(Payment::query()->withoutGlobalScopes()->sole()->status->value)->toBe('pending');

    $this->travel(6)->minutes();
    $this->artisan('vani:payment:reconcile')->assertSuccessful();
    expect(Payment::query()->withoutGlobalScopes()->where('public_id', $paymentId)->sole()->status->value)->toBe('paid')
        ->and(($this->orderRow)()->order_status->value)->toBe('processing');
});

it('huỷ đơn chuyển khoản đã thu vẫn lập khoản hoàn và nhả hàng khi thông báo sau commit bị mất', function () {
    C::promotion([], ['GIAM10' => 1]);
    ($this->order)('manual_bank_transfer', ['GIAM10'], 300_000)->assertCreated();
    $payment = Payment::query()->sole();
    $this->actingAs(T::staff(['admin.access', 'payments.confirm', 'orders.cancel']), 'staff');
    $this->post("/admin/payment/payments/{$payment->id}/confirm", ['note' => 'VCB 123'])->assertSessionHasNoErrors();
    $order = ($this->orderRow)();
    Event::fake([OrderCancelled::class]);

    $this->post("/admin/orders/orders/{$order->id}/cancel", ['reason' => 'Khách yêu cầu huỷ'])->assertSessionHasNoErrors();

    $refund = Refund::query()->where('payment_id', $payment->id)->sole();
    expect($order->fresh()->order_status)->toBe(OrderStatus::Cancelled)
        ->and($payment->fresh()->refunded_amount)->toBe(300_000)
        ->and($refund->amount)->toBe(300_000)
        ->and($refund->status)->toBe('requested')
        ->and(($this->reserved)())->toBe(0)
        ->and((int) DB::table('vouchers')->value('used_count'))->toBe(0)
        ->and(DB::table('shipments')->where('order_id', $order->id)->value('status'))->toBe('cancelled');
    Event::assertDispatchedOnce(OrderCancelled::class);
});

it('lỗi trong lúc tất toán huỷ đơn rollback đơn, thanh toán, vận đơn, tồn giữ và lượt voucher', function () {
    C::autoConfirmCod();
    C::promotion([], ['GIAM10' => 1]);
    ($this->order)('cod', ['GIAM10'], 300_000)->assertCreated();
    $order = ($this->orderRow)();
    Event::listen(OrderCancellationRecorded::class, static function (): never {
        throw new RuntimeException('lỗi tất toán');
    });
    Event::fake([OrderCancelled::class]);

    expect(fn () => app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(OrderCommands::class)
        ->cancel($order->id, 'Khách yêu cầu huỷ', 'staff')))->toThrow(RuntimeException::class, 'lỗi tất toán');

    expect($order->fresh()->order_status)->toBe(OrderStatus::Processing)
        ->and(DB::table('payments')->where('order_id', $order->id)->value('status'))->toBe('pending')
        ->and(DB::table('shipments')->where('order_id', $order->id)->value('status'))->toBe('pending_booking')
        ->and(($this->reserved)())->toBe(1)
        ->and((int) DB::table('vouchers')->value('used_count'))->toBe(1);
    Event::assertNotDispatched(OrderCancelled::class);
});

it('chuyển khoản thủ công: hướng dẫn chuyển khoản, nhân viên xác nhận, hoàn tiền một phần chờ chuyển trả', function () {
    ($this->order)('manual_bank_transfer')->assertCreated()
        ->assertJsonPath('data.payment.action.type', 'instructions')
        ->assertJsonPath('data.payment.action.instructions.account_number', '0123456789')
        ->assertJsonPath('data.payment.action.instructions.transfer_content', ($this->orderRow)()->number)
        // G24: nhãn theo ngôn ngữ của request cho từng khoá hướng dẫn.
        ->assertJsonPath('data.payment.action.instruction_labels.account_number', __('storefront::payment.account_number'))
        ->assertJsonPath('data.payment.action.instruction_labels.transfer_content', __('storefront::payment.transfer_content'));

    $payment = Payment::query()->withoutGlobalScopes()->sole();
    $base = '/admin/payment';
    $this->actingAs(T::staff(['admin.access', 'payments.view']), 'staff');
    $this->post("{$base}/payments/{$payment->id}/confirm", ['note' => 'VCB 123'])->assertForbidden();

    $this->actingAs(T::staff(['admin.access', 'payments.view', 'payments.confirm', 'payments.refund']), 'staff');
    $this->get("{$base}/payments")->assertOk();
    $this->post("{$base}/payments/{$payment->id}/confirm", ['note' => 'VCB 123'])->assertSessionHasNoErrors();
    $this->post("{$base}/payments/{$payment->id}/confirm", ['note' => 'lần 2'])->assertSessionHasNoErrors();

    expect($payment->fresh()->status->value)->toBe('paid')
        ->and(($this->orderRow)()->order_status->value)->toBe('processing')
        ->and(DB::table('payment_transactions')->where('type', 'confirm')->count())->toBe(1);

    $this->post("{$base}/payments/{$payment->id}/refunds", ['amount' => 500_000, 'reason' => 'x', 'idempotency_key' => 'k1'])->assertSessionHasErrors('business');
    $this->post("{$base}/payments/{$payment->id}/refunds", ['amount' => 100_000, 'reason' => 'Đổi size', 'idempotency_key' => 'k2'])->assertSessionHasNoErrors();

    expect($payment->fresh()->status->value)->toBe('partially_refunded')
        ->and($payment->fresh()->refunded_amount)->toBe(100_000)
        ->and(DB::table('refunds')->value('status'))->toBe('requested')
        ->and(($this->orderRow)()->payment_status)->toBe('partially_refunded');

    // Chưa chuyển cho khách thì trang đơn không ghi "đã hoàn".
    $rows = fn (): array => collect(app(OrderPaymentPanel::class)(app(OrderQueries::class)->detail(($this->orderRow)()))['rows'])->pluck('value', 'label')->all();
    expect($rows())->toHaveKey('Chờ chuyển trả')->not->toHaveKey('Đã hoàn');

    $refundId = DB::table('refunds')->value('id');
    $number = ($this->orderRow)()->number;
    $this->get("{$base}/payments?q={$number}")->assertInertia(fn (Assert $page) => $page
        ->has('refunds', 1)->where('refunds.0.id', $refundId)->where('refunds.0.order_number', $number));
    $this->get("{$base}/payments?q=KHONG-CO")->assertInertia(fn (Assert $page) => $page->has('refunds', 0));
    $this->post("{$base}/refunds/{$refundId}/complete", ['note' => 'Đã CK trả'])->assertSessionHasNoErrors();
    expect(DB::table('refunds')->value('status'))->toBe('completed');
});

it('hàng đợi tiền hiện lý do hoàn và nguồn đối soát bằng chữ', function (string $code, string $label) {
    expect(PaymentLabels::refundReason($code))->toBe($label);
})->with([
    ['return:VN2612-000026-R1', 'Đổi/trả VN2612-000026-R1'],
    ['order_cancelled:Khách đổi ý', 'Huỷ đơn: Khách đổi ý'],
    ['order_cancelled:payment_timeout', 'Huỷ đơn: Quá hạn thanh toán'],
    ['duplicate_payment', 'Khách trả tiền hai lần'],
    'nhân viên tự gõ' => ['Giao thiếu: 1 áo', 'Giao thiếu: 1 áo'],
]);

it('nguồn đối soát là tên plugin hoặc tên bảng kê, không phải mã', function () {
    $ledger = app(ReconciliationLedger::class);
    $ledger->record('cod_statement', 'GHN1', false);
    $ledger->record('vani.cod', 'TX1', false);
    $this->actingAs(T::staff(['admin.access', 'payments.view']), 'staff');

    $this->get('/admin/payment/payments')->assertInertia(fn (Assert $page) => $page
        ->where('reconciliation', fn (mixed $entries): bool => collect($entries)->pluck('source', 'reference')->all() == ['GHN1' => 'Bảng kê COD', 'TX1' => app(PluginDirectory::class)->find('vani.cod')->name]));
});

it('đánh dấu nhiều dòng đối soát bằng một ghi chú và chỉ ghi audit cho dòng còn mở', function () {
    $ledger = app(ReconciliationLedger::class);
    $ledger->record('test-bank', 'TX-1', false);
    $ledger->record('test-bank', 'TX-2', false);
    $ledger->record('test-bank', 'TX-3', true);
    $ids = DB::table('reconciliation_entries')->orderBy('id')->pluck('id')->all();
    $url = '/admin/payment/reconciliation/bulk-resolve';
    $payload = ['ids' => $ids, 'note' => 'Đã kiểm tra sao kê'];
    $this->actingAs(T::staff(['admin.access', 'payments.view']), 'staff')->post($url, $payload)->assertForbidden();
    $this->actingAs(T::staff(['admin.access', 'payments.view', 'payments.confirm']), 'staff');
    $this->post($url, ['ids' => $ids, 'note' => ''])->assertSessionHasErrors('note');

    $this->post($url, $payload)->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Đã xử lý 2 dòng đối soát, bỏ qua 1 dòng không còn mở.')
        ->assertSessionHas('bulk_result.skipped', [['label' => 'TX-3', 'reason' => 'Dòng đã khớp với đơn hàng, không cần xử lý.', 'url' => null]]);
    $this->post($url, $payload)->assertSessionHas('success', 'Đã xử lý 0 dòng đối soát, bỏ qua 3 dòng không còn mở.')
        ->assertSessionHas('bulk_result.skipped', fn (array $skipped): bool => array_column($skipped, 'reason', 'label') === [
            'TX-1' => 'Dòng đã được đánh dấu xử lý từ trước.', 'TX-2' => 'Dòng đã được đánh dấu xử lý từ trước.', 'TX-3' => 'Dòng đã khớp với đơn hàng, không cần xử lý.',
        ]);
    $this->post($url, ['ids' => [999_999], 'note' => 'x'])->assertSessionHas('bulk_result.skipped', [['label' => '#999999', 'reason' => 'Dòng đối soát không còn tồn tại.', 'url' => null]]);

    expect(DB::table('reconciliation_entries')->where('resolution', $payload['note'])->where('status', 'resolved')->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'payment.reconciliation_resolved')->count())->toBe(2);
});

it('state machine: không chuyển ngược trạng thái; chuyển trùng là no-op', function () {
    app(Settings::class)->set('core', 'fulfillment.auto_create', false);
    C::autoConfirmCod();
    ($this->order)('cod');
    $order = ($this->orderRow)();
    $transitions = app(OrderTransitions::class);

    expect($transitions->transition($order->id, OrderStatus::Confirmed, 'again', 'system'))->toBeFalse()
        ->and(fn () => $transitions->transition($order->id, OrderStatus::Pending, 'x', 'system'))
        ->toThrow(OrderTransitionRejected::class);
});

it('thu tiền khi giao là capability của cổng, không phải mã "cod": cổng plugin khai báo collectsOnDelivery được xử lý như COD', function () {
    app(Extensions::class)->tag([FakeCollectOnDeliveryGateway::class], GatewayRegistry::TAG);
    C::autoConfirmCod();

    ($this->order)('fake_pay_at_door')->assertCreated()->assertJsonPath('data.payment.method', 'fake_pay_at_door');

    $order = ($this->orderRow)();
    expect($order->payment_status)->toBe('cod_pending')
        ->and($order->order_status->value)->toBe('processing')
        ->and((int) DB::table('shipments')->where('order_id', $order->id)->value('cod_amount'))->toBe(330_000);
});

it('COD: nhân viên ghi nhận đã thu tiền (shop tự giao) — cần quyền xác nhận và ghi chú; hãng báo giao sau đó không ghi nhận lần hai', function () {
    ($this->order)('cod')->assertCreated();
    $payment = Payment::query()->withoutGlobalScopes()->sole();
    $base = '/admin/payment';
    $this->actingAs(T::staff(['admin.access', 'payments.view']), 'staff');
    $this->post("{$base}/payments/{$payment->id}/collect", ['note' => 'Shipper shop nộp'])->assertForbidden();
    $this->actingAs(T::staff(['admin.access', 'payments.view', 'payments.confirm']), 'staff');
    $this->post("{$base}/payments/{$payment->id}/collect", [])->assertSessionHasErrors('note');

    $this->post("{$base}/payments/{$payment->id}/collect", ['note' => 'Shipper shop nộp'])->assertSessionHasNoErrors();
    app(PaymentService::class)->collectCod($payment->order_id, 330_000, 'shipment:1');

    expect($payment->fresh()->status->value)->toBe('paid')
        ->and(($this->orderRow)()->payment_status)->toBe('cod_collected')
        ->and(DB::table('payment_transactions')->where('type', 'cod_collected')->pluck('gateway_transaction_id')->all())->toBe(["manual:{$payment->public_id}"]);
    $this->get("{$base}/payments")->assertInertia(fn (mixed $page) => $page->where('payments.0.can_collect', false)->where('payments.0.can_refund', true));
});

it('COD nhiều kiện: bỏ qua báo trùng, đưa thu vượt vào đối soát và ghi tay phần tiền còn thiếu', function () {
    ($this->order)('cod')->assertCreated();
    $payment = Payment::query()->sole();
    $payments = app(Payments::class);

    $payments->collectCod($payment->order_id, 200_000, 'shipment:1', 200_000);
    $payments->collectCod($payment->order_id, 200_000, 'shipment:1', 200_000);
    $payments->collectCod($payment->order_id, 140_000, 'shipment:2', 140_000);
    $payments->collectCod($payment->order_id, 130_000, 'shipment:3', 140_000);

    expect($payment->fresh()->status->value)->toBe('pending')
        ->and(DB::table('payment_transactions')->where('type', 'cod_collected')->count())->toBe(1)
        ->and(DB::table('reconciliation_entries')->where('source', 'payment')->where('status', 'mismatch')->count())->toBe(2);

    $this->actingAs(T::staff(['admin.access', 'payments.view', 'payments.confirm']), 'staff');
    $this->post("/admin/payment/payments/{$payment->id}/collect", ['note' => 'Thu phần còn lại'])->assertSessionHasNoErrors();

    expect($payment->fresh()->status->value)->toBe('paid')
        ->and(DB::table('payment_transactions')->where('type', 'cod_collected')->orderBy('id')->pluck('amount')->map(fn (mixed $amount): int => (int) $amount)->all())->toBe([200_000, 130_000]);
});

it('COD: đơn đã huỷ thì không ghi nhận đã thu được; danh sách tìm theo số đơn', function () {
    ($this->order)('cod')->assertCreated();
    $order = ($this->orderRow)();
    $payment = Payment::query()->withoutGlobalScopes()->sole();
    $this->actingAs(T::staff(['admin.access', 'payments.view', 'payments.confirm']), 'staff');
    $this->get("/admin/payment/payments?q={$order->number}")->assertInertia(fn (mixed $page) => $page->has('payments', 1)->where('payments.0.can_collect', true)->where('payments.0.order_url', route('admin.orders.orders.show', ['order' => $order->id])));
    $this->get('/admin/payment/payments?q=VN0000-999999')->assertInertia(fn (mixed $page) => $page->has('payments', 0));
    app(OrderCommands::class)->cancel($order->id, 'Khách đổi ý', 'staff');

    $this->post("/admin/payment/payments/{$payment->id}/collect", ['note' => 'x'])->assertSessionHasErrors('business');

    expect($payment->fresh()->status->value)->toBe('cancelled')
        ->and(($this->orderRow)()->payment_status)->toBe('voided')
        ->and(DB::table('payment_transactions')->where('type', 'cod_collected')->count())->toBe(0);
});

it('hook vani.payment.before_refund (EP v3 X2): chặn hoàn tiền do nhân viên tạo, kèm lý do', function () {
    C::autoConfirmCod();
    ($this->order)('cod')->assertCreated();
    $payment = Payment::query()->withoutGlobalScopes()->sole();
    $this->actingAs(T::staff(['admin.access', 'payments.view', 'payments.confirm', 'payments.refund']), 'staff');
    $this->post("/admin/payment/payments/{$payment->id}/collect", ['note' => 'thu tại quầy'])->assertSessionHasNoErrors();
    Hook::onValidate('vani.payment.before_refund', fn (mixed $view, mixed $amount): array => $amount->amount > 100_000 ? ['Trên 100.000đ cần quản lý duyệt'] : []);

    $this->post("/admin/payment/payments/{$payment->id}/refunds", ['amount' => 200_000, 'reason' => 'x', 'idempotency_key' => 'r1'])->assertSessionHasErrors(['business' => 'Chưa hoàn tiền được: Trên 100.000đ cần quản lý duyệt']);
    $this->post("/admin/payment/payments/{$payment->id}/refunds", ['amount' => 50_000, 'reason' => 'x', 'idempotency_key' => 'r2'])->assertSessionHasNoErrors();

    expect(DB::table('refunds')->pluck('amount')->all())->toBe([50_000]);
});

it('RefundPayout (EP v3 X5): "Chuyển trả qua …" ghi nhận đã chuyển trả với tham chiếu; kênh từ chối giữ "chờ chuyển trả"', function () {
    app(Extensions::class)->tag([LimitedPayout::class], RefundPayout::TAG);
    C::autoConfirmCod();
    ($this->order)('cod')->assertCreated();
    $payment = Payment::query()->withoutGlobalScopes()->sole();
    app(Payments::class)->collectCod($payment->order_id, 330_000, 'bang-ke:1');
    app(Payments::class)->collectCod($payment->order_id, 330_000, 'bang-ke:1');
    $this->actingAs(T::staff(['admin.access', 'payments.view', 'payments.refund']), 'staff');
    $this->post("/admin/payment/payments/{$payment->id}/refunds", ['amount' => 50_000, 'reason' => 'x', 'idempotency_key' => 'r1'])->assertSessionHasNoErrors();
    $refund = DB::table('refunds')->sole();

    $this->get('/admin/payment/payments')->assertInertia(fn (mixed $page) => $page->where('payouts', [['code' => 'test-limited', 'label' => 'Chi thử có hạn mức']]));
    $this->post("/admin/payment/refunds/{$refund->id}/payout/test-limited")->assertSessionHas('success', fn (string $message) => str_starts_with($message, 'Đã chuyển trả qua Chi thử có hạn mức (mã TEST-'));

    expect(DB::table('refunds')->value('status'))->toBe('completed')
        ->and(app(Payments::class)->paymentId($payment->public_id))->toBe($payment->id)
        ->and(DB::table('payment_transactions')->where('type', 'cod_collected')->count())->toBe(1);
    $this->post("/admin/payment/refunds/{$refund->id}/payout/test-limited")->assertSessionHasErrors('business');
});

it('RefundPayout: khoản hoàn đang được chuyển trả không gọi kênh lần hai; nhân viên kiểm tra ngân hàng rồi ghi nhận đã chuyển trả', function () {
    app(Extensions::class)->tag([LimitedPayout::class], RefundPayout::TAG);
    C::autoConfirmCod();
    ($this->order)('cod')->assertCreated();
    $payment = Payment::query()->withoutGlobalScopes()->sole();
    app(Payments::class)->collectCod($payment->order_id, 330_000, 'bang-ke:1');
    $this->actingAs(T::staff(['admin.access', 'payments.view', 'payments.refund']), 'staff');
    $this->post("/admin/payment/payments/{$payment->id}/refunds", ['amount' => 50_000, 'reason' => 'x', 'idempotency_key' => 'r1'])->assertSessionHasNoErrors();
    $refund = DB::table('refunds')->sole();
    // Lần bấm thứ nhất đã giành khoản hoàn và đang chờ ngân hàng (hoặc tiến trình chết sau khi gọi kênh).
    DB::table('refunds')->where('id', $refund->id)->update(['status' => 'paying_out']);

    $this->post("/admin/payment/refunds/{$refund->id}/payout/test-limited")->assertSessionHasErrors('business');
    $this->get('/admin/payment/payments')->assertInertia(fn (mixed $page) => $page->where('refunds.0.paying_out', true));

    $this->post("/admin/payment/refunds/{$refund->id}/complete", ['note' => 'Đã kiểm tra sao kê'])->assertSessionHasNoErrors();
    expect(DB::table('refunds')->value('status'))->toBe('completed');
});

it('hãng báo thu COD khác số tiền của đơn: không ghi nhận đã thu, dòng lệch vào hàng đợi "Đối soát lệch" một lần', function () {
    C::autoConfirmCod();
    ($this->order)('cod')->assertCreated();
    $payment = Payment::query()->withoutGlobalScopes()->sole();

    app(Payments::class)->collectCod($payment->order_id, 300_000, 'shipment:1');
    app(Payments::class)->collectCod($payment->order_id, 300_000, 'shipment:1');

    expect($payment->refresh()->status->value)->toBe('pending')
        ->and(DB::table('reconciliation_entries')->get(['source', 'status', 'order_id', 'expected', 'actual'])->map(fn (mixed $row) => (array) $row)->all())
        ->toBe([['source' => 'payment', 'status' => 'mismatch', 'order_id' => $payment->order_id, 'expected' => 330_000, 'actual' => 300_000]]);
});

it('online: khách huỷ đơn (khoản thanh toán huỷ theo) rồi IPN mới về → vẫn ghi nhận tiền và tự hoàn, không lỗi', function () {
    $paymentId = ($this->order)('fake_online')->assertCreated()->json('data.payment.id');
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(OrderTransitions::class)->transition(($this->orderRow)()->id, OrderStatus::Cancelled, 'customer_request', 'customer'));
    expect(Payment::query()->withoutGlobalScopes()->sole()->status->value)->toBe('cancelled');

    ($this->callback)($paymentId, 'TXN-AFTER-CANCEL')->assertOk();

    expect(Payment::query()->withoutGlobalScopes()->sole()->status->value)->toBe('refunded')
        ->and(DB::table('refunds')->value('reason'))->toBe('late_payment_after_cancel')
        ->and(($this->orderRow)()->order_status->value)->toBe('cancelled');
});

it('bước gọi cổng hoàn tiền nằm trong transaction (lỗi lập trình): báo lỗi ngay, không bị bắt thành "hoàn thất bại — chờ hoàn tay"', function () {
    $paymentId = ($this->order)('fake_online')->assertCreated()->json('data.payment.id');
    ($this->callback)($paymentId, 'TXN-1')->assertOk();
    $id = Payment::query()->withoutGlobalScopes()->sole()->id;
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(Payments::class)->refund($id, Money::vnd(100_000), 'test', 'refund-in-tx-0001'));
    $refund = Refund::query()->withoutGlobalScopes()->sole();
    $payment = Payment::query()->withoutGlobalScopes()->sole();
    // Luồng thật gọi cổng sau commit (afterCommit); ở đây gọi thẳng bước gọi cổng bên trong transaction.
    $execute = new ReflectionMethod(RefundService::class, 'executeGatewayRefund');

    expect(fn () => DB::transaction(fn () => $execute->invoke(app(RefundService::class), $refund, $payment)))
        ->toThrow(ExternalCallInTransaction::class, 'payment.refund:fake_online');
});

it('online: khoản đã hoàn hết, cổng gửi thêm IPN "đã trả" mã giao dịch khác → không ghi nhận lại', function () {
    $paymentId = ($this->order)('fake_online')->assertCreated()->json('data.payment.id');
    ($this->callback)($paymentId, 'TXN-1')->assertOk();
    $payment = Payment::query()->withoutGlobalScopes()->sole();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(Payments::class)->refund($payment->id, Money::vnd(330_000), 'test', 'refund-all-0001'));
    expect($payment->fresh()->status->value)->toBe('refunded');

    ($this->callback)($paymentId, 'TXN-2')->assertOk();

    expect($payment->fresh()->status->value)->toBe('refunded')
        ->and(($this->orderRow)()->payment_status)->toBe('refunded');
});

it('hoàn qua cổng bất đồng bộ: cổng báo đang xử lý → giữ "đang hoàn"; vani:payment:refunds hỏi lại → hoàn xong hoặc chuyển hoàn tay', function () {
    $paymentId = ($this->order)('fake_online')->assertCreated()->json('data.payment.id');
    ($this->callback)($paymentId, 'TXN-1')->assertOk();
    $payment = Payment::query()->withoutGlobalScopes()->sole();
    FakeOnlineGateway::$refundOutcome = RefundOutcome::Pending;
    $refund = fn (int $amount, string $key) => app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(Payments::class)->refund($payment->id, Money::vnd($amount), 'test', $key));
    $status = fn (string $key) => DB::table('refunds')->where('idempotency_key', $key)->first();

    $refund(100_000, 'refund-async-1');
    expect($status('refund-async-1')->status)->toBe('processing')
        ->and($status('refund-async-1')->gateway_reference)->toBe('RF-1')
        ->and(DB::table('payment_transactions')->where('type', 'refund')->count())->toBe(0);

    $this->artisan('vani:payment:refunds')->assertSuccessful();
    $this->travel(11)->minutes();
    $this->artisan('vani:payment:refunds')->assertSuccessful();
    expect($status('refund-async-1')->status)->toBe('processing');

    FakeOnlineGateway::$refundStatus = RefundResult::succeeded('RF-DONE');
    $this->travel(11)->minutes();
    $this->artisan('vani:payment:refunds')->assertSuccessful();
    expect($status('refund-async-1')->status)->toBe('completed')
        ->and($status('refund-async-1')->gateway_reference)->toBe('RF-DONE')
        ->and(DB::table('payment_transactions')->where('type', 'refund')->where('gateway_transaction_id', 'RF-DONE')->count())->toBe(1);

    $refund(50_000, 'refund-async-2');
    FakeOnlineGateway::$refundStatus = RefundResult::failed('Ngân hàng từ chối');
    $this->travel(11)->minutes();
    $this->artisan('vani:payment:refunds')->assertSuccessful();
    expect($status('refund-async-2')->status)->toBe('requested')
        ->and($payment->fresh()->refunded_amount)->toBe(150_000);
});

it('hoàn qua cổng: cổng từ chối → chờ hoàn tay, không ghi giao dịch hoàn', function () {
    $paymentId = ($this->order)('fake_online')->assertCreated()->json('data.payment.id');
    ($this->callback)($paymentId, 'TXN-1')->assertOk();
    $payment = Payment::query()->withoutGlobalScopes()->sole();
    FakeOnlineGateway::$refundOutcome = RefundOutcome::Failed;

    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(Payments::class)->refund($payment->id, Money::vnd(100_000), 'test', 'refund-fail-1'));

    expect(DB::table('refunds')->value('status'))->toBe('requested')
        ->and(DB::table('payment_transactions')->where('type', 'refund')->count())->toBe(0);
});

it('cổng nhận đủ ngữ cảnh: tỉnh/phường giao, phương thức giao, số món, kênh; khoản gửi cổng có Return URL, người nhận, IP khách, ngôn ngữ', function () {
    ($this->order)('fake_online')->assertCreated();

    $context = FakeOnlineGateway::$lastContext;
    expect([$context->amount->amount, $context->regionCode, $context->cityCode, $context->shippingMethod, $context->itemCount, $context->channel])
        ->toBe([330_000, '29', '70101065', 'standard', 1, 'web']);

    $data = FakeOnlineGateway::$lastInitiated;
    $payment = Payment::query()->withoutGlobalScopes()->sole();
    expect($data->returnUrl)->toBe(url('/_vani/payments/fake_online/return'))
        ->and($data->customer['full_name'])->toBe('Nguyễn Thị Lan')
        ->and($data->clientIp)->toBe('127.0.0.1')
        ->and($payment->meta['client_ip'])->toBe('127.0.0.1')
        ->and($data->locale)->not->toBeNull();
});

it('Return URL chung: cổng HandlesReturn đọc kết quả → về trang đơn kèm thông báo, không ghi nhận thanh toán; sai chữ ký/cổng không hỗ trợ → trang chủ', function () {
    $paymentId = ($this->order)('fake_online')->assertCreated()->json('data.payment.id');
    $order = ($this->orderRow)();
    $query = fn (string $status) => http_build_query(FakeOnlineGateway::callbackPayload($paymentId, 'TXN-R', $status, 330_000));

    $this->get("/_vani/payments/fake_online/return?{$query('paid')}")
        ->assertRedirect(route('storefront.order', $order->public_id))->assertSessionHas('status', __('storefront::messages.payment_return_paid'));
    expect(Payment::query()->withoutGlobalScopes()->sole()->status->value)->toBe('pending')
        ->and(($this->orderRow)()->payment_status)->toBe('unpaid');

    $this->get("/_vani/payments/fake_online/return?{$query('failed')}")
        ->assertRedirect(route('storefront.order', $order->public_id))->assertSessionHasErrors('business');
    $this->get("/_vani/payments/fake_online/return?{$query('paid')}&amount=1")->assertRedirect(route('storefront.home'))->assertSessionHasErrors('business');
    $this->get("/_vani/payments/cod/return?{$query('paid')}")->assertRedirect(route('storefront.home'))->assertSessionHasErrors('business');
});

it('G1: có storefront ngoài (VANI_STOREFRONT_URL) → Return URL là Storefront API, 302 về trang đơn của storefront kèm ?thanh-toan, không ghi nhận thanh toán', function () {
    config(['vanishop.storefront.url' => 'https://shop.example.test/']);
    $paymentId = ($this->order)('fake_online')->assertCreated()->json('data.payment.id');
    $order = ($this->orderRow)();
    $query = fn (string $status) => http_build_query(FakeOnlineGateway::callbackPayload($paymentId, 'TXN-R', $status, 330_000));

    expect(FakeOnlineGateway::$lastInitiated->returnUrl)->toBe(url('/api/storefront/v1/payments/fake_online/return'));
    $this->get("/api/storefront/v1/payments/fake_online/return?{$query('paid')}")
        ->assertRedirect("https://shop.example.test/don-hang/{$order->public_id}?thanh-toan=paid");
    $this->get("/api/storefront/v1/payments/fake_online/return?{$query('pending')}")
        ->assertRedirect("https://shop.example.test/don-hang/{$order->public_id}?thanh-toan=pending");
    $this->get("/api/storefront/v1/payments/fake_online/return?{$query('failed')}")
        ->assertRedirect("https://shop.example.test/don-hang/{$order->public_id}?thanh-toan=failed");
    $this->get("/api/storefront/v1/payments/cod/return?{$query('paid')}")->assertRedirect('https://shop.example.test?thanh-toan=unknown');
    expect(Payment::query()->withoutGlobalScopes()->sole()->status->value)->toBe('pending');
});
