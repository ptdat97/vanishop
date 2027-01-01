<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Modules\Cart\Contracts\Carts;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Contracts\Checkout;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Payment\Application\PaymentService;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Tests\Support\KeepsReferenceData;

/*
| Khách đổi chuyển khoản sang trả khi nhận hàng đúng lúc nhân viên xác nhận tiền, lệnh hết hạn chạy, hoặc khách bấm hai lần
| (docs/10-payment/payment.md §4.1). Mỗi đơn chỉ có một kết cục, không có khoản COD thừa còn chờ thu.
*/

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

uses(DatabaseTruncation::class, KeepsReferenceData::class)->group('concurrency');

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Concurrency test cần MySQL (SQLite in-memory không chia sẻ giữa tiến trình).');
    }
    ['s' => $this->variant] = C::store('lumiere', 50);
    T::seed(fn () => app(Settings::class)->set('vani.bank-transfer', 'account_number', '0123456789'));
    app(CurrentContext::class)->set(new ContextScope(Actor::guest(), 'vi'));
    $this->place = function (int $i): array {
        $key = app(Carts::class)->create('VND')->key;
        app(Carts::class)->addLine($key, $this->variant->id, 1);
        $payload = C::orderPayload();
        app(Checkout::class)->placeOrder(new CheckoutRequest($key, $payload['contact'], $payload['shipping_address'], 'standard', 'manual_bank_transfer', [], null, 330_000), "switch-cod-{$i}");

        return [(int) DB::table('orders')->max('id'), (int) DB::table('payments')->max('id')];
    };
});

/**
 * Khai báo ngoài test để closure không gắn với class test (tiến trình con không nạp class đó).
 *
 * @param  'switch'|'confirm'|'expire'  $action
 */
function switchToCodTask(string $action, int $orderId, int $paymentId): Closure
{
    return static function () use ($action, $orderId, $paymentId): string {
        try {
            return app(CurrentContext::class)->runAs(ContextScope::system('test'), static function () use ($action, $orderId, $paymentId): string {
                $payments = app(PaymentService::class);
                if ($action === 'switch') {
                    return $payments->switchToCod($orderId)->publicId;
                }
                if ($action === 'confirm') {
                    $payments->confirmManually($paymentId, 'VCB');

                    return 'confirmed';
                }
                // Hạn rơi vào giữa lúc các tiến trình chạy: thử lại tới khi hết hạn hoặc khoản đã đóng.
                for ($try = 0; $try < 200; $try++) {
                    if ($payments->expire($paymentId)) {
                        return 'expired';
                    }
                    if (DB::table('payments')->where('id', $paymentId)->value('status') !== 'pending') {
                        return 'skipped';
                    }
                    usleep(25_000);
                }

                return 'timeout:';
            });
        } catch (Throwable $exception) {
            return "{$action}:".class_basename($exception).':'.$exception->getMessage();
        }
    };
}

/** @return list<string> lỗi ngoài nghiệp vụ */
function switchToCodFailures(array $results): array
{
    return array_values(array_filter($results, fn (string $result): bool => str_contains($result, ':') && ! str_contains($result, ':PaymentRejected:')));
}

it('đổi sang COD và nhân viên xác nhận tiền cùng lúc → đơn luôn đã trả, không còn khoản COD chờ thu', function () {
    $tasks = [];
    for ($i = 0; $i < 6; $i++) {
        [$orderId, $paymentId] = ($this->place)($i);
        array_push($tasks, switchToCodTask('switch', $orderId, $paymentId), switchToCodTask('confirm', $orderId, $paymentId));
    }

    $results = Concurrency::driver('process')->run($tasks);

    // Đổi xong trước thì xác nhận rơi vào đường tiền về muộn: kết cục như nhau.
    expect(switchToCodFailures($results))->toBe([])
        ->and(DB::table('orders')->pluck('payment_status')->unique()->all())->toBe(['paid'], implode(' | ', $results))
        ->and(DB::table('orders')->pluck('payment_method')->unique()->all())->toBe(['manual_bank_transfer'])
        ->and(DB::table('payments')->where('status', 'paid')->count())->toBe(6)
        ->and(DB::table('payments')->where('status', 'pending')->count())->toBe(0)
        ->and((int) DB::table('shipments')->where('status', '!=', 'cancelled')->sum('cod_amount'))->toBe(0);
});

it('đổi sang COD và lệnh hết hạn cùng lúc → hoặc đơn bị huỷ, hoặc thành COD', function () {
    $tasks = [];
    for ($i = 0; $i < 6; $i++) {
        [$orderId, $paymentId] = ($this->place)($i);
        DB::table('payments')->where('id', $paymentId)->update(['expires_at' => now()->addSeconds(1 + $i % 3)]);
        array_push($tasks, switchToCodTask('expire', $orderId, $paymentId), switchToCodTask('switch', $orderId, $paymentId));
    }

    $results = Concurrency::driver('process')->run($tasks);

    expect(switchToCodFailures($results))->toBe([]);
    foreach (DB::table('orders')->get() as $order) {
        $open = DB::table('payments')->where('order_id', $order->id)->where('status', 'pending')->pluck('gateway_code')->all();
        $held = DB::table('stock_reservations')->where('reservation_key', $order->reservation_key)->where('status', 'active')->exists();
        expect([$order->order_status, $order->payment_method, $open, $held])->toBeIn([
            ['cancelled', 'manual_bank_transfer', [], false],
            ['pending', 'cod', ['cod'], true],
        ], implode(' | ', $results));
    }
});

it('bấm đổi nhiều lần cùng lúc → một khoản COD, mọi lần trả về cùng khoản đó', function () {
    [$orderId, $paymentId] = ($this->place)(0);

    $results = Concurrency::driver('process')->run(array_fill(0, 5, switchToCodTask('switch', $orderId, $paymentId)));

    expect(array_unique($results))->toBe([DB::table('payments')->where('gateway_code', 'cod')->sole()->public_id]);
});
