<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Contracts\Extensions;
use Modules\Fulfillment\Application\CarrierRegistry;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Fulfillment\Tests\Feature\Fixtures\FakeApiCarrier;
use Modules\Ordering\Application\OrderCommands;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Events\OrderAmountChanged;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Payment\Application\GatewayRegistry;
use Modules\Payment\Contracts\Payments;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Tests\Feature\Fixtures\FakeOnlineGateway;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\Money;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Sửa phí giao trước khi hàng rời kho (L117): tổng đơn, khoản phải thu/hoàn và tiền thu hộ trên vận đơn luôn khớp nhau.
| Đơn 1 × 300.000 + phí giao 30.000.
*/
beforeEach(function () {
    C::autoConfirmCod();
    app(Extensions::class)->tag([FakeOnlineGateway::class], GatewayRegistry::TAG);
    ['s' => $this->s] = C::store();
    $this->place = function (string $method = 'cod'): Order {
        $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
        $placed = $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['payment_method' => $method, 'expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => "k-{$cart}"])->assertCreated();
        $this->token = ['X-Vani-Order-Token' => $placed->json('data.access_token')];

        return Order::query()->latest('id')->firstOrFail();
    };
    $this->paid = function (): Order {
        $order = ($this->place)('fake_online');
        $payment = Payment::query()->where('order_id', $order->id)->sole();
        $this->postJson('/api/payments/fake_online/callback', FakeOnlineGateway::callbackPayload($payment->public_id, "TXN-{$order->id}", 'paid', 330_000))->assertOk();

        return $order->fresh();
    };
    $this->change = fn (Order $order, int $amount, array $with = []) => $this->post("/admin/orders/orders/{$order->id}/shipping-fee", [
        'amount' => $amount, 'reason' => 'giao xa', 'customer_agreed' => true, 'lock_version' => $order->fresh()->lock_version, ...$with,
    ]);
    $this->system = fn (Closure $call) => app(CurrentContext::class)->runAs(ContextScope::system('test'), $call);
    $this->shipment = fn (Order $order): Shipment => Shipment::query()->where('order_id', $order->id)->where('status', '!=', 'cancelled')->sole();
    $this->deliver = fn (Order $order) => ($this->system)(function () use ($order) {
        $shipment = ($this->shipment)($order);
        app(FulfillmentService::class)->book($shipment->id, "T-{$order->id}");
        foreach ([ShipmentStatus::PickedUp, ShipmentStatus::Delivered] as $status) {
            app(FulfillmentService::class)->updateStatus($shipment->id, $status, "{$status->value}-{$order->id}", 'staff');
        }
    });
    // Khoản thanh toán của đơn: [số tiền, đã hoàn, trạng thái], cũ trước.
    $this->payments = fn (Order $order): array => Payment::query()->where('order_id', $order->id)->orderBy('id')->get()
        ->map(fn (Payment $payment): array => [$payment->amount, $payment->refunded_amount, $payment->status->value])->all();
    $this->clean = function (): void {
        $this->artisan('vani:fulfillment:verify-shipments', ['--grace' => 0])->assertSuccessful();
        $this->artisan('vani:payment:verify')->assertSuccessful();
    };
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'orders.cancel', 'customers.pii', 'payments.view', 'payments.confirm']), 'staff');
});

it('COD chờ thu: tăng rồi giảm phí, số phải thu và vận đơn theo tổng mới, có lịch sử', function () {
    $order = ($this->place)();
    $first = ($this->shipment)($order);
    $this->get("/admin/orders/orders/{$order->id}")->assertInertia(fn (Assert $page) => $page->where('can.change_shipping_fee', true)->where('order.amounts.due_on_delivery', 330_000));
    Event::fake([OrderAmountChanged::class]);

    ($this->change)($order, 50_000)->assertSessionHasNoErrors();

    expect($order->fresh()->only(['shipping_amount', 'total_amount']))->toBe(['shipping_amount' => 50_000, 'total_amount' => 350_000])
        ->and($order->fresh()->shipping_method['fee'])->toBe(50_000)
        ->and(($this->payments)($order))->toBe([[350_000, 0, 'pending']])
        ->and($first->fresh()->status)->toBe(ShipmentStatus::Cancelled)
        ->and(($this->shipment)($order)->cod_amount)->toBe(350_000)
        ->and(json_decode((string) DB::table('order_events')->where('order_id', $order->id)->where('type', 'shipping_fee_changed')->value('data'), true))
        ->toMatchArray(['from' => 30_000, 'to' => 50_000, 'from_total' => 330_000, 'to_total' => 350_000, 'customer_agreed' => true])
        ->and((int) DB::table('order_adjustments')->where('order_id', $order->id)->where('type', 'shipping_fee')->value('amount'))->toBe(20_000);
    Event::assertDispatched(OrderAmountChanged::class, fn (OrderAmountChanged $event) => $event->difference() === 20_000 && $event->kind === 'shipping_fee');

    ($this->change)($order, 0, ['customer_agreed' => false])->assertSessionHasNoErrors();
    expect(($this->payments)($order))->toBe([[300_000, 0, 'pending']])->and(($this->shipment)($order)->cod_amount)->toBe(300_000);
    ($this->clean)();

    // Tầng giá vẫn khớp tổng (I7).
    $pricing = app(OrderReader::class)->priceBreakdown($order->id);
    expect($pricing->subtotal - $pricing->promotionDiscount - $pricing->voucherDiscount - $pricing->otherDiscount + $pricing->shipping)->toBe($pricing->total);
    ($this->deliver)($order);
    expect($order->fresh()->payment_status)->toBe('cod_collected')->and(($this->payments)($order))->toBe([[300_000, 0, 'paid']]);
});

it('đơn chờ xác nhận chưa có vận đơn: chỉ đổi số phải thu', function () {
    T::seed(fn () => app(Settings::class)->set('vani.cod', 'auto_confirm_mode', 'off'));
    $order = ($this->place)();
    ($this->change)($order, 45_000)->assertSessionHasNoErrors();

    expect(($this->payments)($order))->toBe([[345_000, 0, 'pending']])->and(Shipment::query()->count())->toBe(0);
});

it('đơn đã trả, tăng phí: thu thêm khi giao đúng phần thiếu, không tự hoàn, trạng thái đơn giữ nguyên', function () {
    $order = ($this->paid)();
    expect(($this->shipment)($order)->cod_amount)->toBe(0);

    ($this->change)($order, 50_000)->assertSessionHasNoErrors();
    ($this->change)($order, 60_000)->assertSessionHasNoErrors();

    expect(($this->payments)($order))->toBe([[330_000, 0, 'paid'], [30_000, 0, 'pending']])
        ->and($order->fresh()->payment_status)->toBe('paid')
        ->and(($this->shipment)($order)->cod_amount)->toBe(30_000)
        ->and(app(Payments::class)->latestForOrder($order->id)->amount)->toBe(330_000);
    $this->get("/admin/orders/orders/print?ids[]={$order->id}")->assertViewHas('orders', fn (mixed $orders) => str_contains((string) $orders[0]['collect_on_delivery'], '30.000'));
    $this->getJson("/api/storefront/v1/orders/{$order->public_id}", $this->token)->assertOk()->assertJsonPath('data.due_on_delivery.amount', 30_000)->assertJsonPath('data.payment.amount.amount', 330_000);
    ($this->clean)();

    ($this->deliver)($order);
    expect(($this->payments)($order))->toBe([[330_000, 0, 'paid'], [30_000, 0, 'paid']])
        ->and($order->fresh()->only(['payment_status', 'supplement_due_amount']))->toBe(['payment_status' => 'paid', 'supplement_due_amount' => 0])
        ->and(DB::table('refunds')->count())->toBe(0);
    ($this->clean)();
});

it('đơn đã trả, giảm phí: trừ phần còn thu thêm trước, phần vượt mới hoàn', function () {
    $order = ($this->paid)();
    ($this->change)($order, 50_000)->assertSessionHasNoErrors();
    ($this->change)($order, 10_000)->assertSessionHasNoErrors();

    expect(($this->payments)($order))->toBe([[330_000, 20_000, 'partially_refunded'], [20_000, 0, 'cancelled']])
        ->and($order->fresh()->only(['payment_status', 'total_amount', 'supplement_due_amount']))->toBe(['payment_status' => 'partially_refunded', 'total_amount' => 310_000, 'supplement_due_amount' => 0])
        ->and(($this->shipment)($order)->cod_amount)->toBe(0);

    // Tăng lại sau khi đã hoàn: mở khoản thu thêm mới, hãng nộp đúng khoản đó.
    ($this->change)($order, 25_000)->assertSessionHasNoErrors();
    ($this->deliver)($order);
    expect(($this->payments)($order))->toBe([[330_000, 20_000, 'partially_refunded'], [20_000, 0, 'cancelled'], [15_000, 0, 'paid']]);
    ($this->clean)();
});

it('vận đơn đã đặt ở hãng: huỷ ở hãng sau commit rồi tạo lại theo số mới', function () {
    app(Extensions::class)->tag([FakeApiCarrier::class], CarrierRegistry::CARRIERS_TAG);
    FakeApiCarrier::$cancelled = [];
    $order = ($this->place)();
    $shipment = ($this->shipment)($order);
    DB::table('shipments')->where('id', $shipment->id)->update(['carrier_code' => 'fake_api', 'tracking_number' => 'FK1', 'status' => 'created']);

    ($this->change)($order, 50_000)->assertSessionHasNoErrors();

    expect(FakeApiCarrier::$cancelled)->toBe([$shipment->public_id])
        ->and(($this->shipment)($order)->cod_amount)->toBe(350_000);
    ($this->clean)();
});

it('đơn đã trả chỉ giảm phí: vận đơn không phải tạo lại vì tiền thu hộ vẫn bằng 0', function () {
    $order = ($this->paid)();
    $shipment = ($this->shipment)($order);
    ($this->change)($order, 0)->assertSessionHasNoErrors();

    expect(($this->shipment)($order)->id)->toBe($shipment->id)->and(($this->payments)($order))->toBe([[330_000, 30_000, 'partially_refunded']]);
});

it('còn khoản thu thêm mà huỷ đơn: hoàn đủ tiền đã trả, không còn gì phải thu', function () {
    $order = ($this->paid)();
    ($this->change)($order, 50_000)->assertSessionHasNoErrors();
    ($this->system)(fn () => app(OrderCommands::class)->cancel($order->id, 'khách đổi ý', 'staff'));

    expect(($this->payments)($order))->toBe([[330_000, 330_000, 'refunded'], [20_000, 0, 'cancelled']])
        ->and($order->fresh()->only(['payment_status', 'supplement_due_amount']))->toBe(['payment_status' => 'refunded', 'supplement_due_amount' => 0]);
});

it('đã thu cả khoản thu thêm: hoàn theo đơn lấy từ một khoản nếu đủ, không thì chia, không hoàn hai lần', function () {
    $order = ($this->paid)();
    ($this->change)($order, 50_000)->assertSessionHasNoErrors();
    ($this->deliver)($order);
    $refund = fn (int $amount, string $key) => ($this->system)(fn () => app(Payments::class)->refundOrder($order->id, Money::vnd($amount), 'return:R1', $key));

    $refund(100_000, 'return-1');
    expect(($this->payments)($order))->toBe([[330_000, 100_000, 'partially_refunded'], [20_000, 0, 'paid']])
        ->and($order->fresh()->payment_status)->toBe('partially_refunded');
    $refund(250_000, 'return-2');
    $refund(250_000, 'return-2');
    expect(($this->payments)($order))->toBe([[330_000, 330_000, 'refunded'], [20_000, 20_000, 'refunded']])
        ->and($order->fresh()->payment_status)->toBe('refunded')
        ->and((int) DB::table('refunds')->sum('amount'))->toBe(350_000);
});

it('tách kiện đơn đã trả: phần thu thêm giữ ở kiện đầu', function () {
    $order = ($this->paid)();
    ($this->change)($order, 50_000)->assertSessionHasNoErrors();
    $line = $order->lines()->sole();
    DB::table('order_lines')->where('id', $line->id)->update(['quantity' => 2]);
    $shipment = ($this->shipment)($order);
    DB::table('shipment_lines')->where('shipment_id', $shipment->id)->update(['quantity' => 2]);
    $second = app(FulfillmentService::class)->split($shipment->id, [$line->id => 1]);

    expect([$shipment->fresh()->cod_amount, Shipment::query()->findOrFail($second)->cod_amount])->toBe([20_000, 0]);
});

it('từ chối: chưa hỏi khách, phí không đổi, bản cũ, online chưa trả, đơn quốc tế, hàng đã rời kho, thiếu quyền', function () {
    $order = ($this->place)();
    $rejected = function (Order $target, int $amount, string $message, array $with = []): void {
        $before = $target->fresh()->total_amount;
        ($this->change)($target, $amount, $with)->assertSessionHasErrors(['business' => __($message)]);
        expect($target->fresh()->total_amount)->toBe($before);
    };

    $rejected($order, 50_000, 'ordering::messages.customer_agreement_required', ['customer_agreed' => false]);
    $rejected($order, 30_000, 'ordering::messages.invalid_shipping_fee.unchanged');
    $rejected($order, 50_000, 'ordering::messages.stale', ['lock_version' => 999]);
    ($this->change)($order, 50_000, ['reason' => ''])->assertSessionHasErrors('reason');
    $rejected(($this->place)('fake_online'), 50_000, 'ordering::messages.cannot_change_shipping_fee');

    $abroad = ($this->place)();
    DB::table('orders')->where('id', $abroad->id)->update(['currency_code' => 'USD']);
    $rejected($abroad, 50_000, 'ordering::messages.cannot_change_shipping_fee');

    ($this->deliver)($order);
    $rejected($order, 50_000, 'ordering::messages.cannot_change_shipping_fee');

    $this->actingAs(T::staff(['admin.access', 'orders.view']), 'staff');
    ($this->change)($abroad, 50_000)->assertForbidden();
});

it('đơn đã trả mà không có cách thu khi giao: từ chối, đơn giữ nguyên', function () {
    $order = ($this->paid)();
    ($this->system)(fn () => app(PluginManager::class)->disable('vani.cod'));

    ($this->change)($order, 50_000)->assertSessionHasErrors(['business' => __('payment::messages.no_collect_on_delivery')]);
    expect($order->fresh()->total_amount)->toBe(330_000)->and(($this->payments)($order))->toBe([[330_000, 0, 'paid']]);
});

it('thuế của đơn gồm thuế phí giao, và đổi theo khi sửa phí giao', function () {
    $order = ($this->place)();
    expect([$order->shipping_tax_rate_bp, $order->tax_amount])->toBe([1_000, 27_273 + 2_727]);

    ($this->change)($order, 55_000)->assertSessionHasNoErrors();
    expect($order->fresh()->tax_amount)->toBe(27_273 + 5_000);

    ($this->change)($order, 0)->assertSessionHasNoErrors();
    expect($order->fresh()->tax_amount)->toBe(27_273);
});
