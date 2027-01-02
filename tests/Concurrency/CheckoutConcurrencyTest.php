<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Modules\Cart\Contracts\Carts;
use Modules\Cart\Contracts\Data\CartKey;
use Modules\Checkout\Contracts\Checkout;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Ordering\Application\OrderCommands;
use Modules\Pricing\Contracts\Data\ManagedPriceList;
use Modules\Pricing\Contracts\Data\PriceQuotaRule;
use Modules\Pricing\Contracts\ManagedPriceLists;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Domain\BusinessRuleViolation;
use Tests\Support\KeepsReferenceData;

/*
| PlaceOrder dưới tải thật (nhiều tiến trình, MySQL): không bán vượt tồn, không vượt lượt voucher và suất giá,
| một giỏ chỉ thành một đơn, giá đổi giữa chừng không lọt vào đơn khách chưa xác nhận.
*/

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

uses(DatabaseTruncation::class, KeepsReferenceData::class)->group('concurrency');

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Concurrency test cần MySQL (SQLite in-memory không chia sẻ giữa tiến trình).');
    }

    ['s' => $this->s, 'm' => $this->m] = C::store('lumiere', stock: 3);
});

/**
 * Tạo n giỏ, mỗi giỏ 1 × variant. Trả [publicId, token].
 *
 * @return list<array{0: string, 1: string}>
 */
function checkoutCarts(int $count, int $variantId): array
{
    app(CurrentContext::class)->set(new ContextScope(Actor::guest(), 'vi'));
    $carts = [];
    for ($i = 0; $i < $count; $i++) {
        $key = app(Carts::class)->create('VND')->key;
        app(Carts::class)->addLine($key, $variantId, 1);
        $carts[] = [$key->publicId, $key->token];
    }

    return $carts;
}

/**
 * @param  list<array{0: string, 1: string, 2: string}>  $orders  [publicId, token, idempotencyKey]
 * @param  list<string>  $vouchers
 * @return list<Closure(): array{code: string, details: array<string, mixed>}>
 */
function placeOrderTasks(array $orders, int $expectedTotal, array $vouchers = [], ?int $cartVersion = null): array
{
    $tasks = [];
    foreach ($orders as [$publicId, $token, $idempotencyKey]) {
        $tasks[] = static function () use ($publicId, $token, $idempotencyKey, $expectedTotal, $vouchers, $cartVersion): array {
            app(CurrentContext::class)->set(new ContextScope(Actor::guest(), 'vi'));
            $payload = C::orderPayload();

            try {
                app(Checkout::class)->placeOrder(new CheckoutRequest(
                    new CartKey($publicId, $token), $payload['contact'], $payload['shipping_address'], 'standard', 'cod', $vouchers, null, $expectedTotal, cartVersion: $cartVersion,
                ), $idempotencyKey);

                return ['code' => 'ok', 'details' => []];
            } catch (BusinessRuleViolation $exception) {
                return ['code' => $exception->errorCode(), 'details' => $exception->details()];
            }
        };
    }

    return $tasks;
}

it('8 khách cùng đặt SKU chỉ còn 3 → đúng 3 đơn, tồn giữ đúng 3', function () {
    $carts = checkoutCarts(8, $this->s->id);
    $orders = array_map(fn (array $cart, int $i): array => [...$cart, "key-{$i}-abcdef"], $carts, array_keys($carts));

    $results = Concurrency::driver('process')->run(placeOrderTasks($orders, 330_000));
    $counts = array_count_values(array_column($results, 'code'));

    expect($counts['ok'] ?? 0)->toBe(3)
        ->and(array_diff(array_keys($counts), ['ok', 'inventory.insufficient_stock', 'checkout.invalid']))->toBe([])
        ->and((int) DB::table('orders')->count())->toBe(3)
        ->and((int) DB::table('stock_levels')->where('variant_id', $this->s->id)->value('reserved'))->toBe(3)
        // Cùng SĐT, đặt song song → đúng một hồ sơ khách (unique phone_active), mọi đơn gắn khách đó.
        ->and((int) DB::table('customers')->count())->toBe(1)
        ->and(DB::table('orders')->distinct()->pluck('customer_id')->all())->toBe([(int) DB::table('customers')->value('id')]);
});

it('voucher còn 2 lượt, 6 khách cùng dùng → đúng 2 đơn có giảm giá', function () {
    DB::table('stock_levels')->update(['on_hand' => 100]);
    C::promotion(['name' => 'Giảm 10%'], ['FLASH' => 2]);
    $carts = checkoutCarts(6, $this->s->id);
    $orders = array_map(fn (array $cart, int $i): array => [...$cart, "key-{$i}-voucher"], $carts, array_keys($carts));

    $results = Concurrency::driver('process')->run(placeOrderTasks($orders, 300_000, ['FLASH']));
    $counts = array_count_values(array_column($results, 'code'));

    expect($counts['ok'] ?? 0)->toBe(2)
        ->and(($counts['promotion.voucher_exhausted'] ?? 0) + ($counts['checkout.voucher_rejected'] ?? 0))->toBe(4)
        ->and((int) DB::table('vouchers')->where('code', 'FLASH')->value('used_count'))->toBe(2)
        ->and((int) DB::table('orders')->count())->toBe(2)
        ->and((int) DB::table('orders')->where('discount_amount', 30_000)->count())->toBe(2)
        ->and((int) DB::table('stock_levels')->where('variant_id', $this->s->id)->value('reserved'))->toBe(2);

    foreach ($results as $result) {
        if ($result['code'] === 'checkout.voucher_rejected') {
            expect($result['details']['vouchers'])->toBe([['code' => 'FLASH', 'reason' => 'exhausted', 'hint' => null]]);
        }
    }
});

it('flash sale còn 2 suất, 6 khách cùng đặt → đúng 2 đơn giá sale, không bán vượt suất', function () {
    DB::table('stock_levels')->update(['on_hand' => 100]);
    app(ManagedPriceLists::class)->sync('fixture.flash-sale', '1', new ManagedPriceList(
        'Flash sale', ManagedPriceList::TYPE_SALE, true, [$this->s->id => 200_000], priority: 30,
        quotas: [new PriceQuotaRule(PriceQuotaRule::SCOPE_PRODUCT, $this->s->product_id, 2, null)],
    ));
    $carts = checkoutCarts(6, $this->s->id);
    $orders = array_map(fn (array $cart, int $i): array => [...$cart, "key-{$i}-quota"], $carts, array_keys($carts));

    $results = Concurrency::driver('process')->run(placeOrderTasks($orders, 230_000));
    $counts = array_count_values(array_column($results, 'code'));

    // Khách đến sau: bị từ chối lúc trừ suất, lúc kiểm suất, hoặc thấy tổng đã về giá thường.
    expect($counts['ok'] ?? 0)->toBe(2)
        ->and(array_diff(array_keys($counts), ['ok', 'pricing.quota_exceeded', 'checkout.invalid', 'checkout.totals_changed']))->toBe([])
        ->and((int) DB::table('price_quotas')->value('sold'))->toBe(2)
        ->and((int) DB::table('price_quota_usages')->sum('quantity'))->toBe(2)
        ->and(DB::table('orders')->pluck('total_amount')->all())->toEqual([230_000, 230_000])
        ->and((int) DB::table('stock_levels')->where('variant_id', $this->s->id)->value('reserved'))->toBe(2);
});

it('một giỏ gửi đặt hàng 5 lần song song (khác key) → một đơn', function () {
    [$cart] = checkoutCarts(1, $this->s->id);
    $orders = array_map(fn (int $i): array => [...$cart, "same-cart-{$i}-key"], range(1, 5));

    $results = Concurrency::driver('process')->run(placeOrderTasks($orders, 330_000));

    expect(array_count_values(array_column($results, 'code')))->toEqualCanonicalizing(['cart.closed' => 4, 'ok' => 1])
        ->and((int) DB::table('orders')->count())->toBe(1);
});

/**
 * Mọi tiến trình chờ cùng một mốc giờ rồi mới chạy.
 *
 * @param  list<Closure(): array{code: string, details: array<string, mixed>}>  $tasks
 * @return list<Closure(): array{code: string, details: array<string, mixed>}>
 */
function startTogether(array $tasks): array
{
    $startAt = microtime(true) + 3;
    $together = [];
    foreach ($tasks as $task) {
        $together[] = static function () use ($task, $startAt): array {
            time_sleep_until(max($startAt, microtime(true) + 0.01));

            return $task();
        };
    }

    return $together;
}

/**
 * @param  list<int>  $orderIds
 * @return list<Closure(): array{code: string, details: array<string, mixed>}>
 */
function cancelOrderTasks(array $orderIds): array
{
    $tasks = [];
    foreach ($orderIds as $orderId) {
        $tasks[] = static function () use ($orderId): array {
            app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(OrderCommands::class)->cancel($orderId, 'Đổi ý', 'staff'));

            return ['code' => 'cancelled', 'details' => []];
        };
    }

    return $tasks;
}

/** @return Closure(): array{code: string, details: array<string, mixed>} */
function changePriceTask(int $variantId, int $amount): Closure
{
    return static function () use ($variantId, $amount): array {
        DB::table('prices')->where('variant_id', $variantId)->update(['amount' => $amount]);

        return ['code' => 'price', 'details' => []];
    };
}

it('hai khách cùng mua cái cuối cùng → một đơn, khách kia được báo hết hàng', function () {
    DB::table('stock_levels')->update(['on_hand' => 1]);
    $orders = array_map(fn (array $cart, int $i): array => [...$cart, "last-item-{$i}"], checkoutCarts(2, $this->s->id), [0, 1]);

    $codes = array_column(Concurrency::driver('process')->run(startTogether(placeOrderTasks($orders, 330_000))), 'code');

    // Khách thua bị từ chối lúc kiểm giỏ, hoặc lúc giữ hàng nếu cả hai cùng qua bước kiểm.
    expect(array_count_values($codes)['ok'] ?? 0)->toBe(1)
        ->and(array_values(array_diff($codes, ['ok'])))->toHaveCount(1)
        ->and(array_diff($codes, ['ok', 'inventory.insufficient_stock', 'checkout.invalid']))->toBe([])
        ->and((int) DB::table('orders')->count())->toBe(1)
        ->and((int) DB::table('stock_levels')->where('variant_id', $this->s->id)->value('reserved'))->toBe(1);
});

it('bấm đặt hàng 5 lần cùng một Idempotency-Key → một đơn; bấm lại sau đó nhận đúng đơn đã tạo', function () {
    [$cart] = checkoutCarts(1, $this->s->id);
    $orders = array_fill(0, 5, [...$cart, 'same-key-abcdef']);

    $codes = array_column(Concurrency::driver('process')->run(startTogether(placeOrderTasks($orders, 330_000))), 'code');
    $again = placeOrderTasks([[...$cart, 'same-key-abcdef']], 330_000)[0]();

    // Lần bấm trùng nhận lại đơn đã tạo, hoặc "đang xử lý" khi lần đầu chưa xong — không bao giờ là lỗi khác.
    expect(array_diff($codes, ['ok', 'idempotency.in_progress']))->toBe([])
        ->and($codes)->toContain('ok')
        ->and($again['code'])->toBe('ok')
        ->and((int) DB::table('orders')->count())->toBe(1);
});

it('chỉ chọn một trong hai món cùng giá rồi bấm đặt 4 lần khác key → một đơn, món chưa chọn ở lại giỏ', function () {
    DB::table('prices')->update(['amount' => 300_000]);
    [$cart] = checkoutCarts(1, $this->s->id);
    $key = new CartKey(...$cart);
    app(Carts::class)->addLine($key, $this->m->id, 1);
    $version = app(Carts::class)->selectOnly($key, [app(Carts::class)->view($key)->lines[0]->id])->version;
    $orders = array_map(fn (int $i): array => [...$cart, "partial-cart-{$i}"], range(1, 4));

    $codes = array_column(Concurrency::driver('process')->run(startTogether(placeOrderTasks($orders, 330_000, cartVersion: $version))), 'code');

    expect(array_count_values($codes))->toEqualCanonicalizing(['ok' => 1, 'checkout.cart_changed' => 3])
        ->and(DB::table('order_lines')->pluck('variant_id')->all())->toBe([$this->s->id])
        ->and(DB::table('cart_lines')->pluck('variant_id')->all())->toBe([$this->m->id]);
});

it('mã chỉ dùng một lần mỗi khách, một khách đặt 4 giỏ cùng lúc → đúng một đơn có giảm giá', function () {
    DB::table('stock_levels')->update(['on_hand' => 100]);
    C::promotion(['name' => 'Một lần mỗi khách', 'usage_limit_per_customer' => 1], ['MOTLAN' => 100]);
    $carts = checkoutCarts(4, $this->s->id);
    $orders = array_map(fn (array $cart, int $i): array => [...$cart, "per-customer-{$i}"], $carts, array_keys($carts));

    $codes = array_column(Concurrency::driver('process')->run(startTogether(placeOrderTasks($orders, 300_000, ['MOTLAN']))), 'code');

    expect(array_count_values($codes)['ok'] ?? 0)->toBe(1)
        ->and(array_diff($codes, ['ok', 'checkout.voucher_rejected', 'promotion.customer_limit_reached']))->toBe([])
        ->and((int) DB::table('promotion_customer_usages')->value('used_count'))->toBe(1)
        ->and((int) DB::table('vouchers')->value('used_count'))->toBe(1);
});

it('huỷ đơn cùng lúc khách khác đặt bằng cùng mã giảm giá → việc nào cũng xong, lượt dùng khớp số đơn còn lại', function () {
    DB::table('stock_levels')->update(['on_hand' => 100]);
    C::promotion(['name' => 'Giảm 10%'], ['CHUNG' => 100]);
    $seed = checkoutCarts(6, $this->s->id);
    foreach (placeOrderTasks(array_map(fn (array $cart, int $i): array => [...$cart, "seed-order-{$i}"], $seed, array_keys($seed)), 300_000, ['CHUNG']) as $place) {
        $place();
    }
    $cancelled = DB::table('orders')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
    // SKU khác: các đơn không xếp hàng nhau ở khoá tồn kho, chỉ còn gặp nhau ở mã và khuyến mãi.
    $carts = checkoutCarts(6, $this->m->id);
    $placing = placeOrderTasks(array_map(fn (array $cart, int $i): array => [...$cart, "new-order-{$i}"], $carts, array_keys($carts)), 210_000, ['CHUNG']);
    $tasks = [];
    foreach (array_map(null, $placing, cancelOrderTasks($cancelled)) as $pair) {
        array_push($tasks, ...$pair);
    }

    $codes = array_column(Concurrency::driver('process')->run(startTogether($tasks)), 'code');

    expect(array_count_values($codes))->toEqualCanonicalizing(['ok' => 6, 'cancelled' => 6])
        ->and((int) DB::table('vouchers')->value('used_count'))->toBe(6)
        ->and((int) DB::table('promotions')->value('usage_count'))->toBe(6)
        ->and((int) DB::table('promotions')->value('budget_used_amount'))->toBe(6 * 20_000);
});

it('giá đổi đúng lúc 6 khách đặt hàng → đơn nào cũng đúng tổng khách đã thấy, khách còn lại được báo tổng mới', function () {
    DB::table('stock_levels')->update(['on_hand' => 100]);
    $carts = checkoutCarts(6, $this->s->id);
    $tasks = placeOrderTasks(array_map(fn (array $cart, int $i): array => [...$cart, "price-race-{$i}"], $carts, array_keys($carts)), 330_000);
    array_splice($tasks, 3, 0, [changePriceTask($this->s->id, 350_000)]);

    $results = array_values(array_filter(Concurrency::driver('process')->run(startTogether($tasks)), fn (array $result): bool => $result['code'] !== 'price'));
    $rejected = array_values(array_filter($results, fn (array $result): bool => $result['code'] !== 'ok'));

    foreach ($rejected as $result) {
        expect($result['code'])->toBe('checkout.totals_changed')
            ->and($result['details'])->toBe(['expected_total' => 330_000, 'total' => 380_000, 'currency' => 'VND']);
    }
    expect(DB::table('orders')->where('total_amount', '!=', 330_000)->count())->toBe(0)
        ->and(DB::table('order_lines')->where('unit_amount', '!=', 300_000)->count())->toBe(0)
        ->and(DB::table('payments')->where('amount', '!=', 330_000)->count())->toBe(0)
        ->and((int) DB::table('orders')->count())->toBe(6 - count($rejected));
});
