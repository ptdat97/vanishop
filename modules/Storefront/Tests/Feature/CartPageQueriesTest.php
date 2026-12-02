<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Pricing\Contracts\PriceListSchedule;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Application\PageCache\BatchedPageCacheInvalidator;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Trang giỏ: giỏ, mã giảm giá và báo giá checkout cùng đọc một giỏ trong một request — giỏ chỉ được dựng một lần.
| Thêm vào giỏ: giá/tồn/SKU đã kiểm khi giữ chỗ dùng lại khi dựng giỏ. Trang sản phẩm (cache MISS): tồn mỗi SKU tra một lần.
*/

function cartQueryCounter(): Closure
{
    $queries = array_column(DB::getQueryLog(), 'query');

    return fn (string $table): int => count(array_filter($queries, fn (string $sql): bool => (bool) preg_match('/^select .* from "'.$table.'"/', $sql)));
}

it('trang giỏ dựng giỏ một lần: dòng giỏ, giá, tồn mỗi thứ một truy vấn', function () {
    ['s' => $s, 'm' => $m] = C::store();
    $this->post('/gio-hang', ['variant_id' => $s->id, 'quantity' => 1]);
    $this->post('/gio-hang', ['variant_id' => $m->id, 'quantity' => 2]);
    app()->forgetScopedInstances();

    DB::enableQueryLog();
    $this->get('/gio-hang')->assertOk()->assertSee('300.000');
    $queries = array_column(DB::getQueryLog(), 'query');
    $count = fn (string $table): int => count(array_filter($queries, fn (string $sql): bool => (bool) preg_match('/^select .* from "'.$table.'"/', $sql)));

    expect($count('cart_lines'))->toBe(1)
        ->and($count('carts'))->toBe(1)
        ->and($count('prices'))->toBe(1)
        ->and($count('stock_levels'))->toBe(1);
});

it('thêm vào giỏ đã có món: giá, tồn, SKU mỗi thứ một truy vấn', function () {
    ['s' => $s, 'm' => $m] = C::store();
    $this->post('/gio-hang', ['variant_id' => $s->id, 'quantity' => 1]);
    app()->forgetScopedInstances();

    DB::enableQueryLog();
    $this->post('/gio-hang', ['variant_id' => $m->id, 'quantity' => 2])->assertRedirect();
    $count = cartQueryCounter();

    expect($count('prices'))->toBe(1)
        ->and($count('stock_levels'))->toBe(1)
        ->and($count('variants'))->toBe(2); // SKU bán được + SKU không theo dõi tồn (thuộc phần đọc tồn)
});

it('trang sản phẩm khi giỏ có hàng (cache MISS): tồn của trang đọc một lần', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    ['s' => $s] = C::store();
    $this->post('/gio-hang', ['variant_id' => $s->id, 'quantity' => 1]);
    app()->forgetScopedInstances();

    DB::enableQueryLog();
    $this->get('/san-pham/'.$s->product->slug)->assertOk()->assertHeader('X-Vani-Cache', 'MISS');

    expect(cartQueryCounter()('stock_levels'))->toBe(1);
});

it('/_vani/phien: giỏ không đổi thì không dựng lại giỏ mini; thêm món và đổi giá (sau lô xoá cache) thấy ngay', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->getTimestamp(), 3600);
    ['s' => $s, 'm' => $m] = C::store();
    $sale = P::priceList(['type' => 'sale', 'priority' => 10, 'status' => 'inactive'], [$s->id => [250_000]]);
    $this->post('/gio-hang', ['variant_id' => $s->id, 'quantity' => 1]);
    $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    $session = function (): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $cart = $this->getJson('/_vani/phien')->assertOk()->json('cart');

        return [$cart, cartQueryCounter()('prices')];
    };

    [$first, $firstReads] = $session();
    [$second, $secondReads] = $session();
    expect($first['count'])->toBe(1)->and($first['subtotal']['amount'])->toBe(300_000)->and($firstReads)->toBe(1)
        ->and($second)->toBe($first)->and($secondReads)->toBe(0);

    $this->post('/gio-hang', ['variant_id' => $m->id, 'quantity' => 2]);
    expect($session()[0]['count'])->toBe(3);

    app(PriceListSchedule::class)->schedule($sale->id, null, null, true, 'sale');
    $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    expect($session()[0]['subtotal']['amount'])->toBe(650_000);
});

it('trang checkout và lượt tính lại báo giá: giỏ và khuyến mãi đang bật mỗi thứ tra một lần', function () {
    ['s' => $s] = C::store();
    $this->post('/gio-hang', ['variant_id' => $s->id, 'quantity' => 1]);
    $count = function (Closure $request): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $request();
        $queries = array_column(DB::getQueryLog(), 'query');

        return array_map(fn (string $pattern): int => count(array_filter($queries, fn (string $sql): bool => (bool) preg_match($pattern, $sql))),
            ['carts' => '/^select \* from "carts" where "public_id"/', 'promotions' => '/^select \* from "promotions" where "status"/']);
    };

    expect($count(fn () => $this->get('/thanh-toan')->assertOk()))->toBe(['carts' => 1, 'promotions' => 1])
        ->and($count(fn () => $this->post('/thanh-toan', [
            'contact' => ['full_name' => 'Nguyễn Thị Lan', 'phone' => '0912345678'],
            'shipping_address' => ['province_code' => '29', 'ward_code' => '70101065', 'street_line' => '12 Lê Lợi'],
            'shipping_method' => 'standard', 'payment_method' => 'cod', 'action' => 'quote',
        ], ['X-Vani-Checkout-View' => 'quote'])->assertOk()))->toBe(['carts' => 1, 'promotions' => 1]);
});

it('đặt hàng: giỏ dựng một lần (trong khoá), ô mã trống không ghi lại giỏ', function () {
    ['s' => $s] = C::store();
    $this->post('/gio-hang', ['variant_id' => $s->id, 'quantity' => 1]);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->post('/thanh-toan', [
        'contact' => ['full_name' => 'Nguyễn Thị Lan', 'phone' => '0912345678', 'email' => 'lan@example.com'],
        'shipping_address' => ['province_code' => '29', 'ward_code' => '70101065', 'street_line' => '12 Lê Lợi'],
        'shipping_method' => 'standard', 'payment_method' => 'cod', 'expected_total' => 330_000, 'idempotency_key' => 'native-order-0001',
    ])->assertRedirectContains('/don-hang/');
    $built = count(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $sql): bool => str_starts_with($sql, 'select * from "cart_lines"')));

    expect($built)->toBe(1)->and(cartQueryCounter()('prices'))->toBe(1);
});
