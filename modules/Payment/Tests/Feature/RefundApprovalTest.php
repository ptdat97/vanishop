<?php

use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Ordering\Application\OrderCommands;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Tests\Feature\OrderEditHelpers;
use Modules\Payment\Application\ReconciliationLedger;
use Modules\Payment\Application\RefundService;
use Modules\Payment\Contracts\PaymentRejected;
use Modules\Payment\Contracts\Payments;
use Modules\Payment\Events\RefundAwaitingPayout;
use Modules\Payment\Events\RefundCreated;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Persistence\Models\Refund;
use Modules\Payment\Tests\Feature\Fixtures\FakeOnlineGateway;
use Modules\Returns\Application\ReturnService;
use Modules\Returns\Contracts\Returns;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\Money;

require_once __DIR__.'/../../../Ordering/Tests/Feature/OrderEditHelpers.php';

/*
| Hoàn tiền hai bước (mặc định tắt): khoản hoàn do người tạo giữ chỗ trên khoản thanh toán, người khác duyệt mới hoàn thật.
| Đơn trả online 330.000, cổng tự hoàn được.
*/

beforeEach(function () {
    OrderEditHelpers::prepare($this);
    FakeOnlineGateway::$refunds = [];
    $this->requireApproval = fn (bool $on = true) => app(Settings::class)->set('core', RefundService::APPROVAL_SETTING, $on);
    $this->payment = fn (Order $order): Payment => Payment::query()->where('order_id', $order->id)->sole();
    $this->requester = T::staff(['admin.access', 'payments.view', 'payments.refund', 'payments.approve_refund']);
    $this->approver = T::staff(['admin.access', 'payments.view', 'payments.approve_refund']);
    $this->requestRefund = function (Order $order, int $amount = 100_000, string $key = 'r1') {
        return $this->actingAs($this->requester, 'staff')->post('/admin/payment/payments/'.($this->payment)($order)->id.'/refunds', ['amount' => $amount, 'reason' => 'Giao thiếu', 'idempotency_key' => $key]);
    };
    $this->decide = fn (string $action, array $data = []) => $this->post('/admin/payment/refunds/'.Refund::query()->latest('id')->value('id')."/{$action}", $data);
});

it('mặc định tắt: khoản hoàn có hiệu lực ngay', function () {
    $order = ($this->paid)();
    ($this->requestRefund)($order)->assertSessionHasNoErrors()->assertSessionHas('success', __('payment::messages.refund_created'));

    expect(Refund::query()->sole()->status)->toBe('completed')
        ->and(($this->payment)($order))->refunded_amount->toBe(100_000)->refund_pending_amount->toBe(0)
        ->and(FakeOnlineGateway::$refunds)->toHaveCount(1);
});

it('bật: chờ duyệt thì chưa gọi cổng, chưa đổi đơn; người khác duyệt mới hoàn', function () {
    ($this->requireApproval)();
    $order = ($this->paid)();
    Event::fake([RefundCreated::class, RefundAwaitingPayout::class]);
    ($this->requestRefund)($order)->assertSessionHasNoErrors()->assertSessionHas('success', __('payment::messages.refund_submitted'));

    expect(Refund::query()->sole()->status)->toBe('pending_approval')
        ->and(($this->payment)($order))->refunded_amount->toBe(0)->refund_pending_amount->toBe(100_000)->refundable()->toBe(230_000)
        ->and($order->fresh()->payment_status)->toBe('paid')
        ->and(FakeOnlineGateway::$refunds)->toBe([]);
    Event::assertNotDispatched(RefundCreated::class);

    ($this->decide)('approve')->assertSessionHasErrors('business');
    expect(Refund::query()->sole()->status)->toBe('pending_approval');

    $this->actingAs($this->approver, 'staff')->get('/admin/payment/payments')->assertInertia(fn (Assert $page) => $page
        ->has('approvals', 1)->where('approvals.0.order_number', $order->number)->where('approvals.0.requested_by', $this->requester->name)->where('approvals.0.own', false)
        ->has('refunds', 0)->where('payments.0.refundable', 230_000));
    ($this->decide)('approve')->assertSessionHasNoErrors();

    expect(Refund::query()->sole())->status->toBe('completed')->decided_by_id->toBe($this->approver->id)
        ->and(($this->payment)($order))->refunded_amount->toBe(100_000)->refund_pending_amount->toBe(0)
        ->and($order->fresh()->payment_status)->toBe('partially_refunded')
        ->and(FakeOnlineGateway::$refunds)->toHaveCount(1)
        ->and(AuditLog::query()->whereIn('action', ['payment.refund_requested', 'payment.refund_approved'])->orderBy('id')->pluck('actor_id', 'action')->all())
        ->toBe(['payment.refund_requested' => $this->requester->id, 'payment.refund_approved' => $this->approver->id]);
    Event::assertDispatchedTimes(RefundCreated::class, 1);

    // Duyệt lần hai không hoàn thêm.
    ($this->decide)('approve')->assertSessionHasErrors('business');
    expect(FakeOnlineGateway::$refunds)->toHaveCount(1);
});

it('số chờ duyệt giữ chỗ: không tạo thêm yêu cầu vượt số đã thu', function () {
    ($this->requireApproval)();
    $order = ($this->paid)();
    ($this->requestRefund)($order, 300_000)->assertSessionHasNoErrors();
    ($this->requestRefund)($order, 30_001, 'r2')->assertSessionHasErrors('business');
    ($this->requestRefund)($order, 30_000, 'r3')->assertSessionHasNoErrors();

    expect(($this->payment)($order)->refund_pending_amount)->toBe(330_000);
});

it('từ chối cần lý do và trả lại phần giữ chỗ; khoản nhập tay không vào đối soát lệch', function () {
    ($this->requireApproval)();
    $order = ($this->paid)();
    ($this->requestRefund)($order);
    $this->actingAs($this->approver, 'staff');
    ($this->decide)('reject')->assertSessionHasErrors('note');
    ($this->decide)('reject', ['note' => 'Sai số tiền'])->assertSessionHasNoErrors();

    expect(Refund::query()->sole())->status->toBe('rejected')->decision_note->toBe('Sai số tiền')
        ->and(($this->payment)($order))->refund_pending_amount->toBe(0)->refunded_amount->toBe(0)
        ->and(FakeOnlineGateway::$refunds)->toBe([])
        ->and(app(ReconciliationLedger::class)->openCount())->toBe(0);
    ($this->decide)('approve')->assertSessionHasErrors('business');
});

it('duyệt và từ chối cần quyền duyệt hoàn tiền', function () {
    ($this->requireApproval)();
    ($this->requestRefund)(($this->paid)());
    $this->actingAs(T::staff(['admin.access', 'payments.view', 'payments.refund']), 'staff');

    ($this->decide)('approve')->assertForbidden();
    ($this->decide)('reject', ['note' => 'x'])->assertForbidden();
});

it('đổi/trả hoàn tất: tiền hoàn chờ duyệt; từ chối thì vào đối soát lệch vì khách vẫn chờ tiền', function () {
    ($this->requireApproval)();
    $order = ($this->paid)();
    ($this->deliver)($order);
    $return = ($this->system)(fn () => app(Returns::class)->request($order->id, [(int) $order->lines()->value('id') => 1], 'wrong_size', null, 'staff'));
    $this->actingAs(T::staff(['admin.access', 'returns.view', 'returns.manage', 'returns.refund']), 'staff');
    $this->post("/admin/returns/returns/{$return->id}/transition", ['to' => 'approved', 'lock_version' => $return->lockVersion])->assertSessionHasNoErrors();
    ($this->system)(fn () => app(ReturnService::class)->receive($return->id, [], null));
    $this->post("/admin/returns/returns/{$return->id}/resolve", ['amount' => 300_000])->assertSessionHasNoErrors();
    expect(Refund::query()->sole())->status->toBe('pending_approval')->owed->toBeTrue()
        ->and(FakeOnlineGateway::$refunds)->toBe([]);

    $this->actingAs($this->approver, 'staff');
    ($this->decide)('reject', ['note' => 'Hàng hỏng'])->assertSessionHasNoErrors();

    expect(app(ReconciliationLedger::class)->open(orderId: $order->id))->toHaveCount(1)
        ->and(app(ReconciliationLedger::class)->open(orderId: $order->id)[0])->toMatchArray(['expected' => 300_000, 'actual' => 0]);
});

it('huỷ đơn khi đang chờ duyệt: khách được hoàn đủ ngay, yêu cầu cũ bị thay thế', function () {
    ($this->requireApproval)();
    $order = ($this->paid)();
    ($this->requestRefund)($order);
    ($this->system)(fn () => app(OrderCommands::class)->cancel($order->id, 'Khách đổi ý', 'staff'));

    expect(Refund::query()->orderBy('id')->get(['status', 'amount'])->toArray())->toBe([['status' => 'superseded', 'amount' => 100_000], ['status' => 'completed', 'amount' => 330_000]])
        ->and(($this->payment)($order))->refunded_amount->toBe(330_000)->refund_pending_amount->toBe(0);
    $this->actingAs($this->approver, 'staff');
    ($this->decide)('approve')->assertSessionHasErrors('business');
});

it('tắt lại khi còn yêu cầu chờ: người tạo có quyền duyệt tự duyệt được; plugin gọi hoàn tiền vẫn phải chờ duyệt khi đang bật', function () {
    ($this->requireApproval)();
    $order = ($this->paid)();
    ($this->system)(fn () => app(Payments::class)->refund(($this->payment)($order)->id, Money::vnd(50_000), 'plugin', 'plugin-1'));
    ($this->requestRefund)($order);
    expect(Refund::query()->pluck('status')->all())->toBe(['pending_approval', 'pending_approval'])
        ->and(fn () => app(RefundService::class)->completeManualRefund(Refund::query()->value('id'), 'x'))->not->toThrow(PaymentRejected::class)
        ->and(Refund::query()->first()->status)->toBe('pending_approval');

    ($this->requireApproval)(false);
    ($this->decide)('approve')->assertSessionHasNoErrors();
    expect(Refund::query()->latest('id')->first()->status)->toBe('completed');
});
