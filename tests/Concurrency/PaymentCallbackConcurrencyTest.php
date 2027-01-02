<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Modules\Cart\Contracts\Carts;
use Modules\Checkout\Contracts\Checkout;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
use Modules\Ordering\Application\OrderCommands;
use Modules\Payment\Application\GatewayRegistry;
use Modules\Payment\Application\PaymentService;
use Modules\Payment\Application\RefundService;
use Modules\Payment\Contracts\Data\GatewayCallback;
use Modules\Payment\Contracts\Data\GatewayPaymentStatus;
use Modules\Payment\Tests\Feature\Fixtures\FakeCardGateway;
use Modules\Payment\Tests\Feature\Fixtures\FakeOnlineGateway;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Domain\BusinessRuleViolation;
use Modules\Shared\Domain\Money\Money;
use Tests\Support\KeepsReferenceData;

/*
| Cổng gửi cùng một IPN nhiều lần gần như đồng thời → chỉ ghi nhận một lần (unique transaction + khoá payment).
| Hai lượt thanh toán của cùng đơn cùng báo đã trả → đơn thu một lần, lượt còn lại tự hoàn (khoá mọi khoản của đơn).
| Nhiều lệnh hoàn khác khoá đến cùng lúc → tổng hoàn không vượt số đã thu (BB17).
| Hết hạn thanh toán đúng lúc tiền về → đơn xác nhận, hoặc huỷ và hoàn đủ.
| Thu khoản giữ tiền từ nhiều nơi cùng lúc (sự kiện vận đơn, nhân viên, lệnh quét) → một lần thu (BB28).
*/

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

uses(DatabaseTruncation::class, KeepsReferenceData::class)->group('concurrency');

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Concurrency test cần MySQL (SQLite in-memory không chia sẻ giữa tiến trình).');
    }
});

/**
 * @return list<Closure>
 */
function duplicateCallbackTasks(int $count, string $paymentId, string $transactionId = 'TXN-SAME'): array
{
    $tasks = [];
    for ($i = 0; $i < $count; $i++) {
        $tasks[] = static function () use ($paymentId, $transactionId): string {
            $callback = new GatewayCallback($paymentId, $transactionId, GatewayPaymentStatus::Paid, Money::vnd(330_000));

            return app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(PaymentService::class)->applyCallback('fake_online', $callback)) ? 'applied' : 'duplicate';
        };
    }

    return $tasks;
}

/**
 * Mỗi lệnh hoàn một khoá riêng (khác với bấm lặp cùng khoá).
 *
 * @return list<Closure(): string>
 */
function refundTasks(int $count, int $paymentId, int $amount): array
{
    $tasks = [];
    for ($i = 0; $i < $count; $i++) {
        $tasks[] = static function () use ($paymentId, $amount, $i): string {
            try {
                app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(RefundService::class)->refund($paymentId, Money::vnd($amount), 'test', "refund-race-{$i}"));

                return 'ok';
            } catch (BusinessRuleViolation $exception) {
                return $exception->errorCode();
            }
        };
    }

    return $tasks;
}

/**
 * @return list<Closure(): string>
 */
function captureTasks(int $count, int $paymentId): array
{
    $tasks = [];
    for ($i = 0; $i < $count; $i++) {
        $tasks[] = static function () use ($paymentId, $i): string {
            app(Extensions::class)->tag([FakeCardGateway::class], GatewayRegistry::TAG);
            try {
                app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(PaymentService::class)->captureAuthorized($paymentId, "race-{$i}"));

                return 'ok';
            } catch (BusinessRuleViolation $exception) {
                return $exception->errorCode();
            }
        };
    }

    return $tasks;
}

function placeOnlineOrder(): string
{
    app(Extensions::class)->tag([FakeOnlineGateway::class], GatewayRegistry::TAG);
    ['s' => $variant] = C::store();
    app(CurrentContext::class)->set(new ContextScope(Actor::guest(), 'vi'));
    $key = app(Carts::class)->create('VND')->key;
    app(Carts::class)->addLine($key, $variant->id, 1);
    $payload = C::orderPayload();

    return app(Checkout::class)->placeOrder(new CheckoutRequest($key, $payload['contact'], $payload['shipping_address'], 'standard', 'fake_online', [], null, 330_000), 'ipn-concurrency-key')->payment->publicId;
}

it('6 IPN trùng đến cùng lúc → ghi nhận đúng một lần', function () {
    $paymentId = placeOnlineOrder();

    $results = Concurrency::driver('process')->run(duplicateCallbackTasks(6, $paymentId));

    expect(array_count_values($results))->toEqualCanonicalizing(['applied' => 1, 'duplicate' => 5])
        ->and((int) DB::table('payment_transactions')->where('type', 'callback')->count())->toBe(1)
        ->and(DB::table('payments')->value('status'))->toBe('paid')
        ->and(DB::table('orders')->value('order_status'))->toBe('processing') // confirmed → tạo vận đơn
        ->and((int) DB::table('order_events')->where('type', 'payment_status_changed')->count())->toBe(1);
});

it('khách thanh toán lại, lượt cũ và lượt mới cùng báo đã trả song song → đơn thu một lần, lượt còn lại tự hoàn', function () {
    $first = placeOnlineOrder();
    $payments = app(PaymentService::class);
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => $payments->processCallback('fake_online', new GatewayCallback($first, 'TXN-FAIL', GatewayPaymentStatus::Failed, Money::vnd(330_000))));
    $second = $payments->retry((int) DB::table('orders')->value('id'))->publicId;

    $tasks = [];
    foreach (array_map(null, duplicateCallbackTasks(3, $first, 'TXN-FIRST'), duplicateCallbackTasks(3, $second, 'TXN-SECOND')) as $pair) {
        array_push($tasks, ...$pair);
    }
    Concurrency::driver('process')->run($tasks);

    expect(DB::table('payments')->orderBy('status')->pluck('status')->all())->toBe(['paid', 'refunded'])
        ->and(DB::table('refunds')->pluck('reason')->all())->toBe(['duplicate_payment'])
        ->and(DB::table('orders')->value('payment_status'))->toBe('paid')
        ->and(DB::table('orders')->value('order_status'))->toBe('processing');
});

it('5 lệnh hoàn 100k khác khoá cùng lúc trên khoản đã thu 330k → đúng 3 lệnh được nhận, tổng hoàn không vượt số đã thu', function () {
    $publicId = placeOnlineOrder();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(PaymentService::class)->processCallback('fake_online', new GatewayCallback($publicId, 'TXN-PAID', GatewayPaymentStatus::Paid, Money::vnd(330_000))));
    $paymentId = (int) DB::table('payments')->where('public_id', $publicId)->value('id');

    $results = Concurrency::driver('process')->run(refundTasks(5, $paymentId, 100_000));

    expect(array_count_values($results))->toEqualCanonicalizing(['ok' => 3, 'payment.refund_exceeds' => 2])
        ->and((int) DB::table('payments')->where('id', $paymentId)->value('refunded_amount'))->toBe(300_000)
        ->and((int) DB::table('refunds')->where('payment_id', $paymentId)->sum('amount'))->toBe(300_000);
});

it('thu một khoản giữ tiền từ 4 nơi cùng lúc → ghi nhận một lần, một lệnh thu đã xong', function () {
    $publicId = placeOnlineOrder();
    app(Extensions::class)->tag([FakeCardGateway::class], GatewayRegistry::TAG);
    DB::table('payments')->update(['gateway_code' => 'fake_card']);
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(PaymentService::class)->applyCallback('fake_card', new GatewayCallback($publicId, 'AUTH-1', GatewayPaymentStatus::Authorized, Money::vnd(330_000))));
    expect(DB::table('payments')->value('status'))->toBe('authorized');

    $results = Concurrency::driver('process')->run(captureTasks(4, (int) DB::table('payments')->value('id')));

    expect(array_count_values($results))->toBe(['ok' => 4])
        ->and(DB::table('payments')->value('status'))->toBe('paid')
        ->and((int) DB::table('payment_transactions')->where('type', 'capture')->count())->toBe(1)
        ->and(DB::table('payment_authorization_commands')->get(['action', 'status'])->map(fn (mixed $row): array => (array) $row)->all())->toBe([['action' => 'capture', 'status' => 'done']]);
});

/**
 * Các thao tác khác nhau trên cùng một yêu cầu hoàn chờ duyệt.
 *
 * @param  list<string>  $operations
 * @return list<Closure(): string>
 */
function refundDecisionTasks(array $operations, int $refundId, int $orderId): array
{
    $tasks = [];
    foreach ($operations as $operation) {
        $tasks[] = static function () use ($operation, $refundId, $orderId): string {
            app(Extensions::class)->tag([FakeOnlineGateway::class], GatewayRegistry::TAG);
            try {
                app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => match ($operation) {
                    'approve' => app(RefundService::class)->approve($refundId),
                    'reject' => app(RefundService::class)->reject($refundId, 'test'),
                    'cancel' => app(OrderCommands::class)->cancel($orderId, 'Khách gọi huỷ', 'staff'),
                });

                return "{$operation}:ok";
            } catch (BusinessRuleViolation $exception) {
                return "{$operation}:{$exception->errorCode()}";
            }
        };
    }

    return $tasks;
}

it('hoàn hai bước: duyệt, từ chối hoặc huỷ đơn cùng lúc → yêu cầu được quyết một lần, tiền hoàn khớp sổ', function (array $operations, bool $cancels) {
    $publicId = placeOnlineOrder();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(PaymentService::class)->processCallback('fake_online', new GatewayCallback($publicId, 'TXN-PAID', GatewayPaymentStatus::Paid, Money::vnd(330_000))));
    $payment = DB::table('payments')->where('public_id', $publicId)->first(['id', 'order_id']);
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(RefundService::class)->refund($payment->id, Money::vnd(100_000), 'test', 'approval-race', approval: true));
    $refundId = (int) DB::table('refunds')->value('id');

    $results = Concurrency::driver('process')->run(refundDecisionTasks($operations, $refundId, $payment->order_id));

    $decided = array_filter($results, fn (string $result): bool => in_array($result, ['approve:ok', 'reject:ok'], true));
    $row = DB::table('payments')->where('id', $payment->id)->first(['refunded_amount', 'refund_pending_amount']);
    $committed = (int) DB::table('refunds')->where('payment_id', $payment->id)->whereNotIn('status', ['pending_approval', 'rejected', 'superseded'])->sum('amount');
    expect(count($decided))->toBeLessThanOrEqual(1)
        ->and((int) $row->refund_pending_amount)->toBe(0)
        ->and((int) $row->refunded_amount)->toBe($committed)
        ->and($committed)->toBe($cancels ? 330_000 : (in_array('approve:ok', $results, true) ? 100_000 : 0));
    if ($cancels) {
        expect($results)->toContain('cancel:ok');
    } else {
        expect($decided)->toHaveCount(1);
    }
})->with([
    '4 người duyệt' => [['approve', 'approve', 'approve', 'approve'], false],
    'duyệt và từ chối' => [['approve', 'reject', 'approve', 'reject'], false],
    'duyệt và huỷ đơn' => [['approve', 'cancel', 'approve'], true],
]);

/**
 * Lệnh hết hạn và IPN "đã thanh toán" của từng đơn; mọi tiến trình chờ cùng một mốc giờ.
 *
 * @param  array<int, string>  $payments  id khoản thanh toán => mã công khai
 * @return list<Closure(): string>
 */
function expireAndPayTasks(array $payments): array
{
    $tasks = [];
    $startAt = microtime(true) + 3;
    foreach ($payments as $id => $publicId) {
        foreach (['expire', 'pay'] as $operation) {
            $tasks[] = static function () use ($operation, $id, $publicId, $startAt): string {
                app(Extensions::class)->tag([FakeOnlineGateway::class], GatewayRegistry::TAG);
                time_sleep_until(max($startAt, microtime(true) + 0.01));

                return app(CurrentContext::class)->runAs(ContextScope::system('test'), fn (): string => $operation === 'expire'
                    ? (app(PaymentService::class)->expire($id) ? 'expired' : 'kept')
                    : app(PaymentService::class)->processCallback('fake_online', new GatewayCallback($publicId, "TXN-{$id}", GatewayPaymentStatus::Paid, Money::vnd(330_000)))->name);
            };
        }
    }

    return $tasks;
}

/**
 * Hoàn một phần, hoàn hết và huỷ đơn trên cùng một khoản đã thu.
 *
 * @param  list<array{0: string, 1: string}>  $operations  [thao tác, khoá idempotency]
 * @return list<Closure(): string>
 */
function mixedRefundTasks(array $operations, int $paymentId, int $orderId): array
{
    $tasks = [];
    $startAt = microtime(true) + 3;
    foreach ($operations as [$operation, $key]) {
        $tasks[] = static function () use ($operation, $key, $paymentId, $orderId, $startAt): string {
            app(Extensions::class)->tag([FakeOnlineGateway::class], GatewayRegistry::TAG);
            time_sleep_until(max($startAt, microtime(true) + 0.01));
            try {
                app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => match ($operation) {
                    'part' => app(RefundService::class)->refund($paymentId, Money::vnd(100_000), 'test', $key),
                    'full' => app(RefundService::class)->refund($paymentId, Money::vnd(330_000), 'test', $key),
                    'cancel' => app(OrderCommands::class)->cancel($orderId, 'Khách gọi huỷ', 'staff'),
                });

                return "{$operation}:ok";
            } catch (BusinessRuleViolation $exception) {
                return "{$operation}:{$exception->errorCode()}";
            }
        };
    }

    return $tasks;
}

it('đơn hết hạn đúng lúc tiền về (6 đơn) → hoặc đơn được xác nhận, hoặc đơn huỷ và hoàn đủ tiền', function () {
    app(Extensions::class)->tag([FakeOnlineGateway::class], GatewayRegistry::TAG);
    ['s' => $variant] = C::store(stock: 50);
    app(CurrentContext::class)->set(new ContextScope(Actor::guest(), 'vi'));
    foreach (range(1, 6) as $i) {
        $key = app(Carts::class)->create('VND')->key;
        app(Carts::class)->addLine($key, $variant->id, 1);
        $payload = C::orderPayload();
        app(Checkout::class)->placeOrder(new CheckoutRequest($key, $payload['contact'], $payload['shipping_address'], 'standard', 'fake_online', [], null, 330_000), "expire-race-{$i}");
    }
    DB::table('payments')->update(['expires_at' => now()->subMinute()]);

    $results = Concurrency::driver('process')->run(expireAndPayTasks(DB::table('payments')->pluck('public_id', 'id')->all()));

    $orders = DB::table('orders')->join('payments', 'payments.order_id', '=', 'orders.id')->get(['order_status', 'payment_status', 'payments.status', 'refunded_amount', 'payments.id']);
    foreach ($orders as $order) {
        expect([$order->order_status, $order->status, (int) $order->refunded_amount, $order->payment_status])
            ->toBe($order->order_status === 'cancelled' ? ['cancelled', 'refunded', 330_000, 'refunded'] : ['processing', 'paid', 0, 'paid'])
            ->and((int) DB::table('refunds')->where('payment_id', $order->id)->count())->toBe($order->order_status === 'cancelled' ? 1 : 0);
    }
    expect(array_diff($results, ['expired', 'kept', 'Applied']))->toBe([])
        ->and((int) DB::table('stock_levels')->where('variant_id', $variant->id)->value('reserved'))->toBe($orders->where('order_status', 'processing')->count());
});

it('hoàn tiền trùng hoặc chồng nhau cùng lúc → tổng hoàn không vượt số đã thu', function (array $operations, array $allowed, ?int $refunded) {
    $publicId = placeOnlineOrder();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(PaymentService::class)->processCallback('fake_online', new GatewayCallback($publicId, 'TXN-PAID', GatewayPaymentStatus::Paid, Money::vnd(330_000))));
    $payment = DB::table('payments')->where('public_id', $publicId)->first();

    $results = Concurrency::driver('process')->run(mixedRefundTasks($operations, $payment->id, $payment->order_id));

    $total = (int) DB::table('payments')->where('id', $payment->id)->value('refunded_amount');
    expect(array_diff($results, $allowed))->toBe([])
        ->and($total)->toBe($refunded)
        ->and((int) DB::table('refunds')->where('payment_id', $payment->id)->sum('amount'))->toBe($total)
        ->and(-1 * (int) DB::table('payment_transactions')->where('payment_id', $payment->id)->where('type', 'refund')->sum('amount'))->toBe($total);
})->with([
    'bấm lặp cùng một yêu cầu' => [[['part', 'same'], ['part', 'same'], ['part', 'same'], ['part', 'same']], ['part:ok'], 100_000],
    'hai nhân viên cùng hoàn hết' => [[['full', 'staff-a'], ['full', 'staff-b']], ['full:ok', 'full:payment.refund_exceeds', 'full:payment.invalid_state'], 330_000],
    'hoàn một phần cùng lúc huỷ đơn' => [[['part', 'staff-a'], ['cancel', ''], ['part', 'staff-b']], ['part:ok', 'cancel:ok', 'part:payment.refund_exceeds', 'part:payment.invalid_state'], 330_000],
]);
