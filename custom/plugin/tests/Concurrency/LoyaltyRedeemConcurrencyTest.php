<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Modules\Cart\Contracts\Carts;
use Modules\Cart\Contracts\Data\CartKey;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as Catalog;
use Modules\Checkout\Contracts\Checkout;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Application\CustomerService;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Domain\BusinessRuleViolation;
use Plugin\Loyalty\Application\Ledger;
use Plugin\Loyalty\Console\VerifyLedgerCommand;
use Plugin\Loyalty\LoyaltyServiceProvider;
use Tests\Support\KeepsReferenceData;

/*
| vani.loyalty (spec §12 tiêu chí 4): một khách đặt nhiều đơn song song, mỗi đơn dùng 800 trên 1.000 điểm → đúng một đơn
| được trừ điểm; số dư không âm, sổ khớp số dư. Điểm chờ ghi trong transaction đặt hàng (R40): tranh khoá tài khoản điểm không
| được làm hỏng đơn.
*/

require_once __DIR__.'/../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

uses(DatabaseTruncation::class, KeepsReferenceData::class)->group('concurrency');

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Concurrency test cần MySQL (SQLite in-memory không chia sẻ giữa tiến trình).');
    }
});

/**
 * @param  list<array{0: string, 1: string}>  $carts
 * @return list<Closure>
 */
function loyaltyRedeemTasks(array $carts, int $customerId): array
{
    $tasks = [];
    foreach ($carts as $i => [$publicId, $token]) {
        $tasks[] = static function () use ($publicId, $token, $customerId, $i): string {
            app(CurrentContext::class)->set(new ContextScope(new Actor(ActorType::Customer, $customerId), 'vi'));
            $payload = C::orderPayload();
            try {
                // 300.000 + giao 30.000 − 800 điểm × 100đ.
                app(Checkout::class)->placeOrder(new CheckoutRequest(
                    new CartKey($publicId, $token), $payload['contact'], $payload['shipping_address'], 'standard', 'cod', [], null, 250_000,
                    [LoyaltyServiceProvider::ID => ['points' => 800]],
                ), "loyalty-race-{$i}");

                return 'ok';
            } catch (BusinessRuleViolation $exception) {
                return $exception->errorCode();
            }
        };
    }

    return $tasks;
}

it('4 đơn song song của một khách cùng dùng 800/1.000 điểm → đúng một đơn trừ điểm, số dư không âm', function () {
    Catalog::seed(function () {
        app(PluginManager::class)->install(LoyaltyServiceProvider::ID);
        app(PluginManager::class)->enable(LoyaltyServiceProvider::ID);
    });
    app()->register(LoyaltyServiceProvider::class);
    app(PluginActivation::class)->flush();
    app(Kernel::class)->registerCommand(app(VerifyLedgerCommand::class));
    ['s' => $s] = C::store('lumiere', stock: 10);
    $customerId = app(CustomerService::class)->resolveForCheckout('+84912345678', 'Khách', null);
    app(Ledger::class)->adjust($customerId, 1_000, 'Tặng', 'staff:1');

    app(CurrentContext::class)->set(new ContextScope(new Actor(ActorType::Customer, $customerId), 'vi'));
    $carts = [];
    for ($i = 0; $i < 4; $i++) {
        $key = app(Carts::class)->create('VND')->key;
        app(Carts::class)->addLine($key, $s->id, 1);
        $carts[] = [$key->publicId, $key->token];
    }

    $results = Concurrency::driver('process')->run(loyaltyRedeemTasks($carts, $customerId));
    $counts = array_count_values($results);

    expect($counts['ok'] ?? 0)->toBe(1)
        ->and(array_diff(array_keys($counts), ['ok', 'checkout.invalid', 'checkout.totals_changed']))->toBe([])
        ->and((int) DB::table('orders')->count())->toBe(1)
        ->and((int) DB::table('plg_loyalty_accounts')->where('customer_id', $customerId)->value('available'))->toBe(200)
        ->and((int) DB::table('plg_loyalty_ledger')->where('type', 'redeem')->sum('points'))->toBe(-800);
    $this->artisan('vani:loyalty:verify')->assertSuccessful();
});

/**
 * Mỗi giỏ một khách mới (SĐT khác nhau) hoặc cùng một khách, đặt cùng lúc, không dùng điểm.
 *
 * @param  list<array{0: string, 1: string}>  $carts
 * @return list<Closure>
 */
function loyaltyEarnTasks(array $carts, bool $sameCustomer): array
{
    $tasks = [];
    foreach ($carts as $i => [$publicId, $token]) {
        $tasks[] = static function () use ($publicId, $token, $i, $sameCustomer): string {
            app(CurrentContext::class)->set(new ContextScope(Actor::guest(), 'vi'));
            $payload = C::orderPayload();
            $payload['contact']['phone'] = $sameCustomer ? '0912345678' : "091234560{$i}";
            unset($payload['contact']['email']);
            try {
                app(Checkout::class)->placeOrder(new CheckoutRequest(
                    new CartKey($publicId, $token), $payload['contact'], $payload['shipping_address'], 'standard', 'cod', [], null, 330_000,
                ), "loyalty-earn-{$i}");

                return 'ok';
            } catch (Throwable $exception) {
                return $exception::class.': '.mb_substr($exception->getMessage(), 0, 160);
            }
        };
    }

    return $tasks;
}

it('8 đơn đầu tiên cùng lúc: đơn nào đặt được cũng có điểm chờ, không đơn nào hỏng vì tranh khoá tài khoản điểm', function (bool $sameCustomer) {
    Catalog::seed(function () {
        app(PluginManager::class)->install(LoyaltyServiceProvider::ID);
        app(PluginManager::class)->enable(LoyaltyServiceProvider::ID);
    });
    app()->register(LoyaltyServiceProvider::class);
    app(PluginActivation::class)->flush();
    app(Kernel::class)->registerCommand(app(VerifyLedgerCommand::class));
    ['s' => $s] = C::store('lumiere', stock: 20);

    app(CurrentContext::class)->set(new ContextScope(Actor::guest(), 'vi'));
    $carts = [];
    for ($i = 0; $i < 8; $i++) {
        $key = app(Carts::class)->create('VND')->key;
        app(Carts::class)->addLine($key, $s->id, 1);
        $carts[] = [$key->publicId, $key->token];
    }

    $results = Concurrency::driver('process')->run(loyaltyEarnTasks($carts, $sameCustomer));

    expect($results)->toBe(array_fill(0, 8, 'ok'))
        ->and(DB::table('plg_loyalty_ledger')->where('type', 'earn')->orderBy('order_id')->pluck('order_id')->all())->toBe(DB::table('orders')->orderBy('id')->pluck('id')->all())
        ->and((int) DB::table('plg_loyalty_accounts')->sum('pending'))->toBe(8 * 30)
        ->and(DB::table('plg_loyalty_accounts')->count())->toBe($sameCustomer ? 1 : 8);
    $this->artisan('vani:loyalty:verify')->assertSuccessful();
})->with(['khách mới khác nhau' => false, 'cùng một khách' => true]);
