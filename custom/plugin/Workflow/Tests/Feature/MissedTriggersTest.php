<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as Catalog;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Events\CustomerRegistered;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Events\ShipmentStatusChanged;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Contracts\OrderTransitions;
use Modules\Ordering\Events\OrderPlaced;
use Modules\Payment\Events\PaymentCaptured;
use Modules\Returns\Contracts\Returns;
use Modules\Returns\Contracts\ReturnStatistics;
use Modules\Returns\Events\ReturnRequested;
use Modules\Returns\Events\ReturnResolved;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Plugin\Workflow\Application\RuleService;
use Plugin\Workflow\Console\CatchUpCommand;
use Plugin\Workflow\Persistence\WorkflowRule;
use Plugin\Workflow\Persistence\WorkflowRun;
use Plugin\Workflow\Tests\Feature\WorkflowTestHelpers as W;
use Plugin\Workflow\WorkflowServiceProvider;

require_once dirname(__DIR__, 5).'/modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once dirname(__DIR__, 5).'/modules/Customer/Tests/Feature/CustomerTestHelpers.php';

/*
 * vani:workflow:catch-up (R40, L128): việc đã xảy ra nhưng event không tới được plugin.
 */
beforeEach(function () {
    Catalog::seed(function () {
        app(PluginManager::class)->install(WorkflowServiceProvider::ID);
        app(PluginManager::class)->enable(WorkflowServiceProvider::ID);
    });
    app()->register(WorkflowServiceProvider::class);
    app(PluginActivation::class)->flush();
    app(Kernel::class)->registerCommand(app(CatchUpCommand::class));
    H::fakeOtp();
    ['s' => $this->s] = C::store(stock: 50);
    $this->freezeSecond();
    $this->promotion = C::promotion(['name' => 'Chào mừng 50k', 'requires_voucher' => true, 'action_type' => 'amount_off', 'action_config' => ['amount' => 50_000]]);
    $this->welcome = fn (): WorkflowRule => W::rule('customer_registered', [['type' => 'issue_voucher', 'config' => ['promotion_id' => $this->promotion->id, 'prefix' => 'WELCOME', 'valid_days' => 30]]], runLimit: WorkflowRule::PER_CUSTOMER);
    $this->note = fn (string $trigger, string $limit = WorkflowRule::PER_SUBJECT, array $conditions = []): WorkflowRule => W::rule($trigger, [['type' => 'order_note', 'config' => ['note' => $trigger]]], $conditions, $limit);
    $this->register = function (string $phone) {
        $customer = H::account($phone);
        $customer->update(['registered_at' => now()]);

        return $customer;
    };
    $this->voucherOwners = fn (): array => DB::table('vouchers')->where('promotion_id', $this->promotion->id)->orderBy('id')->pluck('customer_id')->map(fn (mixed $id): int => (int) $id)->all();
    $this->catchUp = fn (int $runs) => $this->artisan('vani:workflow:catch-up')->expectsOutput("Đã tạo {$runs} lượt bù.")->assertSuccessful();
});

it('mất sự kiện đăng ký: khách nhận đúng một mã chào mừng, chạy lại hay sự kiện tới muộn không phát thêm', function () {
    ($this->welcome)();
    $this->travel(1)->minutes();
    $received = ($this->register)('0912345001');
    event(new CustomerRegistered($received->id, $received->public_id, false));
    $missed = ($this->register)('0912345002');
    ($this->catchUp)(0); // chưa qua thời gian chờ listener

    $this->travel(11)->minutes();
    ($this->catchUp)(1);
    ($this->catchUp)(0);
    event(new CustomerRegistered($missed->id, $missed->public_id, false));

    expect(($this->voucherOwners)())->toBe([$received->id, $missed->id]);
});

it('không bù việc xảy ra trước khi bật hoặc sửa luật, hay đã quá 24 giờ', function () {
    $rule = ($this->welcome)();
    $this->travel(1)->minutes();
    ($this->register)('0912345001');
    $this->travel(1)->minutes();
    app(RuleService::class)->setActive($rule, false);
    ($this->register)('0912345002');
    app(RuleService::class)->setActive($rule->refresh(), true);
    $this->travel(11)->minutes();
    ($this->catchUp)(0);

    ($this->register)('0912345003');
    $this->travel(25)->hours();
    ($this->catchUp)(0);

    expect(($this->voucherOwners)())->toBe([]);
});

it('mất sự kiện của đơn: bù đặt hàng, xác nhận, giao, hoàn tất, huỷ; giữ lý do huỷ cho điều kiện', function () {
    $rules = array_map(fn (string $trigger): WorkflowRule => ($this->note)($trigger), ['order_placed', 'order_confirmed', 'order_delivered', 'order_completed']);
    $cancelled = ($this->note)('order_cancelled', conditions: [['type' => 'cancel_reason_in', 'value' => ['đổi ý']]]);
    $this->travel(1)->minutes();
    Event::fakeFor(function () use (&$done, &$dropped): void {
        $done = W::placeOrder($this, $this->s->id, '0912345101');
        $dropped = W::placeOrder($this, $this->s->id, '0912345102');
        $transitions = app(OrderTransitions::class);
        foreach ([OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Completed] as $status) {
            $transitions->transition($done->id, $status, 'test', 'test');
        }
        $transitions->setFulfillmentStatus($done->id, 'delivered', 'test', 'test');
        $transitions->transition($dropped->id, OrderStatus::Cancelled, 'khách đổi ý', 'test');
    });
    $this->travel(11)->minutes();

    ($this->catchUp)(6); // 4 mốc của đơn hoàn tất, đặt + huỷ của đơn đã huỷ
    ($this->catchUp)(0);

    $status = fn (WorkflowRule $rule, int $orderId) => WorkflowRun::query()->where('rule_id', $rule->id)->where('order_id', $orderId)->sole()->status;
    expect(array_map(fn (WorkflowRule $rule) => $status($rule, $done->id), $rules))->toBe(array_fill(0, 4, WorkflowRun::DONE))
        ->and($status($cancelled, $dropped->id))->toBe(WorkflowRun::DONE)
        ->and($status($rules[0], $dropped->id))->toBe(WorkflowRun::SKIPPED); // đơn đã huỷ thì không ghi chú "đặt hàng"
});

it('lượt đã bỏ qua vì chưa khớp điều kiện không được tạo lại, kể cả khi nay đã khớp', function () {
    $rule = ($this->note)('order_placed', WorkflowRule::PER_CUSTOMER, [['type' => 'order_total_gte', 'value' => 500_000]]);
    $this->travel(1)->minutes();
    $order = W::placeOrder($this, $this->s->id, '0912345101');
    expect(WorkflowRun::query()->where('rule_id', $rule->id)->sole()->status)->toBe(WorkflowRun::SKIPPED);
    DB::table('orders')->where('id', $order->id)->update(['total_amount' => 900_000]);
    $this->travel(11)->minutes();

    ($this->catchUp)(0);
});

it('luật "mỗi lần xảy ra" không được bù; luật mỗi khách một lần không chạy thêm cho đơn thứ hai', function () {
    ($this->note)('order_placed', WorkflowRule::PER_EVENT);
    $once = ($this->note)('order_placed', WorkflowRule::PER_CUSTOMER);
    $this->travel(1)->minutes();
    Event::fakeFor(fn () => W::placeOrder($this, $this->s->id, '0912345101'), [OrderPlaced::class]);
    Event::fakeFor(fn () => W::placeOrder($this, $this->s->id, '0912345101'), [OrderPlaced::class]);
    $this->travel(11)->minutes();

    ($this->catchUp)(1);
    ($this->catchUp)(0);

    expect(WorkflowRun::query()->pluck('rule_id')->all())->toBe([$once->id]);
});

it('đổi trả: đơn có hai yêu cầu đã xong thì chỉ bù yêu cầu bị mất sự kiện', function () {
    $rule = ($this->note)('return_resolved');
    $this->travel(1)->minutes();
    $order = W::placeOrder($this, $this->s->id, '0912345101');
    event(new ReturnResolved(71, $order->id, 100_000, 'R71', 'TH-71'));
    $return = fn (int $id): array => ['return_id' => $id, 'refunded_amount' => 100_000, 'replacement_order_id' => null, 'resolved_at' => now()->toIso8601String(), 'lines' => []];
    $returns = [$order->id => [$return(71), $return(72)]];
    $this->mock(ReturnStatistics::class)->shouldReceive('resolvedByOrders')->andReturn($returns);
    $this->travel(11)->minutes();

    ($this->catchUp)(1);
    ($this->catchUp)(0);

    expect(WorkflowRun::query()->where('rule_id', $rule->id)->orderBy('id')->pluck('dedupe_key')->all())
        ->toBe(["rule:{$rule->id}|return:71", "rule:{$rule->id}|return:72"]);
});

it('mất sự kiện thanh toán, vận đơn, yêu cầu đổi/trả: bù đúng phần bị mất, giữ trạng thái vận đơn cho điều kiện và khách của đơn', function () {
    C::autoConfirmCod();
    $paid = ($this->note)('payment_captured', WorkflowRule::PER_CUSTOMER);
    $picked = ($this->note)('shipment_status_changed', conditions: [['type' => 'shipment_status_in', 'value' => ['picked_up']]]);
    $requested = ($this->note)('return_requested');
    $this->travel(1)->minutes();
    $deliverAndReturn = function (string $phone): OrderData {
        $order = W::placeOrder($this, $this->s->id, $phone);
        app(CurrentContext::class)->runAs(ContextScope::system('test'), function () use ($order): void {
            $shipment = Shipment::query()->where('order_id', $order->id)->sole();
            $service = app(FulfillmentService::class);
            $service->book($shipment->id, "T{$shipment->id}");
            $service->updateStatus($shipment->id, ShipmentStatus::PickedUp, 'picked', 'staff');
            $service->updateStatus($shipment->id, ShipmentStatus::Delivered, 'delivered', 'staff'); // thu COD
            $line = app(OrderReader::class)->lines($order->id)[0];
            app(Returns::class)->request($order->id, [$line->id => 1], 'wrong_size', null, 'staff');
        });

        return $order;
    };
    $received = $deliverAndReturn('0912345101');
    $before = WorkflowRun::query()->where('order_id', $received->id)->count();
    expect($before)->toBe(5); // thanh toán, 3 trạng thái vận đơn, đổi/trả
    $missed = Event::fakeFor(fn (): OrderData => $deliverAndReturn('0912345102'), [PaymentCaptured::class, ShipmentStatusChanged::class, ReturnRequested::class]);
    expect(WorkflowRun::query()->where('order_id', $missed->id)->count())->toBe(0);
    $this->travel(11)->minutes();

    ($this->catchUp)(5);
    ($this->catchUp)(0);

    $shape = fn (OrderData $order): array => WorkflowRun::query()->where('order_id', $order->id)->get()
        ->map(fn (WorkflowRun $run): string => implode('|', [$run->rule_id, $run->subject['shipment_to'] ?? '', $run->status, $run->customer_id === $order->customerId ? 'đúng khách' : 'sai khách']))->sort()->values()->all();
    expect($missed->customerId)->not->toBeNull()
        ->and($shape($missed))->toBe($shape($received))
        ->and(WorkflowRun::query()->where('order_id', $received->id)->count())->toBe($before)
        ->and(WorkflowRun::query()->where('order_id', $missed->id)->where('status', WorkflowRun::DONE)->orderBy('rule_id')->pluck('rule_id')->all())->toBe([$paid->id, $picked->id, $requested->id]);
});
