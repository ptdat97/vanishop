<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Cart\Contracts\CartLineOption;
use Modules\Cart\Tests\Feature\Fixtures\EngravingOption;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Contracts\ShippingRateProvider;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Facades\Hook;
use Modules\Fulfillment\Application\CarrierRegistry;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Application\Listeners\CreateShipmentsOnConfirm;
use Modules\Fulfillment\Application\Listeners\RebuildShipmentsOnLinesChanged;
use Modules\Fulfillment\Contracts\FulfillmentRejected;
use Modules\Fulfillment\Contracts\ShipmentBooking;
use Modules\Fulfillment\Contracts\ShipmentReader;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Events\ShipmentStatusChanged;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Fulfillment\Tests\Feature\Fixtures\FakeApiCarrier;
use Modules\Fulfillment\Tests\Feature\Fixtures\FakeApiRates;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Ordering\Application\OrderCommands;
use Modules\Ordering\Events\OrderCompleted;
use Modules\Ordering\Events\OrderConfirmed;
use Modules\Ordering\Events\OrderLinesCancelled;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\SimpleXlsx;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Cart/Tests/Feature/Fixtures/EngravingOption.php';

beforeEach(function () {
    C::autoConfirmCod();
    app(Extensions::class)->tag([FakeApiCarrier::class], CarrierRegistry::CARRIERS_TAG);
    FakeApiCarrier::$failBooking = false;
    FakeApiCarrier::$duringBooking = null;
    FakeApiCarrier::$booked = [];
    FakeApiCarrier::$cancelled = [];
    FakeApiCarrier::$returnPickups = [];

    ['brand' => $this->brand, 's' => $this->s, 'm' => $this->m, 'location' => $this->location] = C::store();
    $this->api = '/api/storefront/v1';
    $this->headers = [];
    $this->ship = '/admin/fulfillment/shipments';
    $this->place = function (?array $lines = null, int $expected = 330_000) {
        $created = $this->postJson("{$this->api}/carts", [], $this->headers)->assertCreated();
        $headers = [...$this->headers, 'X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        foreach ($lines ?? [[$this->s, 1]] as [$variant, $quantity]) {
            $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $variant->id, 'quantity' => $quantity], $headers)->assertOk();
        }

        return $this->postJson("{$this->api}/checkout/{$cart}/orders", C::orderPayload(['expected_total' => $expected]), [...$headers, 'Idempotency-Key' => "k-{$cart}"])->assertCreated();
    };
    $this->order = fn () => Order::query()->withoutGlobalScopes()->latest('id')->first();
    $this->level = fn (mixed $variant, mixed $location = null) => DB::table('stock_levels')->where('variant_id', $variant->id)->where('location_id', ($location ?? $this->location)->id)->first();
    $this->asStaff = fn () => $this->actingAs(T::staff(['admin.access', 'fulfillment.view', 'fulfillment.manage', 'orders.view', 'orders.cancel']), 'staff');
});

it('E2E: xem sản phẩm → giỏ → COD → xác nhận → vận đơn → lấy hàng → giao → thu COD → hoàn tất', function () {
    $this->getJson("{$this->api}/products", $this->headers)->assertOk()->assertJsonPath('data.0.in_stock', true);
    $token = ($this->place)()->json('data.access_token');
    $order = ($this->order)();

    // Xác nhận COD tự động → vận đơn tạo tự động từ kho đã giữ hàng.
    $shipment = Shipment::query()->withoutGlobalScopes()->sole();
    expect($order->order_status->value)->toBe('processing')
        ->and($order->fulfillment_status)->toBe('allocated')
        ->and($shipment->status->value)->toBe('pending_booking')
        ->and($shipment->location_id)->toBe($this->location->id)
        ->and($shipment->cod_amount)->toBe(330_000);

    ($this->asStaff)();
    $this->post("{$this->ship}/{$shipment->id}/book", ['tracking_number' => 'VTP123456', 'service_code' => 'Viettel Post'])->assertSessionHasNoErrors();
    expect(($this->level)($this->s))->reserved->toEqual(1)->on_hand->toEqual(10);

    $this->post("{$this->ship}/{$shipment->id}/status", ['status' => 'picked_up'])->assertSessionHasNoErrors();
    expect(($this->level)($this->s))->reserved->toEqual(0)->on_hand->toEqual(9)
        ->and(($this->order)()->fulfillment_status)->toBe('shipped');

    // "Đang vận chuyển" chỉ đến từ webhook của hãng, nhân viên không ghi tay.
    $this->post("{$this->ship}/{$shipment->id}/status", ['status' => 'in_transit'])->assertSessionHasErrors('status');
    $this->post("{$this->ship}/{$shipment->id}/status", ['status' => 'delivered'])->assertSessionHasNoErrors();
    $this->post("{$this->ship}/{$shipment->id}/status", ['status' => 'picked_up'])->assertSessionHasErrors('business');

    $order = ($this->order)();
    expect($order->fulfillment_status)->toBe('delivered')
        ->and($order->payment_status)->toBe('cod_collected')
        ->and(DB::table('payments')->value('status'))->toBe('paid');

    $this->getJson("{$this->api}/orders/{$order->public_id}", [...$this->headers, 'X-Vani-Order-Token' => $token])->assertOk()
        ->assertJsonPath('data.status.code', 'delivered')
        ->assertJsonPath('data.shipments.0.tracking_number', 'VTP123456')
        ->assertJsonPath('data.shipments.0.status', 'delivered');

    $this->artisan('vani:orders:complete-delivered')->assertSuccessful();
    expect(($this->order)()->order_status->value)->toBe('processing');

    $this->travel(8)->days();
    $completed = [];
    Event::listen(OrderCompleted::class, function (OrderCompleted $event) use (&$completed): void {
        $completed[] = $event;
    });
    $this->artisan('vani:orders:complete-delivered')->assertSuccessful();
    expect(($this->order)()->order_status->value)->toBe('completed')
        ->and($completed)->toHaveCount(1)
        ->and($completed[0]->number)->toBe($order->number)
        ->and($completed[0]->total)->toBe(330_000);
});

it('giao thành công vẫn ghi nhận COD đúng một lần khi thông báo sau commit bị mất', function () {
    ($this->place)();
    $shipment = Shipment::query()->sole();
    ($this->asStaff)();
    $this->post("{$this->ship}/{$shipment->id}/book", ['tracking_number' => 'COD-ATOMIC'])->assertSessionHasNoErrors();
    $this->post("{$this->ship}/{$shipment->id}/status", ['status' => 'picked_up'])->assertSessionHasNoErrors();
    Event::fake([ShipmentStatusChanged::class]);

    $this->post("{$this->ship}/{$shipment->id}/status", ['status' => 'delivered'])->assertSessionHasNoErrors();
    $this->post("{$this->ship}/{$shipment->id}/status", ['status' => 'delivered'])->assertSessionHasErrors('business');

    $transaction = DB::table('payment_transactions')->where('type', 'cod_collected')->sole();
    expect($shipment->fresh()->status->value)->toBe('delivered')
        ->and(($this->order)()->payment_status)->toBe('cod_collected')
        ->and($transaction->gateway_transaction_id)->toBe("shipment:{$shipment->id}")
        ->and((int) $transaction->amount)->toBe(330_000);
    Event::assertDispatchedOnce(ShipmentStatusChanged::class);
});

it('hàng hoàn về: nhập lại kho, đơn "hoàn về", nhân viên huỷ đơn → huỷ COD', function () {
    ($this->place)();
    $shipment = Shipment::query()->withoutGlobalScopes()->sole();
    ($this->asStaff)();
    $this->post("{$this->ship}/{$shipment->id}/book", ['tracking_number' => 'GHN1'])->assertSessionHasNoErrors();
    foreach (['picked_up', 'failed_attempt', 'returning', 'returned'] as $status) {
        $this->post("{$this->ship}/{$shipment->id}/status", ['status' => $status])->assertSessionHasNoErrors();
    }

    $order = ($this->order)();
    expect(($this->level)($this->s)->on_hand)->toEqual(10)
        ->and(DB::table('stock_movements')->where('type', 'return')->count())->toBe(1)
        ->and($order->fulfillment_status)->toBe('returned_to_sender');

    $this->post("/admin/orders/orders/{$order->id}/cancel", ['reason' => 'Khách bom hàng'])->assertSessionHasNoErrors();
    expect(($this->order)()->order_status->value)->toBe('cancelled')
        ->and(DB::table('payments')->value('status'))->toBe('cancelled');
});

it('hàng hoàn về: cùng SKU ở hai dòng đơn (khác tuỳ chọn) → nhập lại kho đủ cả hai, một biến động', function () {
    app(Extensions::class)->contribute(CartLineOption::TAG, EngravingOption::class, 'vani.cod');
    $created = $this->postJson("{$this->api}/carts")->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $cart = $created->json('data.id');
    $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 2, 'options' => ['vani.cod' => ['text' => 'LAN']]], $headers)->assertOk();
    $this->postJson("{$this->api}/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 930_000]), [...$headers, 'Idempotency-Key' => "k-{$cart}"])->assertCreated();
    $shipment = Shipment::query()->withoutGlobalScopes()->sole();
    ($this->asStaff)();
    $this->post("{$this->ship}/{$shipment->id}/book", ['tracking_number' => 'GHN2'])->assertSessionHasNoErrors();
    $this->post("{$this->ship}/{$shipment->id}/status", ['status' => 'picked_up'])->assertSessionHasNoErrors();
    expect(($this->level)($this->s)->on_hand)->toEqual(7);

    foreach (['failed_attempt', 'returning', 'returned'] as $status) {
        $this->post("{$this->ship}/{$shipment->id}/status", ['status' => $status])->assertSessionHasNoErrors();
    }

    expect(($this->level)($this->s)->on_hand)->toEqual(10)
        ->and(DB::table('stock_movements')->where('type', 'return')->pluck('on_hand_delta')->all())->toBe([3]);
});

it('huỷ đơn khi vận đơn chưa lấy hàng → huỷ vận đơn, nhả hàng', function () {
    $token = ($this->place)()->json('data.access_token');
    $order = ($this->order)();

    $this->postJson("{$this->api}/orders/{$order->public_id}/cancel", ['reason' => 'Đổi ý'], [...$this->headers, 'X-Vani-Order-Token' => $token])->assertOk();

    expect(Shipment::query()->withoutGlobalScopes()->sole()->status->value)->toBe('cancelled')
        ->and(($this->level)($this->s)->reserved)->toEqual(0)
        ->and(($this->order)()->fulfillment_status)->toBe('unfulfilled');
});

it('huỷ đơn đã đặt vận đơn qua API gọi hãng sau commit', function () {
    app(Settings::class)->set('core', 'fulfillment.default_carrier', 'fake_api');
    app(Settings::class)->set('core', 'fulfillment.booking', 'on_create');
    $token = ($this->place)()->json('data.access_token');
    $order = ($this->order)();
    $shipment = Shipment::query()->sole();
    expect($shipment->tracking_number)->not->toBeNull();

    $this->postJson("{$this->api}/orders/{$order->public_id}/cancel", ['reason' => 'Đổi ý'], [
        ...$this->headers, 'X-Vani-Order-Token' => $token,
    ])->assertOk();

    expect(FakeApiCarrier::$cancelled)->toBe([$shipment->public_id])
        ->and($shipment->fresh()->status->value)->toBe('cancelled')
        ->and(($this->level)($this->s)->reserved)->toEqual(0);
});

it('khách huỷ ngay sau xác nhận, listener tạo vận đơn chạy sau → bỏ qua, không cảnh báo "nhân viên xử lý thủ công"', function () {
    $token = ($this->place)()->json('data.access_token');
    $order = ($this->order)();
    $this->postJson("{$this->api}/orders/{$order->public_id}/cancel", ['reason' => 'Đổi ý'], [...$this->headers, 'X-Vani-Order-Token' => $token])->assertOk();
    Log::spy();

    app(CreateShipmentsOnConfirm::class)->handle(new OrderConfirmed($order->id, $order->public_id, 'payment_captured'));

    Log::shouldNotHaveReceived('warning');
    expect(Shipment::query()->withoutGlobalScopes()->where('status', '!=', 'cancelled')->count())->toBe(0);
});

it('khách huỷ cả đơn ngay sau khi shop huỷ một phần, listener dựng lại vận đơn chạy sau → bỏ qua, không báo lỗi cho nhân viên', function () {
    $token = ($this->place)()->json('data.access_token');
    $order = ($this->order)();
    $this->postJson("{$this->api}/orders/{$order->public_id}/cancel", ['reason' => 'Đổi ý'], [...$this->headers, 'X-Vani-Order-Token' => $token])->assertOk();
    Log::spy();

    app(RebuildShipmentsOnLinesChanged::class)->handle(new OrderLinesCancelled($order->id, $order->public_id, 'cancel-1', [], 0, 'hết size', 'staff'));

    Log::shouldNotHaveReceived('error');
    expect(Shipment::query()->withoutGlobalScopes()->where('status', '!=', 'cancelled')->count())->toBe(0);
});

it('hãng có API, booking = on_create (điểm mở rộng): đặt vận đơn tự động sau commit; webhook trùng và sai thứ tự không làm lùi trạng thái', function () {
    app(Settings::class)->set('core', 'fulfillment.default_carrier', 'fake_api');
    app(Settings::class)->set('core', 'fulfillment.booking', 'on_create');
    ($this->place)();
    $shipment = Shipment::query()->withoutGlobalScopes()->sole();
    expect($shipment->status->value)->toBe('created')->and($shipment->tracking_number)->toBe('FK000001');

    $hook = fn (string $status, string $event) => $this->postJson('/api/shipping/fake_api/webhook', FakeApiCarrier::webhook('FK000001', $status, $event));
    $hook('picked_up', 'E1')->assertOk()->assertExactJson(['success' => true]);
    $hook('picked_up', 'E1')->assertOk();
    $hook('delivered', 'E3')->assertOk();
    $hook('in_transit', 'E2')->assertOk();

    expect($shipment->fresh()->status->value)->toBe('delivered')
        ->and(DB::table('shipment_events')->where('shipment_id', $shipment->id)->count())->toBe(5)
        ->and(($this->order)()->payment_status)->toBe('cod_collected');

    $this->postJson('/api/shipping/fake_api/webhook', [...FakeApiCarrier::webhook('FK000001', 'returned', 'E9'), 'status' => 'x'])->assertStatus(400);
    $this->postJson('/api/shipping/fake_api/webhook', FakeApiCarrier::webhook('KHONGCO', 'in_transit', 'E1'))->assertNotFound();
    $this->postJson('/api/shipping/manual/webhook', [])->assertNotFound();
});

it('hãng có API, mặc định booking = manual (ADR-046 chốt ②): xác nhận không gọi hãng; nhân viên "Đẩy lên hãng" hàng loạt; bấm trùng không đặt hai lần; hãng nhập tay bị bỏ qua', function () {
    app(Settings::class)->set('core', 'fulfillment.default_carrier', 'fake_api');
    ($this->place)();
    $api = Shipment::query()->withoutGlobalScopes()->sole();
    app(Settings::class)->set('core', 'fulfillment.default_carrier', 'manual');
    ($this->place)();
    $manual = Shipment::query()->withoutGlobalScopes()->whereKeyNot($api->id)->sole();
    ($this->asStaff)();
    expect($api->status->value)->toBe('pending_booking')->and(FakeApiCarrier::$booked)->toBe([]);
    $this->get("/admin/orders/orders/{$api->order_id}")->assertInertia(fn (Assert $page) => $page->where('panels', fn (mixed $panels) => collect($panels)->flatMap(fn (mixed $panel) => $panel['actions'] ?? [])->contains(fn (mixed $action) => $action['key'] === "{$api->id}-push" && $action['primary'])));

    $this->post("{$this->ship}/bulk-push", ['ids' => [$api->order_id, $manual->order_id]])
        ->assertSessionHas('success', fn (string $message) => str_contains($message, 'Đã đẩy 1 vận đơn') && str_contains($message, 'Bỏ qua 1'))
        ->assertSessionHas('bulk_result.skipped', fn (array $skipped): bool => array_column($skipped, 'reason') === ['Hãng nhập mã tay: tạo đơn ở hãng rồi nhập mã vận đơn.']);
    $this->post("{$this->ship}/bulk-push", ['ids' => [$api->order_id]])->assertSessionHas('success', fn (string $message) => str_contains($message, 'Đã đẩy 0 vận đơn'));

    expect($api->fresh()->status->value)->toBe('created')->and($api->fresh()->tracking_number)->toBe('FK000001')
        ->and(FakeApiCarrier::$booked)->toHaveCount(1)
        ->and($manual->fresh()->status->value)->toBe('pending_booking');
    $this->post("{$this->ship}/{$api->id}/push")->assertSessionHasErrors('business');
});

it('đẩy lên hãng bị lỗi → booking_failed; "Đẩy lại lên hãng" trên trang đơn đặt lại từ đầu; plugin gọi ShipmentBooking cùng kết quả', function () {
    app(Settings::class)->set('core', 'fulfillment.default_carrier', 'fake_api');
    FakeApiCarrier::$failBooking = true;
    ($this->place)();
    $shipment = Shipment::query()->withoutGlobalScopes()->sole();
    app(FulfillmentService::class)->bookAutomatically($shipment->id, 1);
    ($this->asStaff)();
    $this->get("/admin/orders/orders/{$shipment->order_id}")->assertInertia(fn (Assert $page) => $page->where('panels', fn (mixed $panels) => collect($panels)->flatMap(fn (mixed $panel) => $panel['actions'] ?? [])->contains(fn (mixed $action) => $action['key'] === "{$shipment->id}-push" && $action['label'] === 'Đẩy lại lên hãng')));
    FakeApiCarrier::$failBooking = false;

    $this->post("{$this->ship}/{$shipment->id}/push")->assertSessionHasNoErrors();

    expect($shipment->fresh()->status->value)->toBe('created')
        ->and(($this->order)()->delivery_issue)->toBeNull()
        ->and(app(ShipmentBooking::class)->pushToCarrier([$shipment->id]))->toBe(0);
});

it('hãng lỗi khi đặt vận đơn quá số lần thử → booking_failed, nhân viên chuyển sang nhập tay', function () {
    app(Settings::class)->set('core', 'fulfillment.default_carrier', 'fake_api');
    FakeApiCarrier::$failBooking = true;

    ($this->place)(); // lỗi hãng không làm hỏng phản hồi đặt hàng
    $shipment = Shipment::query()->withoutGlobalScopes()->sole();
    expect($shipment->status->value)->toBe('pending_booking');
    app(FulfillmentService::class)->bookAutomatically($shipment->id, 1);

    expect($shipment->fresh()->status->value)->toBe('booking_failed')
        ->and($shipment->fresh()->last_error)->toBe('Hãng đang bảo trì');
});

it('đơn giữ hàng ở hai kho → hai vận đơn; kiện nào rời kho thì trừ tồn kiện đó', function () {
    $store = I::location(['code' => 'ST-Q1', 'priority' => -1]);
    I::stock($this->location, $this->s->id, 1);
    I::stock($store, $this->s->id, 5);
    ($this->place)([[$this->s, 3]], 930_000);

    $shipments = Shipment::query()->withoutGlobalScopes()->orderBy('location_id')->get();
    expect($shipments)->toHaveCount(2)
        ->and(DB::table('shipment_lines')->where('shipment_id', $shipments[0]->id)->value('quantity'))->toEqual(1)
        ->and(DB::table('shipment_lines')->where('shipment_id', $shipments[1]->id)->value('quantity'))->toEqual(2)
        ->and($shipments[0]->cod_amount + $shipments[1]->cod_amount)->toBe(930_000);

    ($this->asStaff)();
    foreach ($shipments as $index => $shipment) {
        $this->post("{$this->ship}/{$shipment->id}/book", ['tracking_number' => "T{$index}"])->assertSessionHasNoErrors();
    }
    $this->post("{$this->ship}/bulk-hand-over", ['shipment_ids' => [$shipments[0]->id]])
        ->assertSessionHasNoErrors()->assertSessionHas('success', 'Đã ghi nhận bàn giao 1 vận đơn cho hãng.');
    expect(($this->order)()->fulfillment_status)->toBe('partially_shipped')
        ->and($shipments[1]->fresh()->status->value)->toBe('created')
        ->and((int) DB::table('stock_levels')->sum('reserved'))->toBe(2); // kiện một món đã đi, kiện hai món còn giữ

    $this->post("{$this->ship}/bulk-hand-over", ['shipment_ids' => [$shipments[0]->id]])
        ->assertSessionHasNoErrors()->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'Bỏ qua 1 vận đơn'))
        ->assertSessionHas('bulk_result.skipped', fn (array $skipped): bool => array_column($skipped, 'reason') === ['Vận đơn đang ở trạng thái "Đã bàn giao hãng".']);
    $this->post("{$this->ship}/{$shipments[1]->id}/status", ['status' => 'picked_up']);
    expect(($this->order)()->fulfillment_status)->toBe('shipped')
        ->and((int) DB::table('stock_levels')->sum('reserved'))->toBe(0)
        ->and(($this->level)($this->s, $store)->on_hand)->toEqual(3);
});

it('đặt vận đơn (L31): giữ chỗ rồi gọi hãng ngoài transaction — lần đặt khác trong lúc hãng chưa trả lời bị từ chối, không đặt trùng', function () {
    app(Settings::class)->set('core', 'fulfillment.default_carrier', 'fake_api');
    ($this->place)();
    $shipment = Shipment::query()->withoutGlobalScopes()->sole();
    $concurrent = null;
    FakeApiCarrier::$duringBooking = function () use ($shipment, &$concurrent): void {
        // Lúc hãng đang xử lý: lease đã ghi (đã commit, không giữ khoá dòng) — lần đặt thứ hai bị từ chối ngay.
        expect($shipment->fresh()->booking_lease)->not->toBeNull();
        try {
            app(FulfillmentService::class)->book($shipment->id, null);
        } catch (FulfillmentRejected $exception) {
            $concurrent = $exception->errorCode();
        }
        app(FulfillmentService::class)->bookAutomatically($shipment->id, 1); // job song song: không tính là lỗi
    };

    app(FulfillmentService::class)->book($shipment->id, null);

    expect($concurrent)->toBe('shipment.booking_in_progress')
        ->and(FakeApiCarrier::$booked)->toHaveCount(1)
        ->and($shipment->fresh())->status->value->toBe('created')->booking_lease->toBeNull()->booking_attempts->toBe(0);
});

it('đặt vận đơn (L31): hãng lỗi → trả chỗ ngay; chỗ giữ quá hạn (worker chết giữa chừng) → đặt lại được; huỷ trong lúc gọi hãng → không ghi đè', function () {
    app(Settings::class)->set('core', 'fulfillment.default_carrier', 'fake_api');
    ($this->place)();
    $shipment = Shipment::query()->withoutGlobalScopes()->sole();
    $service = app(FulfillmentService::class);

    FakeApiCarrier::$failBooking = true;
    expect(fn () => $service->book($shipment->id, null))->toThrow(RuntimeException::class, 'Hãng đang bảo trì')
        ->and($shipment->fresh()->booking_lease)->toBeNull();
    FakeApiCarrier::$failBooking = false;

    $shipment->update(['booking_started_at' => now()->subSeconds(30), 'booking_lease' => 'LEASE-CUA-WORKER-KHAC']);
    expect(fn () => $service->book($shipment->id, null))->toThrow(FulfillmentRejected::class);
    $shipment->update(['booking_started_at' => now()->subMinutes(3)]);
    $service->book($shipment->id, null);
    expect($shipment->fresh()->status->value)->toBe('created');

    ($this->place)();
    $second = Shipment::query()->withoutGlobalScopes()->latest('id')->first();
    FakeApiCarrier::$duringBooking = fn () => $service->cancel($second->id, 'khách huỷ qua điện thoại');
    expect(fn () => $service->book($second->id, null))->toThrow(FulfillmentRejected::class)
        ->and($second->fresh())->status->value->toBe('cancelled')->tracking_number->toBeNull()->booking_lease->toBeNull();
});

it('Admin: quyền, mã vận đơn trùng', function () {
    ($this->place)();
    ($this->place)();
    [$first, $second] = Shipment::query()->withoutGlobalScopes()->orderBy('id')->get()->all();

    $this->actingAs(T::staff(['admin.access', 'fulfillment.view']), 'staff');
    $this->get($this->ship)->assertOk();
    $this->post("{$this->ship}/{$first->id}/book", ['tracking_number' => 'X1'])->assertForbidden();

    ($this->asStaff)();
    $this->post("{$this->ship}/{$first->id}/book", ['tracking_number' => 'X1'])->assertSessionHasNoErrors();
    $this->post("{$this->ship}/{$second->id}/book", ['tracking_number' => 'X1'])->assertSessionHasErrors('business');

});

it('vận đơn dùng carrier của phương thức giao khách chọn (dịch vụ = mã phương thức); phí cố định hoặc carrier tắt → mặc định', function () {
    app(Extensions::class)->tag([FakeApiRates::class], ShippingRateProvider::TAG);
    app(Settings::class)->set('core', 'fulfillment.booking', 'on_create');
    $placeWith = function (string $method, int $expected, string $key) {
        $created = $this->postJson("{$this->api}/carts")->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $this->postJson("{$this->api}/carts/{$created->json('data.id')}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
        $this->postJson("{$this->api}/checkout/{$created->json('data.id')}/orders", C::orderPayload(['shipping_method' => $method, 'expected_total' => $expected]), [...$headers, 'Idempotency-Key' => $key])->assertCreated();

        return Shipment::query()->withoutGlobalScopes()->where('order_id', ($this->order)()->id)->sole();
    };

    $viaCarrier = $placeWith('fake_express', 345_000, 'carrier-by-source-1');
    expect($viaCarrier->carrier_code)->toBe('fake_api')->and($viaCarrier->service_code)->toBe('fake_express')
        ->and(FakeApiCarrier::$booked)->not->toBeEmpty();

    $flat = $placeWith('standard', 330_000, 'carrier-by-source-2');
    expect($flat->carrier_code)->toBe('manual')->and($flat->service_code)->toBeNull();

    // Đơn đặt với carrier đã tắt sau đó: không còn carrier đó → mặc định thay vì lỗi.
    DB::table('orders')->where('id', ($this->order)()->id)->update(['shipping_method' => json_encode(['code' => 'x', 'source' => 'hang_da_tat'])]);
    DB::table('shipments')->where('order_id', ($this->order)()->id)->update(['status' => 'cancelled']);
    T::seed(fn () => app(FulfillmentService::class)->createForOrder(($this->order)()->id));
    expect(Shipment::query()->withoutGlobalScopes()->where('order_id', ($this->order)()->id)->where('status', '!=', 'cancelled')->sole()->carrier_code)->toBe('manual');
});

it('sự cố giao hàng: đặt vận đơn lỗi và giao không thành công đưa đơn vào hàng đợi "Sự cố giao hàng"; xử lý xong thì ra', function () {
    app(Settings::class)->set('core', 'fulfillment.default_carrier', 'fake_api');
    FakeApiCarrier::$failBooking = true;
    ($this->place)();
    $shipment = Shipment::query()->withoutGlobalScopes()->sole();
    app(FulfillmentService::class)->bookAutomatically($shipment->id, 1);
    ($this->asStaff)();

    $issueQueue = fn () => $this->get('/admin/orders/orders?stage=issue')->assertOk();
    expect(($this->order)()->delivery_issue)->toBe('booking_failed');
    $issueQueue()->assertInertia(fn (Assert $page) => $page->where('stageCounts.issue', 1)->has('orders', 1)->where('orders.0.delivery_issue', 'booking_failed'));

    // Hãng hoạt động lại, nhân viên đặt lại vận đơn → hết sự cố, đơn về "Chờ đóng gói".
    FakeApiCarrier::$failBooking = false;
    $this->post("{$this->ship}/{$shipment->id}/book", ['tracking_number' => 'TAY1'])->assertSessionHasNoErrors();
    expect(($this->order)()->delivery_issue)->toBeNull();
    $issueQueue()->assertInertia(fn (Assert $page) => $page->where('stageCounts.issue', 0)->where('stageCounts.to_ship', 1));

    foreach (['picked_up', 'failed_attempt'] as $status) {
        $this->post("{$this->ship}/{$shipment->id}/status", ['status' => $status])->assertSessionHasNoErrors();
    }
    expect(($this->order)()->delivery_issue)->toBe('failed_attempt');
    $issueQueue()->assertInertia(fn (Assert $page) => $page->where('stageCounts.issue', 1)->where('orders.0.delivery_issue', 'failed_attempt'));

    // Hãng giao lại thành công → hết sự cố; lịch sử đơn có vết mở và đóng sự cố.
    $this->post("{$this->ship}/{$shipment->id}/status", ['status' => 'delivered'])->assertSessionHasNoErrors();
    expect(($this->order)()->delivery_issue)->toBeNull()
        ->and(DB::table('order_events')->where('type', 'delivery_issue_changed')->orderBy('id')->pluck('to_status')->all())->toBe(['booking_failed', null, 'failed_attempt', null]);
    $issueQueue()->assertInertia(fn (Assert $page) => $page->where('stageCounts.issue', 0));
});

it('hàng đang hoàn về và đã hoàn về đều nằm ở hàng đợi "Sự cố giao hàng" với nhãn riêng', function () {
    ($this->place)();
    $shipment = Shipment::query()->withoutGlobalScopes()->sole();
    ($this->asStaff)();
    $this->post("{$this->ship}/{$shipment->id}/book", ['tracking_number' => 'GHN2'])->assertSessionHasNoErrors();
    foreach (['picked_up', 'returning'] as $status) {
        $this->post("{$this->ship}/{$shipment->id}/status", ['status' => $status])->assertSessionHasNoErrors();
    }
    $failureAt = $shipment->refresh()->delivery_failed_at;
    expect($failureAt)->not->toBeNull();
    $this->get('/admin/orders/orders?stage=issue')->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.delivery_issue', 'returning'));

    $this->travel(1)->day();
    $this->post("{$this->ship}/{$shipment->id}/status", ['status' => 'returned'])->assertSessionHasNoErrors();
    expect($shipment->refresh()->delivery_failed_at?->getTimestamp())->toBe($failureAt->getTimestamp());
    expect(($this->order)()->delivery_issue)->toBeNull();
    $this->get('/admin/orders/orders?stage=issue')->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.delivery_issue', 'returned'));
});

it('hook vani.fulfillment.before_push (EP v3 X2): chặn đẩy lên hãng ở nút, hàng loạt, on_create và nhập mã tay; vận đơn giữ "Chờ đóng gói"', function () {
    app(Settings::class)->set('core', 'fulfillment.default_carrier', 'fake_api');
    app(Settings::class)->set('core', 'fulfillment.booking', 'on_create');
    Hook::onValidate('vani.fulfillment.before_push', fn (mixed $data): array => ['Thiếu khối lượng kiện']);
    ($this->place)();
    $api = Shipment::query()->withoutGlobalScopes()->sole();
    app(Settings::class)->set('core', 'fulfillment.default_carrier', 'manual');
    ($this->place)();
    $manual = Shipment::query()->withoutGlobalScopes()->whereKeyNot($api->id)->sole();
    ($this->asStaff)();

    $this->post("{$this->ship}/{$api->id}/push")->assertSessionHasErrors(['business' => 'Chưa đẩy lên hãng được: Thiếu khối lượng kiện']);
    $this->post("{$this->ship}/bulk-push", ['ids' => [$api->order_id]])->assertSessionHas('success', fn (string $m) => str_contains($m, 'Đã đẩy 0'))->assertSessionHasNoErrors()
        ->assertSessionHas('bulk_result.skipped', fn (array $skipped): bool => array_column($skipped, 'reason') === ['Thiếu khối lượng kiện']);
    $this->post("{$this->ship}/{$manual->id}/book", ['tracking_number' => 'TAY1'])->assertSessionHasErrors('business');

    expect($api->fresh()->status->value)->toBe('pending_booking')->and($manual->fresh()->status->value)->toBe('pending_booking')
        ->and(FakeApiCarrier::$booked)->toBe([]);
});

it('ReturnPickup (EP v3 X3): yêu cầu đã duyệt của đơn giao bằng hãng hỗ trợ → "Gọi hãng lấy hàng trả" → Đang gửi về với mã của hãng', function () {
    app(Settings::class)->set('core', 'fulfillment.default_carrier', 'fake_api');
    app(Settings::class)->set('core', 'fulfillment.booking', 'on_create');
    ($this->place)();
    $order = ($this->order)();
    $shipment = Shipment::query()->withoutGlobalScopes()->sole();
    $this->postJson('/api/shipping/fake_api/webhook', FakeApiCarrier::webhook((string) $shipment->tracking_number, 'delivered', 'E1'))->assertOk();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'returns.view', 'returns.manage']), 'staff');
    $this->post('/admin/returns/returns', ['order_id' => $order->id, 'lines' => [$order->lines()->value('id') => 1], 'reason_code' => 'wrong_size'])->assertRedirect();
    $return = ReturnRequest::query()->sole();
    $this->post("/admin/returns/returns/{$return->id}/transition", ['to' => 'approved', 'lock_version' => $return->lock_version])->assertSessionHasNoErrors();

    $this->get("/admin/returns/returns/{$return->id}")->assertInertia(fn (Assert $page) => $page->where('pickupCarrier', 'Hãng giả'));
    $this->post("/admin/returns/returns/{$return->id}/pickup")->assertSessionHas('success', 'Đã gọi hãng đến lấy hàng trả — mã vận đơn FKR000001.');

    expect($return->fresh()->status->value)->toBe('in_transit')->and($return->fresh()->return_tracking_number)->toBe('FKR000001')
        ->and(FakeApiCarrier::$returnPickups[0]->orderNumber)->toBe($order->number);
    $this->post("/admin/returns/returns/{$return->id}/pickup")->assertSessionHasErrors('business');
});

it('cập nhật trạng thái hàng loạt (G1): vận đơn đã chọn sang "Đã giao" thu COD; vận đơn chưa chuyển được bị bỏ qua', function () {
    ($this->place)();
    ($this->place)();
    ($this->place)();
    [$first, $second, $waiting] = Shipment::query()->withoutGlobalScopes()->orderBy('id')->get()->all();
    ($this->asStaff)();
    foreach ([$first, $second] as $index => $shipment) {
        $this->post("{$this->ship}/{$shipment->id}/book", ['tracking_number' => "GH00{$index}"])->assertSessionHasNoErrors();
        $this->post("{$this->ship}/{$shipment->id}/status", ['status' => 'picked_up'])->assertSessionHasNoErrors();
    }

    $this->post("{$this->ship}/bulk-status", ['status' => 'delivered', 'shipment_ids' => [$first->id, $second->id, $waiting->id]])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Đã chuyển 2 vận đơn sang "Đã giao"; bỏ qua 1 vận đơn không chuyển được.')
        ->assertSessionHas('bulk_result.skipped', [['label' => DB::table('orders')->where('id', $waiting->order_id)->value('number'), 'reason' => 'Vận đơn đang ở trạng thái "Chờ đặt vận đơn".', 'url' => route('admin.orders.orders.show', $waiting->order_id)]]);

    expect($first->fresh()->status->value)->toBe('delivered')
        ->and($second->fresh()->status->value)->toBe('delivered')
        ->and($waiting->fresh()->status->value)->toBe('pending_booking')
        ->and(Order::query()->withoutGlobalScopes()->whereKey([$first->order_id, $second->order_id])->pluck('payment_status')->all())->toBe(['cod_collected', 'cod_collected'])
        ->and(DB::table('shipment_events')->where('shipment_id', $first->id)->where('status', 'delivered')->value('source'))->toBe('staff');
});

it('cập nhật trạng thái hàng loạt theo mã vận đơn dán từ hãng: hoàn về nhập lại kho, mã không tìm thấy được báo lại', function () {
    ($this->place)();
    ($this->place)();
    $shipments = Shipment::query()->withoutGlobalScopes()->orderBy('id')->get();
    ($this->asStaff)();
    foreach ($shipments as $index => $shipment) {
        $this->post("{$this->ship}/{$shipment->id}/book", ['tracking_number' => "GH10{$index}"])->assertSessionHasNoErrors();
        $this->post("{$this->ship}/{$shipment->id}/status", ['status' => 'picked_up'])->assertSessionHasNoErrors();
    }
    expect(($this->level)($this->s)->on_hand)->toEqual(8);

    $this->post("{$this->ship}/bulk-status", ['status' => 'returned', 'tracking' => "GH100, KHONG-CO\nGH101", 'note' => 'Hãng báo hoàn'])
        ->assertSessionHas('success', 'Đã chuyển 2 vận đơn sang "Đã hoàn về"; bỏ qua 0 vận đơn không chuyển được.')
        ->assertSessionHasErrors(['tracking' => 'Không tìm thấy 1 mã vận đơn (hoặc mã trùng ở nhiều hãng): KHONG-CO']);

    expect($shipments->map(fn (Shipment $shipment): string => $shipment->fresh()->status->value)->all())->toBe(['returned', 'returned'])
        ->and(($this->level)($this->s)->on_hand)->toEqual(10)
        ->and(DB::table('shipment_events')->where('shipment_id', $shipments[0]->id)->where('status', 'returned')->value('description'))->toBe('Hãng báo hoàn');
});

it('vận hành tay COD (go-live SME kịch bản 1): xuất file gửi hãng → nhập mã bằng file → bàn giao → "Đã giao" theo mã dán → bảng kê COD → hoàn tất, sổ tồn khớp', function () {
    ($this->place)();
    ($this->place)();
    [$matched, $short] = Order::query()->withoutGlobalScopes()->orderBy('id')->get()->all();
    $this->actingAs(T::staff(['admin.access', 'fulfillment.view', 'fulfillment.manage', 'orders.view', 'payments.confirm']), 'staff');

    $export = SimpleXlsx::read($this->get("{$this->ship}/export?".http_build_query(['ids' => [$matched->id, $short->id]]))->assertOk()->getFile()->getPathname());
    foreach (array_keys($export) as $row) {
        if ($row > 0) {
            [$export[$row][11], $export[$row][12]] = ['Viettel Post', $export[$row][0] === $matched->number ? 'VTP900' : 'VTP901'];
        }
    }
    $filled = tempnam(sys_get_temp_dir(), 'vani-test-').'.xlsx';
    SimpleXlsx::write($filled, $export);
    $tracking = $this->post("{$this->ship}/import-tracking", ['file' => new UploadedFile($filled, 'gui-hang.xlsx', null, null, true)])->assertOk()->viewData('page')['props'];
    $this->post($tracking['urls']['apply'])->assertSessionHas('success', 'Đã ghi 2 mã vận đơn.');

    $shipments = Shipment::query()->withoutGlobalScopes()->orderBy('id')->get();
    $this->post("{$this->ship}/bulk-hand-over", ['shipment_ids' => $shipments->modelKeys()])->assertSessionHasNoErrors();
    expect(($this->level)($this->s))->reserved->toEqual(0)->on_hand->toEqual(8);

    $this->post("{$this->ship}/bulk-status", ['status' => 'delivered', 'tracking' => "VTP900\nVTP901"])
        ->assertSessionHas('success', 'Đã chuyển 2 vận đơn sang "Đã giao"; bỏ qua 0 vận đơn không chuyển được.');

    $statement = UploadedFile::fake()->createWithContent('bang-ke.csv', "Mã vận đơn;Tiền thu hộ;Phí\nVTP900;330.000;22.000\nVTP901;300.000;22.000\n");
    $preview = $this->post('/admin/fulfillment/cod-statements/preview', ['file' => $statement])->viewData('page')['props'];
    $this->post($preview['urls']['apply'])->assertSessionHas('success');

    expect(DB::table('reconciliation_entries')->orderBy('reference')->pluck('status', 'reference')->all())->toBe(['VTP900' => 'matched', 'VTP901' => 'mismatch']);

    $this->travel(8)->days();
    $this->artisan('vani:orders:complete-delivered')->assertSuccessful();
    expect(Order::query()->withoutGlobalScopes()->orderBy('id')->pluck('order_status')->map->value->all())->toBe(['completed', 'completed']);
    $this->artisan('vani:inventory:verify')->expectsOutputToContain('0 dòng sửa reserved')->assertSuccessful();
});

it('cập nhật trạng thái hàng loạt: chỉ nhận trạng thái cho phép, một nguồn vận đơn và ít nhất một mã hợp lệ', function () {
    ($this->asStaff)();

    $this->post("{$this->ship}/bulk-status", ['status' => 'picked_up', 'shipment_ids' => [1]])->assertSessionHasErrors('status');
    $this->post("{$this->ship}/bulk-status", ['status' => 'delivered', 'shipment_ids' => [1], 'tracking' => 'GH1'])->assertSessionHasErrors('shipment_ids');
    $this->post("{$this->ship}/bulk-status", ['status' => 'delivered', 'tracking' => '  ,, ##'])
        ->assertSessionHasErrors(['tracking' => 'Dán từ 1 đến 200 mã vận đơn, mỗi mã một dòng hoặc cách nhau bằng dấu phẩy.']);
});

it('cập nhật trạng thái hàng loạt cần quyền quản lý vận đơn', function () {
    ($this->place)();
    $shipment = Shipment::query()->withoutGlobalScopes()->sole();
    $this->actingAs(T::staff(['admin.access', 'fulfillment.view']), 'staff');

    $this->post("{$this->ship}/bulk-status", ['status' => 'delivered', 'shipment_ids' => [$shipment->id]])->assertForbidden();
    expect($shipment->fresh()->status->value)->toBe('pending_booking');
});

it('ShipmentReader::statusChangesBetween: đúng các lần Core đổi trạng thái, bỏ tin trễ của hãng, đọc theo lô và khoảng thời gian', function () {
    $this->freezeSecond();
    $start = now()->toImmutable();
    ($this->place)();
    $shipment = Shipment::query()->sole();
    $changed = [];
    Event::listen(ShipmentStatusChanged::class, function (ShipmentStatusChanged $event) use (&$changed): void {
        $changed[] = [$event->shipmentId, $event->orderId, $event->from, $event->to];
    });
    $service = app(FulfillmentService::class);
    $service->book($shipment->id, 'T1');
    // Hãng báo giờ cũ hơn: mốc trả về là giờ Core ghi nhận.
    foreach (['picked_up', 'out_for_delivery', 'in_transit', 'failed_attempt', 'out_for_delivery', 'delivered', 'returning'] as $i => $status) {
        $this->travel(1)->minutes();
        $service->updateStatus($shipment->id, ShipmentStatus::from($status), "E{$i}", 'webhook', occurredAt: $start->subDay());
    }
    $end = now()->addMinute();
    $reader = app(ShipmentReader::class);

    $all = $reader->statusChangesBetween($start, $end);
    expect(array_map(fn (array $row): array => [$row['shipment_id'], $row['order_id'], $row['from'], $row['to']], $all))->toBe($changed)
        ->and(array_column($all, 'to'))->toBe(['created', 'picked_up', 'out_for_delivery', 'failed_attempt', 'out_for_delivery', 'delivered'])
        ->and(Carbon::parse($all[1]['at'])->equalTo($start->addMinute()))->toBeTrue();

    // Lô chỉ có tin bị bỏ qua không làm dừng sớm.
    [$paged, $afterId] = [[], 0];
    while (($page = $reader->statusChangesBetween($start, $end, $afterId, 1)) !== []) {
        $paged = [...$paged, ...$page];
        $afterId = $page[0]['event_id'];
    }
    expect($paged)->toBe($all)
        ->and(array_column($reader->statusChangesBetween($start->addMinutes(2), $start->addMinutes(5)), 'to'))->toBe(['out_for_delivery', 'failed_attempt']);
});

it('huỷ một kiện của đơn đã tách: đơn chưa giao đủ, chỉ trừ tồn kiện đã đi; tạo lại vận đơn phần thiếu rồi mới hoàn tất', function (bool $cancelFirst) {
    ($this->place)([[$this->s, 1], [$this->m, 1]], 530_000);
    $order = ($this->order)();
    $service = app(FulfillmentService::class);
    $first = Shipment::query()->sole();
    $second = $service->split($first->id, [$order->lines()->where('variant_id', $this->m->id)->value('id') => 1]);
    $move = fn (int $id, ShipmentStatus $to) => T::seed(fn () => $service->updateStatus($id, $to, "t:{$id}:{$to->value}", 'staff'));
    $cancel = fn () => T::seed(fn () => $service->cancel($second, 'đóng gói lại'));
    T::seed(fn () => $service->book($first->id, 'KIEN-1'));

    if ($cancelFirst) {
        $cancel();
    }
    $move($first->id, ShipmentStatus::PickedUp);
    if (! $cancelFirst) {
        $cancel();
    }
    expect(($this->level)($this->s))->on_hand->toEqual(9)->reserved->toEqual(0)
        ->and(($this->level)($this->m))->on_hand->toEqual(10)->reserved->toEqual(1);

    $move($first->id, ShipmentStatus::Delivered);
    $this->travel(8)->days();
    $this->artisan('vani:orders:complete-delivered')->assertSuccessful();
    expect(($this->order)())->fulfillment_status->toBe('partially_shipped')->payment_status->toBe('cod_pending')
        ->and(($this->order)()->order_status->value)->toBe('processing');

    ($this->asStaff)();
    $this->get("/admin/orders/orders/{$order->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('panels', fn (mixed $panels): bool => str_contains((string) json_encode($panels, JSON_UNESCAPED_UNICODE), 'Tạo vận đơn cho phần còn thiếu')));
    $this->post($this->ship, ['order_id' => $order->id])->assertSessionHasNoErrors();
    $again = Shipment::query()->with('lines')->latest('id')->first();
    expect($again->cod_amount)->toBe(200_000)
        ->and($again->lines->pluck('quantity', 'variant_id')->all())->toBe([$this->m->id => 1]);
    $this->post($this->ship, ['order_id' => $order->id])->assertSessionHasErrors('business'); // đã đủ vận đơn

    T::seed(fn () => $service->book($again->id, 'KIEN-2'));
    $move($again->id, ShipmentStatus::PickedUp);
    $move($again->id, ShipmentStatus::Delivered);
    expect(($this->order)())->fulfillment_status->toBe('delivered')->payment_status->toBe('cod_collected')
        ->and(($this->level)($this->m))->on_hand->toEqual(9)->reserved->toEqual(0);
})->with(['huỷ trước khi kiện kia đi' => [true], 'huỷ sau khi kiện kia đi' => [false]]);

it('kiện còn lại hoàn về sau khi một kiện đã huỷ: huỷ đơn được và tồn về đúng số ban đầu', function () {
    ($this->place)([[$this->s, 1], [$this->m, 1]], 530_000);
    $order = ($this->order)();
    $service = app(FulfillmentService::class);
    $first = Shipment::query()->sole();
    T::seed(function () use ($service, $first, $order): void {
        $second = $service->split($first->id, [$order->lines()->where('variant_id', $this->m->id)->value('id') => 1]);
        $service->cancel($second, 'x');
        $service->book($first->id, 'KIEN-1');
        foreach ([ShipmentStatus::PickedUp, ShipmentStatus::Returned] as $to) {
            $service->updateStatus($first->id, $to, "t:{$to->value}", 'staff');
        }
        app(OrderCommands::class)->cancel($order->id, 'khách không nhận', 'staff');
    });

    expect(($this->order)()->order_status->value)->toBe('cancelled')
        ->and(($this->level)($this->s))->on_hand->toEqual(10)->reserved->toEqual(0)
        ->and(($this->level)($this->m))->on_hand->toEqual(10)->reserved->toEqual(0);
});

it('cùng SKU chia hai kiện: huỷ một kiện rồi tạo lại đúng số còn thiếu, không lấy hàng giữ của kiện còn trong kho', function () {
    ($this->place)([[$this->s, 3]], 930_000);
    $order = ($this->order)();
    $service = app(FulfillmentService::class);
    $first = Shipment::query()->sole();
    $second = $service->split($first->id, [$order->lines()->value('id') => 1]);
    T::seed(fn () => $service->cancel($second, 'x'));
    $ids = T::seed(fn () => $service->createForOrder($order->id));

    expect(Shipment::query()->with('lines')->findOrFail($ids[0]))->cod_amount->toBe(300_000)
        ->and(Shipment::query()->with('lines')->findOrFail($ids[0])->lines->sum('quantity'))->toBe(1)
        ->and(($this->order)()->fulfillment_status)->toBe('allocated');
});

/** Đơn hai kiện: kiện đầu giữ dòng S (và phí giao), kiện sau giữ dòng M; một kiện giao xong, kiện kia hoàn về. */
function deliverOneReturnOther(mixed $test, bool $firstDelivered): Order
{
    ($test->place)([[$test->s, 1], [$test->m, 1]], 530_000);
    $order = ($test->order)();
    $service = app(FulfillmentService::class);
    $first = Shipment::query()->where('order_id', $order->id)->sole();
    T::seed(function () use ($service, $first, $order, $test, $firstDelivered): void {
        $second = $service->split($first->id, [$order->lines()->where('variant_id', $test->m->id)->value('id') => 1]);
        foreach ([[$first->id, $firstDelivered], [$second, ! $firstDelivered]] as [$id, $delivered]) {
            $service->book($id, "KIEN-{$id}");
            $service->updateStatus($id, ShipmentStatus::PickedUp, "t:{$id}:picked", 'staff');
            $service->updateStatus($id, $delivered ? ShipmentStatus::Delivered : ShipmentStatus::Returned, "t:{$id}:end", 'staff');
        }
    });

    return ($test->order)();
}

it('một kiện giao, một kiện hoàn về: vào hàng đợi sự cố; chốt theo phần đã giao thì COD đủ và đơn hoàn tất', function (bool $firstDelivered, int $total) {
    $order = deliverOneReturnOther($this, $firstDelivered);
    expect($order)->fulfillment_status->toBe('partially_shipped')->delivery_issue->toBe('returned')->payment_status->toBe('cod_pending');

    $settle = fn () => $this->post("{$this->ship}/settle-returned", ['order_id' => $order->id, 'reason' => 'Khách từ chối nhận']);
    $this->actingAs(T::staff(['admin.access', 'fulfillment.view', 'fulfillment.manage', 'orders.view']), 'staff');
    $settle()->assertForbidden();

    ($this->asStaff)();
    $this->get("/admin/orders/orders/{$order->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('panels', fn (mixed $panels): bool => str_contains((string) json_encode($panels, JSON_UNESCAPED_UNICODE), 'Chốt đơn theo phần đã giao')));
    $settle()->assertSessionHasNoErrors();
    $settle()->assertSessionHasErrors('business'); // đã chốt

    $order = ($this->order)();
    $payment = DB::table('payments')->where('order_id', $order->id)->sole();
    expect($order)->fulfillment_status->toBe('delivered')->delivery_issue->toBeNull()->payment_status->toBe('cod_collected')->total_amount->toBe($total)
        ->and($order->subtotal_amount - $order->discount_amount + $order->shipping_amount)->toBe($total)
        ->and((int) $payment->amount)->toBe($total)->and($payment->status)->toBe('paid')
        ->and(DB::table('refunds')->count())->toBe(0)
        ->and(($this->level)($this->s))->on_hand->toEqual($firstDelivered ? 9 : 10)->reserved->toEqual(0)
        ->and(($this->level)($this->m))->on_hand->toEqual($firstDelivered ? 10 : 9)->reserved->toEqual(0);

    $this->travel(8)->days();
    $this->artisan('vani:orders:complete-delivered')->assertSuccessful();
    expect(($this->order)()->order_status->value)->toBe('completed');
})->with([
    'kiện đầu giao: 300.000 + phí giao 30.000' => [true, 330_000],
    'kiện đầu hoàn về: chỉ còn 200.000 đã thu, bỏ phí giao' => [false, 200_000],
]);

it('chốt theo phần đã giao khi tiền thu hộ dồn ở kiện đã giao: phần thu thừa được lập khoản hoàn', function () {
    ($this->place)([[$this->s, 1], [$this->m, 1]], 530_000);
    $order = ($this->order)();
    $service = app(FulfillmentService::class);
    $first = Shipment::query()->sole();
    T::seed(function () use ($service, $first, $order): void {
        $second = $service->split($first->id, [$order->lines()->where('variant_id', $this->m->id)->value('id') => 1]);
        // Như đơn giữ hàng ở nhiều kho: phần lớn tiền thu hộ ở kiện đầu.
        Shipment::query()->whereKey($first->id)->update(['cod_amount' => 430_000]);
        Shipment::query()->whereKey($second)->update(['cod_amount' => 100_000]);
        foreach ([[$first->id, ShipmentStatus::Delivered], [$second, ShipmentStatus::Returned]] as [$id, $end]) {
            $service->book($id, "KIEN-{$id}");
            $service->updateStatus($id, ShipmentStatus::PickedUp, "t:{$id}:picked", 'staff');
            $service->updateStatus($id, $end, "t:{$id}:end", 'staff');
        }
        $service->settleReturned($order->id, 'Khách từ chối nhận');
    });

    // Thu 430.000, phần đã giao trị giá 330.000 → hoàn 100.000.
    expect(($this->order)())->total_amount->toBe(330_000)->fulfillment_status->toBe('delivered')
        ->and((int) DB::table('payments')->value('amount'))->toBe(430_000)
        ->and((int) DB::table('refunds')->sole()->amount)->toBe(100_000);
});

it('chưa chốt được khi còn kiện đang đi hoặc cả đơn hoàn về', function () {
    ($this->place)([[$this->s, 1], [$this->m, 1]], 530_000);
    $order = ($this->order)();
    $service = app(FulfillmentService::class);
    $first = Shipment::query()->sole();
    $second = $service->split($first->id, [$order->lines()->where('variant_id', $this->m->id)->value('id') => 1]);
    T::seed(function () use ($service, $first, $second): void {
        foreach ([$first->id, $second] as $id) {
            $service->book($id, "KIEN-{$id}");
            $service->updateStatus($id, ShipmentStatus::PickedUp, "t:{$id}:picked", 'staff');
        }
        $service->updateStatus($first->id, ShipmentStatus::Returned, 't:first', 'staff');
    });
    expect(fn () => T::seed(fn () => $service->settleReturned($order->id, 'x')))->toThrow(FulfillmentRejected::class);

    T::seed(fn () => $service->updateStatus($second, ShipmentStatus::Returned, 't:second', 'staff'));
    expect(fn () => T::seed(fn () => $service->settleReturned($order->id, 'x')))->toThrow(FulfillmentRejected::class)
        ->and(($this->order)())->fulfillment_status->toBe('returned_to_sender')->total_amount->toBe(530_000);
});
