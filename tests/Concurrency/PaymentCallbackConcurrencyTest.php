<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Modules\Cart\Contracts\Carts;
use Modules\Checkout\Contracts\Checkout;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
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
