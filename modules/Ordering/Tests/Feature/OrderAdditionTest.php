<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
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
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Tests\Feature\Fixtures\FakeOnlineGateway;
use Modules\Pricing\Contracts\Data\ManagedPriceList;
use Modules\Pricing\Contracts\Data\PriceQuotaRule;
use Modules\Pricing\Contracts\ManagedPriceLists;
use Modules\Pricing\Contracts\PriceQuotas;
use Modules\Pricing\Persistence\Models\Price;
use Modules\Returns\Contracts\Returns;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Thêm hàng, tăng số lượng trước khi hàng rời kho (L117 đợt 2): dòng cũ giữ giá và ưu đãi, hàng thêm theo giá hiện tại; tổng
| đơn, tồn giữ, khoản phải thu và vận đơn luôn khớp nhau. Đơn 1 × S 300.000 + phí giao 30.000; M giá 200.000.
*/
beforeEach(function () {
    C::autoConfirmCod();
    app(Extensions::class)->tag([FakeOnlineGateway::class], GatewayRegistry::TAG);
    ['s' => $this->s, 'm' => $this->m, 'brand' => $this->brand] = C::store();
    $this->place = function (array $payload = [], int $quantity = 1): Order {
        $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => $quantity], $headers)->assertOk();
        $payload = C::orderPayload($payload);
        $total = $this->postJson("/api/storefront/v1/checkout/{$cart}/quote", $payload, $headers)->assertOk()->json('data.total.amount');
        $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", [...$payload, 'expected_total' => $total], [...$headers, 'Idempotency-Key' => "k-{$cart}"])->assertCreated();

        return Order::query()->latest('id')->firstOrFail();
    };
    $this->paid = function (): Order {
        $order = ($this->place)(['payment_method' => 'fake_online']);
        $payment = Payment::query()->where('order_id', $order->id)->sole();
        $this->postJson('/api/payments/fake_online/callback', FakeOnlineGateway::callbackPayload($payment->public_id, "TXN-{$order->id}", 'paid', 330_000))->assertOk();

        return $order->fresh();
    };
    $this->lines = fn (array $quantities): array => array_map(fn (int $id, int $quantity): array => ['variant_id' => $id, 'quantity' => $quantity], array_keys($quantities), $quantities);
    $this->add = fn (Order $order, array $quantities, int $expectedTotal, array $with = []) => $this->post("/admin/orders/orders/{$order->id}/lines", [
        'lines' => ($this->lines)($quantities), 'reason' => 'khách mua thêm', 'expected_total' => $expectedTotal, 'customer_agreed' => true, 'lock_version' => $order->fresh()->lock_version, ...$with,
    ]);
    $this->system = fn (Closure $call) => app(CurrentContext::class)->runAs(ContextScope::system('test'), $call);
    $this->shipment = fn (Order $order): Shipment => Shipment::query()->where('order_id', $order->id)->where('status', '!=', 'cancelled')->sole();
    $this->shipped = fn (Order $order): array => ($this->shipment)($order)->lines()->orderBy('order_line_id')->pluck('quantity', 'order_line_id')->all();
    $this->deliver = fn (Order $order) => ($this->system)(function () use ($order) {
        $shipment = ($this->shipment)($order);
        app(FulfillmentService::class)->book($shipment->id, "T-{$order->id}");
        foreach ([ShipmentStatus::PickedUp, ShipmentStatus::Delivered] as $status) {
            app(FulfillmentService::class)->updateStatus($shipment->id, $status, "{$status->value}-{$order->id}", 'staff');
        }
    });
    $this->payments = fn (Order $order): array => Payment::query()->where('order_id', $order->id)->orderBy('id')->get()
        ->map(fn (Payment $payment): array => [$payment->amount, $payment->refunded_amount, $payment->status->value])->all();
    $this->reserved = fn (int $variantId): int => (int) DB::table('stock_levels')->where('variant_id', $variantId)->value('reserved');
    $this->clean = function (Order $order): void {
        $this->artisan('vani:fulfillment:verify-shipments', ['--grace' => 0])->assertSuccessful();
        $this->artisan('vani:payment:verify')->assertSuccessful();
        // Tầng giá (I7) và tổng dòng khớp tổng đơn.
        $order = $order->fresh();
        $pricing = app(OrderReader::class)->priceBreakdown($order->id);
        expect($pricing->subtotal - $pricing->promotionDiscount - $pricing->voucherDiscount - $pricing->otherDiscount + $pricing->shipping + $pricing->fees)->toBe($pricing->total)
            ->and((int) $order->lines()->sum('total_amount') + $order->shipping_amount)->toBe($order->total_amount)
            ->and((int) $order->lines()->sum('subtotal_amount'))->toBe($order->subtotal_amount)
            ->and((int) $order->lines()->sum('tax_amount'))->toBe($order->tax_amount);
    };
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'orders.cancel', 'returns.view', 'returns.manage', 'returns.refund']), 'staff');
});

it('COD chờ thu: thêm mẫu khác và tăng số lượng, dòng cũ giữ nguyên, tiền thu hộ và vận đơn theo tổng mới', function () {
    $order = ($this->place)();
    $original = $order->lines()->sole();
    $first = ($this->shipment)($order);
    // Giá S tăng sau khi khách đặt: chỉ phần thêm tính giá mới.
    Price::query()->where('variant_id', $this->s->id)->update(['amount' => 350_000]);
    $this->get("/admin/orders/orders/{$order->id}")->assertInertia(fn (Assert $page) => $page->where('can.add_lines', true));
    $this->getJson("/admin/orders/orders/{$order->id}/lines/variants?q={$this->m->sku}")->assertOk()->assertJsonPath('data.0.variant_id', $this->m->id);
    $this->postJson("/admin/orders/orders/{$order->id}/lines/preview", ['lines' => ($this->lines)([$this->s->id => 1, $this->m->id => 2])])->assertOk()
        ->assertJsonPath('total', 330_000 + 350_000 + 400_000)->assertJsonPath('lines.0.unit_amount', 350_000)->assertJsonPath('lines.0.available', 9)->assertJsonPath('issues', []);
    Event::fake([OrderAmountChanged::class]);

    ($this->add)($order, [$this->s->id => 1, $this->m->id => 2], 1_080_000)->assertSessionHasNoErrors();

    $lines = $order->lines()->orderBy('id')->get();
    expect($lines->map(fn ($line): array => [$line->variant_id, $line->quantity, $line->unit_amount, $line->discount_amount, $line->total_amount])->all())
        ->toBe([[$this->s->id, 1, 300_000, 0, 300_000], [$this->s->id, 1, 350_000, 0, 350_000], [$this->m->id, 2, 200_000, 0, 400_000]])
        ->and($lines[0]->attributesToArray())->toEqual($original->attributesToArray())
        ->and($order->fresh()->only(['subtotal_amount', 'shipping_amount', 'total_amount']))->toBe(['subtotal_amount' => 1_050_000, 'shipping_amount' => 30_000, 'total_amount' => 1_080_000])
        ->and(($this->payments)($order))->toBe([[1_080_000, 0, 'pending']])
        ->and($first->fresh()->status)->toBe(ShipmentStatus::Cancelled)
        ->and(($this->shipment)($order)->cod_amount)->toBe(1_080_000)
        ->and(($this->shipped)($order))->toBe([$lines[0]->id => 1, $lines[1]->id => 1, $lines[2]->id => 2])
        ->and([($this->reserved)($this->s->id), ($this->reserved)($this->m->id)])->toBe([2, 2])
        ->and(json_decode((string) DB::table('order_events')->where('order_id', $order->id)->where('type', 'lines_added')->value('data'), true))
        ->toMatchArray(['from_total' => 330_000, 'to_total' => 1_080_000, 'customer_agreed' => true])
        ->and((int) DB::table('order_adjustments')->where('order_id', $order->id)->where('type', 'lines_added')->value('amount'))->toBe(750_000);
    Event::assertDispatched(OrderAmountChanged::class, fn (OrderAmountChanged $event) => $event->kind === OrderAmountChanged::LINES_ADDED && $event->changesLines() && $event->difference() === 750_000);
    ($this->clean)($order);

    ($this->deliver)($order);
    expect($order->fresh()->payment_status)->toBe('cod_collected')
        ->and([(int) DB::table('stock_levels')->where('variant_id', $this->s->id)->value('on_hand'), ($this->reserved)($this->s->id)])->toBe([8, 0]);
});

it('đơn chờ xác nhận chưa có vận đơn: thêm hàng rồi xác nhận, vận đơn có đủ hàng', function () {
    T::seed(fn () => app(Settings::class)->set('vani.cod', 'auto_confirm_mode', 'off'));
    $order = ($this->place)();
    ($this->add)($order, [$this->m->id => 1], 530_000)->assertSessionHasNoErrors();
    expect(Shipment::query()->count())->toBe(0);

    ($this->system)(fn () => app(OrderCommands::class)->confirm($order->id, 'staff'));
    expect(($this->shipment)($order)->cod_amount)->toBe(530_000)->and(($this->shipped)($order))->toHaveCount(2);
    ($this->clean)($order);
});

it('đơn đã trả: thu phần hàng thêm khi giao; khách bỏ lại hàng đó thì không hoàn tiền thật', function () {
    $order = ($this->paid)();
    ($this->add)($order, [$this->m->id => 2], 730_000)->assertSessionHasNoErrors();

    expect(($this->payments)($order))->toBe([[330_000, 0, 'paid'], [400_000, 0, 'pending']])
        ->and($order->fresh()->only(['payment_status', 'supplement_due_amount']))->toBe(['payment_status' => 'paid', 'supplement_due_amount' => 400_000])
        ->and(($this->shipment)($order)->cod_amount)->toBe(400_000);

    $added = $order->lines()->where('variant_id', $this->m->id)->sole();
    $this->post("/admin/orders/orders/{$order->id}/cancel-lines", ['lines' => [$added->id => 1], 'reason' => 'khách bớt', 'cause' => 'customer', 'lock_version' => $order->fresh()->lock_version])->assertSessionHasNoErrors();
    expect(($this->payments)($order))->toBe([[330_000, 0, 'paid'], [200_000, 0, 'pending']])
        ->and(DB::table('refunds')->count())->toBe(0)
        ->and(($this->reserved)($this->m->id))->toBe(1);
    ($this->clean)($order);

    ($this->deliver)($order);
    expect(($this->payments)($order))->toBe([[330_000, 0, 'paid'], [200_000, 0, 'paid']]);

    // Trả lại món thêm sau khi nhận: hoàn đúng giá món đó.
    ($this->system)(fn () => app(Returns::class)->request($order->id, [$added->id => 1], 'wrong_size', null, 'staff'));
    $return = ReturnRequest::query()->sole();
    $this->post("/admin/returns/returns/{$return->id}/transition", ['to' => 'approved', 'lock_version' => $return->lock_version])->assertSessionHasNoErrors();
    $this->post("/admin/returns/returns/{$return->id}/receive", ['conditions' => []])->assertSessionHasNoErrors();
    $this->post("/admin/returns/returns/{$return->id}/resolve", ['amount' => 200_000])->assertSessionHasNoErrors();
    expect((int) DB::table('refunds')->sum('amount'))->toBe(200_000);
    $this->artisan('vani:payment:verify')->assertSuccessful();
});

it('hàng thêm không được khuyến mãi; bớt hàng thêm không làm hàng cũ mất ưu đãi', function () {
    C::promotion(['name' => 'Giảm 50k', 'action_type' => 'amount_off', 'action_config' => ['amount' => 50_000]]);
    $order = ($this->place)([], 2);
    expect($order->discount_amount)->toBe(50_000);

    ($this->add)($order, [$this->s->id => 2], $order->total_amount + 600_000)->assertSessionHasNoErrors();
    [$original, $added] = $order->lines()->orderBy('id')->get()->all();
    expect([$original->discount_amount, $added->discount_amount, $order->fresh()->discount_amount])->toBe([50_000, 0, 50_000]);

    $this->post("/admin/orders/orders/{$order->id}/cancel-lines", ['lines' => [$added->id => 1], 'reason' => 'khách bớt', 'cause' => 'customer', 'lock_version' => $order->fresh()->lock_version])->assertSessionHasNoErrors();
    expect($original->fresh()->discount_amount)->toBe(50_000)
        ->and($order->fresh()->total_amount)->toBe(600_000 - 50_000 + 300_000 + 30_000)
        ->and(DB::table('order_adjustments')->where('type', 'promotion_clawback')->exists())->toBeFalse();
    ($this->clean)($order);
});

it('suất giá: hàng thêm trừ suất, hết lượt thì từ chối; bớt dòng nào chỉ hoàn suất của dòng đó', function () {
    $listId = app(ManagedPriceLists::class)->sync('vani.pricing-campaign', '1', new ManagedPriceList(
        'Flash sale', ManagedPriceList::TYPE_SALE, true, [$this->s->id => 200_000], priority: 30,
        quotas: [new PriceQuotaRule(PriceQuotaRule::SCOPE_PRODUCT, $this->s->product_id, 10, 3)],
    ));
    $used = fn (): array => [app(PriceQuotas::class)->status($listId)[0]->sold, (int) DB::table('price_quota_customers')->value('used')];
    $order = ($this->place)(); // 200.000 + 30.000
    $cancel = fn (int $lineId, int $quantity) => $this->post("/admin/orders/orders/{$order->id}/cancel-lines", ['lines' => [$lineId => $quantity], 'reason' => 'khách bớt', 'cause' => 'customer', 'lock_version' => $order->fresh()->lock_version])->assertSessionHasNoErrors();

    $issue = $this->postJson("/admin/orders/orders/{$order->id}/lines/preview", ['lines' => ($this->lines)([$this->s->id => 3])])->assertOk()->json('issues');
    expect($issue)->toHaveCount(1);
    ($this->add)($order, [$this->s->id => 3], 830_000)->assertSessionHasErrors(['business' => $issue[0]]);
    ($this->add)($order, [$this->s->id => 2], 630_000)->assertSessionHasNoErrors();
    expect($used())->toBe([3, 3]);

    // Khách đã hết lượt: hàng thêm tiếp theo là giá thường, bớt dòng đó không trả suất.
    ($this->add)($order, [$this->s->id => 1], 930_000)->assertSessionHasNoErrors();
    [, $flash, $normal] = $order->lines()->orderBy('id')->get()->all();
    expect([$flash->unit_amount, $normal->unit_amount])->toBe([200_000, 300_000])->and($used())->toBe([3, 3]);
    $cancel($normal->id, 1);
    expect($used())->toBe([3, 3]);
    $cancel($flash->id, 1);
    expect($used())->toBe([2, 2]);

    ($this->system)(fn () => app(OrderCommands::class)->cancel($order->id, 'khách huỷ', 'staff'));
    expect($used())->toBe([0, 0]);
});

it('thêm set: giữ đủ món, chụp thành phần, bớt set thì nhả đủ món', function () {
    ['F' => $set] = C::sets($this->brand, ['F' => [$this->s->id => 1, $this->m->id => 2]]);
    $order = ($this->place)();
    ($this->add)($order, [$set->id => 2], 1_130_000)->assertSessionHasNoErrors();

    $line = $order->lines()->where('variant_id', $set->id)->sole();
    expect($line->components()->pluck('quantity', 'variant_id')->all())->toBe([$this->s->id => 1, $this->m->id => 2])
        ->and([($this->reserved)($this->s->id), ($this->reserved)($this->m->id)])->toBe([3, 4]);
    $this->post("/admin/orders/orders/{$order->id}/cancel-lines", ['lines' => [$line->id => 1], 'reason' => 'khách bớt', 'cause' => 'customer', 'lock_version' => $order->fresh()->lock_version])->assertSessionHasNoErrors();
    expect([($this->reserved)($this->s->id), ($this->reserved)($this->m->id)])->toBe([2, 2]);
    ($this->clean)($order);
});

it('hàng thêm giá 0: vận đơn vẫn dựng lại dù tiền thu hộ không đổi', function () {
    $order = ($this->place)();
    $first = ($this->shipment)($order);
    Price::query()->where('variant_id', $this->m->id)->update(['amount' => 0]);

    ($this->add)($order, [$this->m->id => 1], 330_000, ['customer_agreed' => false])->assertSessionHasNoErrors();
    expect(($this->shipment)($order)->id)->not->toBe($first->id)->and(($this->shipped)($order))->toHaveCount(2);
    ($this->clean)($order);
});

it('vận đơn đã đặt ở hãng: huỷ ở hãng sau commit rồi tạo lại có hàng thêm', function () {
    app(Extensions::class)->tag([FakeApiCarrier::class], CarrierRegistry::CARRIERS_TAG);
    FakeApiCarrier::$cancelled = [];
    $order = ($this->place)();
    $shipment = ($this->shipment)($order);
    DB::table('shipments')->where('id', $shipment->id)->update(['carrier_code' => 'fake_api', 'tracking_number' => 'FK1', 'status' => 'created']);

    ($this->add)($order, [$this->m->id => 1], 530_000)->assertSessionHasNoErrors();
    expect(FakeApiCarrier::$cancelled)->toBe([$shipment->public_id])->and(($this->shipped)($order))->toHaveCount(2);
    ($this->clean)($order);
});

it('huỷ cả đơn sau khi thêm hàng: nhả hết hàng, hoàn đủ tiền đã trả', function () {
    $order = ($this->paid)();
    ($this->add)($order, [$this->m->id => 1], 530_000)->assertSessionHasNoErrors();
    ($this->system)(fn () => app(OrderCommands::class)->cancel($order->id, 'khách đổi ý', 'staff'));

    expect(($this->payments)($order))->toBe([[330_000, 330_000, 'refunded'], [200_000, 0, 'cancelled']])
        ->and([($this->reserved)($this->s->id), ($this->reserved)($this->m->id)])->toBe([0, 0]);
});

it('từ chối và giữ nguyên đơn: chưa hỏi khách, giá vừa đổi, hết hàng, không bán, bản cũ, trạng thái không cho, thiếu quyền', function () {
    $order = ($this->place)();
    $rejected = function (Order $target, array $quantities, int $total, string $message, array $with = []): void {
        $state = fn (): array => [$target->fresh()->total_amount, $target->lines()->count(), ($this->reserved)($this->m->id), DB::table('order_events')->where('type', 'lines_added')->count()];
        $before = $state();
        ($this->add)($target, $quantities, $total, $with)->assertSessionHasErrors(['business' => $message]);
        expect($state())->toBe($before);
    };
    $m = $this->m->id;

    $rejected($order, [$m => 1], 530_000, __('ordering::messages.customer_agreement_required'), ['customer_agreed' => false]);
    $rejected($order, [$m => 1], 520_000, __('ordering::messages.invalid_added_lines.price_changed'));
    $rejected($order, [$m => 11], 2_530_000, __('ordering::messages.added_line_out_of_stock', ['sku' => $this->m->sku, 'available' => 10]));
    $rejected($order, [$m => 1], 530_000, __('ordering::messages.stale'), ['lock_version' => 999]);
    $rejected($order, [999_999 => 1], 330_000, __('ordering::messages.invalid_added_lines.unavailable'));
    ($this->add)($order, [$m => 1], 530_000, ['reason' => ''])->assertSessionHasErrors('reason');
    ($this->add)($order, [$m => 0], 330_000)->assertSessionHasErrors('lines.0.quantity');

    $closed = __('ordering::messages.cannot_add_lines');
    $rejected(($this->place)(['payment_method' => 'fake_online']), [$m => 1], 530_000, $closed);
    foreach ([['currency_code' => 'USD'], ['parent_order_id' => $order->id]] as $change) {
        $other = ($this->place)();
        DB::table('orders')->where('id', $other->id)->update($change);
        $rejected($other, [$m => 1], 530_000, $closed);
        $this->get("/admin/orders/orders/{$other->id}")->assertInertia(fn (Assert $page) => $page->where('can.add_lines', false));
    }
    ($this->deliver)($order);
    $rejected($order, [$m => 1], 530_000, $closed);

    $this->actingAs(T::staff(['admin.access', 'orders.view']), 'staff');
    ($this->add)($order, [$m => 1], 530_000)->assertForbidden();
    $this->postJson("/admin/orders/orders/{$order->id}/lines/preview", ['lines' => ($this->lines)([$m => 1])])->assertForbidden();
    $this->getJson("/admin/orders/orders/{$order->id}/lines/variants?q=a")->assertForbidden();
});
