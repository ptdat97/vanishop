<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Inventory\Contracts\InventoryReservation;
use Modules\Ordering\Application\OrderCommands;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Payment\Application\GatewayRegistry;
use Modules\Payment\Application\PaymentService;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Tests\Feature\Fixtures\FakeOnlineGateway;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Khách đổi đơn chuyển khoản chưa trả sang trả khi nhận hàng (docs/10-payment/payment.md §4.1).
*/
beforeEach(function () {
    app(Extensions::class)->tag([FakeOnlineGateway::class], GatewayRegistry::TAG);
    ['s' => $this->s] = C::store();
    T::seed(fn () => app(Settings::class)->set('vani.bank-transfer', 'account_number', '0123456789'));
    $this->api = '/api/storefront/v1';
    $this->place = function (string $method = 'manual_bank_transfer', array $vouchers = [], int $total = 330_000): array {
        $created = $this->postJson("{$this->api}/carts")->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
        $this->putJson("{$this->api}/carts/{$cart}/vouchers", ['voucher_codes' => $vouchers], $headers)->assertOk();
        $placed = $this->postJson("{$this->api}/checkout/{$cart}/orders", C::orderPayload(['payment_method' => $method, 'expected_total' => $total]), [...$headers, 'Idempotency-Key' => "k-{$cart}"])->assertCreated();

        return [Order::query()->latest('id')->firstOrFail(), ['X-Vani-Order-Token' => $placed->json('data.access_token')]];
    };
    $this->switch = fn (Order $order, array $headers) => $this->postJson("{$this->api}/orders/{$order->public_id}/payment/cod", [], $headers);
    $this->offered = fn (Order $order, array $headers): bool => $this->getJson("{$this->api}/orders/{$order->public_id}", $headers)->assertOk()->json('data.payment.switchable_to_cod');
    $this->system = fn (Closure $call) => app(CurrentContext::class)->runAs(ContextScope::system('test'), $call);
    $this->transfer = fn (Order $order): Payment => Payment::query()->where('order_id', $order->id)->where('gateway_code', 'manual_bank_transfer')->sole();
    $this->cod = fn (Order $order): Payment => Payment::query()->where('order_id', $order->id)->where('gateway_code', 'cod')->sole();
    // Đơn đã đổi sang COD và được nhân viên xác nhận → có vận đơn thu hộ.
    $this->confirmedCod = function (): Order {
        [$order, $headers] = ($this->place)();
        ($this->switch)($order, $headers)->assertOk();
        ($this->system)(fn () => app(OrderCommands::class)->confirm($order->id, 'test'));

        return $order->fresh();
    };
    $this->confirmTransfer = function (Order $order) {
        $this->actingAs(T::staff(['admin.access', 'payments.view', 'payments.confirm']), 'staff');
        $payment = ($this->transfer)($order);

        return $this->from('/admin/payment/payments')->post("/admin/payment/payments/{$payment->id}/confirm", ['note' => 'VCB 999']);
    };
});

it('đổi sang COD: giữ giá, mã giảm giá và hàng; đơn vẫn chờ nhân viên xác nhận', function () {
    C::promotion([], ['GIAM10' => 1]);
    C::autoConfirmCod();
    [$order, $headers] = ($this->place)('manual_bank_transfer', ['GIAM10'], 300_000);
    expect(($this->offered)($order, $headers))->toBeTrue()
        ->and(DB::table('stock_reservations')->where('reservation_key', $order->reservation_key)->whereNotNull('expires_at')->exists())->toBeTrue();

    ($this->switch)($order, $headers)->assertOk()
        ->assertJsonPath('data.method', 'cod')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.amount.amount', 300_000)
        ->assertJsonPath('data.expires_at', null)
        ->assertJsonPath('data.switchable_to_cod', false);

    $fresh = $order->fresh();
    expect($fresh->order_status)->toBe(OrderStatus::Pending)
        ->and($fresh->payment_method)->toBe('cod')
        ->and($fresh->payment_status)->toBe('cod_pending')
        ->and($fresh->total_amount)->toBe($order->total_amount)
        ->and($fresh->discount_amount)->toBe($order->discount_amount)
        ->and(($this->transfer)($order)->status->value)->toBe('cancelled')
        ->and(DB::table('stock_reservations')->where('reservation_key', $order->reservation_key)->pluck('expires_at')->unique()->all())->toBe([null])
        ->and(DB::table('order_events')->where('order_id', $order->id)->where('type', 'payment_method_changed')->sole())
        ->from_status->toBe('manual_bank_transfer')->to_status->toBe('cod')->source->toBe('customer');

    // Hết hạn chuyển khoản không còn huỷ đơn.
    $this->travel(3)->days();
    $this->artisan('vani:payment:expire')->assertSuccessful();
    expect($order->fresh()->order_status)->toBe(OrderStatus::Pending);
});

it('gửi lặp: trả lại khoản đã đổi, không tạo khoản thứ hai', function () {
    [$order, $headers] = ($this->place)();

    $first = ($this->switch)($order, $headers)->assertOk()->json('data.id');

    ($this->switch)($order, $headers)->assertOk()->assertJsonPath('data.id', $first);
    expect(Payment::query()->where('order_id', $order->id)->count())->toBe(2)
        ->and(DB::table('order_events')->where('order_id', $order->id)->where('type', 'payment_method_changed')->count())->toBe(1);
});

it('từ chối khi không đủ điều kiện, đơn giữ nguyên', function (Closure $arrange, int $status, string $code) {
    [$order, $headers] = ($this->place)();
    T::seed(fn () => $arrange($order, ($this->transfer)($order)));
    $before = $order->fresh()->only(['payment_method', 'payment_status', 'order_status']);

    ($this->switch)($order, $headers)->assertStatus($status)->assertJsonPath('error.code', $code);

    expect($order->fresh()->only(['payment_method', 'payment_status', 'order_status']))->toBe($before)
        ->and(Payment::query()->where('order_id', $order->id)->count())->toBe(1);
})->with([
    'đã thu tiền' => [fn (Order $order, Payment $payment) => app(PaymentService::class)->confirmManually($payment->id, 'VCB'), 409, 'payment.cannot_switch_to_cod'],
    'đơn đã huỷ' => [fn (Order $order) => app(OrderCommands::class)->cancel($order->id, 'Đổi ý', 'customer'), 409, 'payment.cannot_switch_to_cod'],
    'quá hạn chuyển khoản' => [fn (Order $order, Payment $payment) => $payment->update(['expires_at' => now()->subMinute()]), 409, 'payment.expired'],
    'hàng giữ đã nhả' => [fn (Order $order) => app(InventoryReservation::class)->release($order->reservation_key, 'test'), 409, 'payment.cannot_switch_to_cod'],
    'vượt số tiền COD tối đa' => [fn () => app(Settings::class)->set('vani.cod', 'max_amount', 100_000), 422, 'payment.cod_unavailable'],
]);

it('cờ của đơn tắt khi quá hạn, vượt số tiền COD; đơn COD và cổng online không đổi được', function () {
    [$order, $headers] = ($this->place)();
    T::seed(fn () => app(Settings::class)->set('vani.cod', 'max_amount', 100_000));
    expect(($this->offered)($order, $headers))->toBeFalse();
    T::seed(fn () => app(Settings::class)->set('vani.cod', 'max_amount', null));
    expect(($this->offered)($order, $headers))->toBeTrue();
    ($this->transfer)($order)->update(['expires_at' => now()->subMinute()]);
    expect(($this->offered)($order, $headers))->toBeFalse();

    foreach (['cod', 'fake_online'] as $method) {
        [$other, $otherHeaders] = ($this->place)($method);
        expect(($this->offered)($other, $otherHeaders))->toBeFalse();
        ($this->switch)($other, $otherHeaders)->assertStatus(409)->assertJsonPath('error.code', 'payment.cannot_switch_to_cod');
    }
});

it('không đổi được đơn của người khác', function () {
    [$order] = ($this->place)();
    [, $otherHeaders] = ($this->place)();

    ($this->switch)($order, [])->assertNotFound();
    ($this->switch)($order, $otherHeaders)->assertNotFound();
    $this->post("/don-hang/{$order->public_id}/tra-khi-nhan-hang")->assertNotFound();

    expect($order->fresh()->payment_method)->toBe('manual_bank_transfer');
});

it('trang đơn: nút có bước xác nhận nêu số tiền, bấm xong nút biến mất', function () {
    [$order, $headers] = ($this->place)();
    $this->withSession(["vani.orders.{$order->public_id}" => ['token' => $headers['X-Vani-Order-Token']]]);

    $this->get("/don-hang/{$order->public_id}")->assertOk()->assertSee('data-switch-to-cod', false)->assertSee('Bạn sẽ trả 330.000');
    $this->post("/don-hang/{$order->public_id}/tra-khi-nhan-hang")->assertRedirect(route('storefront.order', $order->public_id));

    expect($order->fresh()->payment_method)->toBe('cod');
    $this->get("/don-hang/{$order->public_id}")->assertOk()->assertDontSee('data-switch-to-cod', false)->assertDontSee('data-payment-instructions', false);
});

it('tiền chuyển khoản về muộn, đơn chưa xác nhận: đơn đã trả và được xác nhận, khoản COD bị huỷ', function () {
    [$order, $headers] = ($this->place)();
    ($this->switch)($order, $headers)->assertOk();

    ($this->confirmTransfer)($order)->assertSessionHasNoErrors()->assertSessionHas('success');

    expect($order->fresh())->payment_status->toBe('paid')->payment_method->toBe('manual_bank_transfer')
        ->and($order->fresh()->order_status)->not->toBe(OrderStatus::Pending)
        ->and(($this->transfer)($order)->status->value)->toBe('paid')
        ->and(($this->cod)($order)->status->value)->toBe('cancelled')
        ->and((int) Shipment::query()->where('order_id', $order->id)->sum('cod_amount'))->toBe(0);
});

it('tiền về muộn, vận đơn chưa đặt ở hãng: dựng lại vận đơn thu hộ 0 đ', function () {
    $order = ($this->confirmedCod)();
    $old = Shipment::query()->where('order_id', $order->id)->sole();
    expect($old->cod_amount)->toBe(330_000);

    ($this->confirmTransfer)($order)->assertSessionHas('success');

    $open = Shipment::query()->where('order_id', $order->id)->where('status', '!=', 'cancelled')->sole();
    expect($old->fresh()->status->value)->toBe('cancelled')
        ->and($open->cod_amount)->toBe(0)
        ->and($order->fresh()->payment_status)->toBe('paid');
});

it('tiền về muộn, vận đơn đã đặt ở hãng: từ chối và không ghi nhận gì', function () {
    $order = ($this->confirmedCod)();
    $shipment = Shipment::query()->where('order_id', $order->id)->sole();
    ($this->system)(fn () => app(FulfillmentService::class)->book($shipment->id, 'MANUAL-1'));

    ($this->confirmTransfer)($order)->assertSessionHasErrors(['business' => __('fulfillment::messages.cod_already_booked')]);

    expect($order->fresh())->payment_status->toBe('cod_pending')->payment_method->toBe('cod')
        ->and(($this->transfer)($order)->status->value)->toBe('cancelled')
        ->and(($this->cod)($order)->status->value)->toBe('pending')
        ->and($shipment->fresh())->cod_amount->toBe(330_000)
        ->and(DB::table('payment_transactions')->where('type', 'confirm')->exists())->toBeFalse();
});

it('khoản chuyển khoản đã huỷ chỉ xác nhận được khi khoản COD thay nó còn chờ và cùng số tiền', function () {
    $payments = app(PaymentService::class);
    $order = ($this->confirmedCod)();
    expect($payments->canConfirmManually(($this->transfer)($order)))->toBeTrue();

    ($this->cod)($order)->update(['amount' => 350_000]);
    expect($payments->canConfirmManually(($this->transfer)($order)))->toBeFalse();
    ($this->confirmTransfer)($order)->assertSessionHasErrors('business');

    ($this->cod)($order)->update(['amount' => 330_000, 'status' => 'paid']);
    expect($payments->canConfirmManually(($this->transfer)($order)))->toBeFalse();

    [$cancelled] = ($this->place)();
    ($this->system)(fn () => app(OrderCommands::class)->cancel($cancelled->id, 'Đổi ý', 'customer'));
    expect($payments->canConfirmManually(($this->transfer)($cancelled)))->toBeFalse();
});
