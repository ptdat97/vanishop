<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Events\ShipmentStatusChanged;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderTransitions;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Payment\Application\AuthorizationCommands;
use Modules\Payment\Application\GatewayRegistry;
use Modules\Payment\Domain\AuthorizationAction;
use Modules\Payment\Events\PaymentAuthorized;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Tests\Feature\Fixtures\FakeCardGateway;
use Modules\Payment\Tests\Feature\Fixtures\FakeOnlineGateway;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;

/*
| Lệnh thu/huỷ khoản giữ tiền không mất khi tiến trình chết hoặc cổng sập (P1-8, R40): lệnh huỷ ghi cùng transaction với việc
| quyết định huỷ, lệnh thu ghi trước khi gọi cổng; `vani:payment:authorizations` gửi lại. Cổng từ chối → "Đối soát lệch".
*/

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    app(Extensions::class)->tag([FakeCardGateway::class], GatewayRegistry::TAG);
    FakeCardGateway::reset();
    ['s' => $variant] = C::store();

    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $variant->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("/api/storefront/v1/checkout/{$created->json('data.id')}/orders", C::orderPayload(['payment_method' => 'fake_card', 'expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'card-order-1'])->assertCreated();
    $this->payment = Payment::query()->sole();

    $this->authorize = fn (?Payment $payment = null, string $transaction = 'AUTH-1') => $this->postJson('/api/payments/fake_card/callback', FakeOnlineGateway::callbackPayload(($payment ?? $this->payment)->public_id, $transaction, 'authorized', 330_000));
    $this->system = fn (Closure $callback) => app(CurrentContext::class)->runAs(ContextScope::system('test'), $callback);
    $this->cancel = fn () => ($this->system)(fn () => app(OrderTransitions::class)->transition((int) $this->payment->order_id, OrderStatus::Cancelled, 'customer_request', 'customer'));
    $this->shipOut = fn () => ($this->system)(function (): void {
        $shipment = Shipment::query()->sole();
        app(FulfillmentService::class)->book($shipment->id, 'TRK-1');
        app(FulfillmentService::class)->updateStatus($shipment->id, ShipmentStatus::PickedUp, 'pick-1', 'staff');
    });
    $this->sweep = function (int $minutes = 0): void {
        $this->travel($minutes)->minutes();
        $this->artisan('vani:payment:authorizations')->assertSuccessful();
    };
    $this->commands = fn (): array => DB::table('payment_authorization_commands')->orderBy('id')->get(['action', 'status'])->map(fn (mixed $row): string => "{$row->action}:{$row->status}")->all();
    $this->mismatches = fn (): array => DB::table('reconciliation_entries')->where('reference', 'like', 'authorization:%')->get(['status', 'expected', 'actual'])->map(fn (mixed $row): array => (array) $row)->all();
});

it('khoản giữ tiền trùng, tiến trình chết ngay sau commit → lệnh huỷ còn nguyên, lệnh quét huỷ đúng một lần', function () {
    // Đơn đã có lượt thu khác.
    $this->payment->replicate()->fill(['public_id' => (string) str()->ulid(), 'status' => 'paid', 'paid_at' => now()])->save();
    // Listener sau commit đăng ký trước lệnh gọi cổng ném lỗi: mọi việc sau nó không chạy, như tiến trình chết.
    Event::listen(PaymentAuthorized::class, static function (): never {
        throw new RuntimeException('tiến trình chết sau commit');
    });

    ($this->authorize)()->assertStatus(500);
    expect(($this->commands)())->toBe(['void:pending'])
        ->and(FakeCardGateway::$voids)->toBe([]);

    ($this->sweep)(); // Còn trong thời gian chờ lần gọi đầu.
    expect(FakeCardGateway::$voids)->toBe([]);

    ($this->sweep)(11);
    ($this->sweep)(11);
    expect(FakeCardGateway::$voids)->toHaveCount(1)
        ->and(($this->commands)())->toBe(['void:done'])
        ->and($this->payment->fresh()->status->value)->toBe('cancelled')
        ->and(DB::table('payment_transactions')->where('type', 'void')->count())->toBe(1);
});

it('đơn huỷ khi cổng sập → huỷ đơn vẫn thành công; cổng sống lại thì huỷ giữ tiền', function () {
    ($this->authorize)()->assertOk();
    FakeCardGateway::$down = true;

    ($this->cancel)();
    expect(Order::query()->sole()->order_status->value)->toBe('cancelled')
        ->and(($this->commands)())->toBe(['void:pending'])
        ->and($this->payment->fresh()->status->value)->toBe('authorized');

    FakeCardGateway::$down = false;
    ($this->sweep)(11);
    expect($this->payment->fresh()->status->value)->toBe('cancelled')
        ->and(($this->commands)())->toBe(['void:done'])
        ->and(($this->mismatches)())->toBe([]);
});

it('cổng sập mãi → dừng sau 5 lần thử, vào "Đối soát lệch" một dòng', function () {
    ($this->authorize)()->assertOk();
    FakeCardGateway::$down = true;
    ($this->cancel)();

    foreach (range(1, 7) as $_) {
        ($this->sweep)(1000);
    }

    expect(DB::table('payment_authorization_commands')->sole())->status->toBe('failed')->attempts->toEqual(5)->last_error->toBe('Cổng không phản hồi')
        ->and(($this->mismatches)())->toBe([['status' => 'mismatch', 'expected' => 0, 'actual' => 330_000]]);
});

it('cổng từ chối huỷ giữ tiền → vào "Đối soát lệch" ngay, không gửi lại', function () {
    ($this->authorize)()->assertOk();
    FakeCardGateway::$failVoid = true;

    ($this->cancel)();
    FakeCardGateway::$failVoid = false;
    ($this->sweep)(1000);

    expect(($this->commands)())->toBe(['void:failed'])
        ->and(FakeCardGateway::$voids)->toBe([])
        ->and(($this->mismatches)())->toBe([['status' => 'mismatch', 'expected' => 0, 'actual' => 330_000]]);
});

it('sự kiện vận đơn rời kho bị mất → lệnh quét thu khoản giữ tiền một lần', function () {
    ($this->authorize)()->assertOk();
    ($this->sweep)(11);
    expect($this->payment->fresh()->status->value)->toBe('authorized'); // hàng chưa rời kho

    Event::forget(ShipmentStatusChanged::class);
    ($this->shipOut)();
    expect($this->payment->fresh()->status->value)->toBe('authorized');

    ($this->sweep)();
    ($this->sweep)(11);
    expect($this->payment->fresh()->status->value)->toBe('paid')
        ->and(Order::query()->sole()->payment_status)->toBe('paid')
        ->and(FakeCardGateway::$captures)->toHaveCount(1)
        ->and(($this->commands)())->toBe(['capture:done']);
});

it('chế độ nhân viên bấm thu: lệnh quét không tự thu', function () {
    app(Settings::class)->set('core', 'payment.capture_on', 'manual');
    ($this->authorize)()->assertOk();
    ($this->shipOut)();

    ($this->sweep)(1000);

    expect($this->payment->fresh()->status->value)->toBe('authorized')
        ->and(($this->commands)())->toBe([]);
});

it('cổng sập khi vận đơn rời kho → giao hàng vẫn ghi nhận; cổng sống lại thì thu', function () {
    ($this->authorize)()->assertOk();
    FakeCardGateway::$down = true;
    ($this->shipOut)();
    expect(Shipment::query()->sole()->status)->toBe(ShipmentStatus::PickedUp)
        ->and(($this->commands)())->toBe(['capture:pending']);

    FakeCardGateway::$down = false;
    ($this->sweep)(11);
    expect($this->payment->fresh()->status->value)->toBe('paid')
        ->and(($this->commands)())->toBe(['capture:done']);
});

it('cổng từ chối thu → "Đối soát lệch", không tự thu lại; nhân viên bấm thu thành công thì dòng lệch tự khép', function () {
    ($this->authorize)()->assertOk();
    FakeCardGateway::$failCapture = true;
    ($this->shipOut)();
    FakeCardGateway::$failCapture = false;
    ($this->sweep)(1000);
    expect($this->payment->fresh()->status->value)->toBe('authorized')
        ->and(($this->mismatches)())->toBe([['status' => 'mismatch', 'expected' => 330_000, 'actual' => 0]]);

    $this->actingAs(T::staff(['admin.access', 'payments.view', 'payments.confirm']), 'staff');
    $this->post("/admin/payment/payments/{$this->payment->id}/capture")->assertSessionHasNoErrors();

    expect($this->payment->fresh()->status->value)->toBe('paid')
        ->and(($this->commands)())->toBe(['capture:done'])
        ->and(($this->mismatches)())->toBe([['status' => 'matched', 'expected' => 330_000, 'actual' => 330_000]]);
});

it('đơn bị huỷ khi lệnh thu còn dở → không thu, chỉ huỷ giữ tiền', function () {
    ($this->authorize)()->assertOk();
    FakeCardGateway::$down = true;
    $this->actingAs(T::staff(['admin.access', 'payments.view', 'payments.confirm']), 'staff');
    $this->post("/admin/payment/payments/{$this->payment->id}/capture")->assertStatus(500);
    ($this->cancel)();

    FakeCardGateway::$down = false;
    ($this->sweep)(11);

    expect(($this->commands)())->toBe(['capture:done', 'void:done'])
        ->and(FakeCardGateway::$captures)->toBe([])
        ->and($this->payment->fresh()->status->value)->toBe('cancelled')
        ->and(DB::table('refunds')->count())->toBe(0);
});

it('hai nơi cùng thu: lần sau bị cổng từ chối vì đã thu → không báo lệch', function () {
    ($this->authorize)()->assertOk();
    $commands = app(AuthorizationCommands::class);
    $slower = $commands->request($this->payment, AuthorizationAction::Capture, 'staff');
    ($this->shipOut)();

    $commands->fail($slower, $this->payment, 'Giao dịch đã thu');

    expect($this->payment->fresh()->status->value)->toBe('paid')
        ->and(($this->commands)())->toBe(['capture:done'])
        ->and(($this->mismatches)())->toBe([]);
});

it('giao dịch khép lệnh bị rollback rồi chạy lại (deadlock) → lệnh vẫn được ghi là xong', function () {
    $commands = app(AuthorizationCommands::class);
    $command = $commands->request($this->payment, AuthorizationAction::Capture, 'test');
    $close = fn (bool $deadlock) => DB::transaction(function () use ($commands, $command, $deadlock): void {
        $commands->complete($command, $this->payment);
        throw_if($deadlock, new RuntimeException('deadlock'));
    });

    expect(fn () => $close(true))->toThrow(RuntimeException::class)
        ->and(($this->commands)())->toBe(['capture:pending']);
    $close(false);
    expect(($this->commands)())->toBe(['capture:done']);
});
