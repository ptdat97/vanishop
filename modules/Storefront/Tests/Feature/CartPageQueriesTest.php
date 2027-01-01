<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Cart\Contracts\Carts;
use Modules\Catalog\Application\Products\ProductLinkService;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Persistence\Models\LinkType;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Extension\Application\Hooks\HookManager;
use Modules\Extension\Contracts\Extensions;
use Modules\Inventory\Contracts\AvailabilityReader;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Contracts\PriceListSchedule;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Application\PageCache\BatchedPageCacheInvalidator;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Storefront\Contracts\Data\SlotView;
use Modules\Storefront\Contracts\StorefrontEnricher;
use Tests\Support\QueryLog;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Trang giỏ: giỏ, mã giảm giá và báo giá checkout cùng đọc một giỏ trong một request — giỏ chỉ được dựng một lần.
| Thêm vào giỏ: giá/tồn/SKU đã kiểm khi giữ chỗ dùng lại khi dựng giỏ. Trang sản phẩm (cache MISS): tồn mỗi SKU tra một lần.
*/

function cartQueryCounter(): Closure
{
    $queries = QueryLog::queries();

    return fn (string $table): int => count(array_filter($queries, fn (string $sql): bool => (bool) preg_match('/^select .* from "'.$table.'"/', $sql)));
}

// Giá và khuyến mãi được nhớ theo giây: request chạy vắt qua hai giây thì đọc lại, làm sai số truy vấn đếm được.
beforeEach(fn () => $this->freezeSecond());

it('trang giỏ dựng giỏ một lần: dòng giỏ, giá, tồn mỗi thứ một truy vấn', function () {
    ['s' => $s, 'm' => $m] = C::store();
    $this->post('/gio-hang', ['variant_id' => $s->id, 'quantity' => 1]);
    $this->post('/gio-hang', ['variant_id' => $m->id, 'quantity' => 2]);
    app()->forgetScopedInstances();

    DB::enableQueryLog();
    $this->get('/gio-hang')->assertOk()->assertSee('300.000');
    $queries = QueryLog::queries();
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

it('xóa dòng giỏ bằng AJAX không đọc lại cùng truy vấn', function () {
    ['s' => $s, 'm' => $m] = C::store();
    $added = $this->postJson('/gio-hang', ['items' => [['variant_id' => $s->id], ['variant_id' => $m->id, 'quantity' => 2]]])->assertOk()->json();
    $lineId = $added['cart']['lines'][0]['id'];
    $remainingLineId = $added['cart']['lines'][1]['id'];

    app()->forgetScopedInstances();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->postJson("/gio-hang/{$lineId}/xoa")->assertOk()
        ->assertJsonPath('count', 2)
        ->assertJsonPath('cart.lines.0.id', $remainingLineId)
        ->assertJsonPath('cart.lines.0.variant_id', $m->id)
        ->assertJsonPath('cart.subtotal.amount', 400_000);
    $queries = QueryLog::entries();
    $duplicates = collect($queries)
        ->groupBy(fn (array $query): string => serialize([$query['query'], $query['bindings']]))
        ->filter(fn (mixed $group): bool => $group->count() > 1)
        ->map(fn (mixed $group): string => $group->first()['query'])
        ->values();
    $count = cartQueryCounter();

    $this->assertDatabaseMissing('cart_lines', ['id' => $lineId]);
    $this->assertDatabaseHas('cart_lines', ['id' => $remainingLineId, 'variant_id' => $m->id]);
    expect($count('carts'))->toBe(1)
        ->and($count('prices'))->toBe(1)
        ->and($count('stock_levels'))->toBe(1)
        ->and($duplicates->all())->toBe([]);
});

it('sửa giỏ bằng AJAX có khuyến mãi tự động: không truy vấn nào lặp', function (string $action) {
    ['s' => $s, 'm' => $m] = C::store();
    C::promotion(['name' => 'Tự động'], []);
    $lineId = $this->postJson('/gio-hang', ['variant_id' => $s->id, 'quantity' => 1])->assertOk()->json('cart.lines.0.id');
    [$url, $body] = match ($action) {
        'add' => ['/gio-hang', ['variant_id' => $m->id, 'quantity' => 1]],
        'update' => ["/gio-hang/{$lineId}", ['quantity' => 2]],
        'select' => ['/gio-hang/chon', ['lines' => [$lineId]]],
    };

    app()->forgetScopedInstances();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $response = $this->postJson($url, $body, ['X-Vani-Cart-View' => 'page'])->assertOk();
    $duplicates = collect(QueryLog::entries())
        ->countBy(fn (array $query): string => serialize([$query['query'], $query['bindings']]))
        ->filter(fn (int $count): bool => $count > 1)
        ->keys()->map(fn (string $key): string => unserialize($key)[0])->values()->all();

    // Thêm món: kiểm giỏ còn mở, rồi khoá giỏ. SQLite không có FOR UPDATE nên hai câu trông giống nhau; MySQL thì khác nhau.
    expect($duplicates)->toBe($action === 'add' && DB::getDriverName() === 'sqlite' ? ['select * from "carts" where "public_id" = ? limit 1'] : [])
        ->and(cartQueryCounter()('carts'))->toBe($action === 'add' ? 2 : 1)
        ->and(cartQueryCounter()('promotions'))->toBe(1)
        ->and($response->json('voucher'))->toBeNull()
        ->and($response->json('page_html'))->toContain('data-');
})->with(['add', 'update', 'select']);

it('ô mã giảm giá: không truy vấn nào lặp, phản hồi theo mã vừa đổi', function (array $attached, array $body, int $status, array $expected, int $cartReads) {
    ['s' => $s] = C::store();
    C::promotion(['name' => 'Tự động'], []);
    C::promotion(['name' => 'Mã'], ['GIAM10' => null]);
    C::promotion(['name' => 'Mã khác'], ['GIAM20' => null]);
    $this->postJson('/gio-hang', ['variant_id' => $s->id, 'quantity' => 1])->assertOk();
    foreach ($attached as $code) {
        $this->postJson('/gio-hang/ma-giam-gia', ['code' => $code])->assertOk();
    }

    app()->forgetScopedInstances();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $response = $this->postJson('/gio-hang/ma-giam-gia', $body, ['X-Vani-Cart-View' => 'page'])->assertStatus($status);
    $duplicates = collect(QueryLog::entries())
        ->countBy(fn (array $query): string => serialize([$query['query'], $query['bindings']]))
        ->filter(fn (int $count): bool => $count > 1)
        ->keys()->map(fn (string $key): string => unserialize($key)[0])->values()->all();

    // Đổi được mã: một lần đọc thường và một lần khoá giỏ (SQLite không có FOR UPDATE nên hai câu trông giống nhau).
    expect(array_values(array_diff($duplicates, ['select * from "carts" where "public_id" = ? limit 1'])))->toBe([])
        ->and(cartQueryCounter()('carts'))->toBe($cartReads)
        ->and(cartQueryCounter()('promotions'))->toBeLessThanOrEqual(2); // tự động + theo voucher
    if ($status === 200) {
        expect(array_column($response->json('voucher.codes') ?? [], 'code'))->toBe($expected);
    }
    expect(json_decode((string) DB::table('carts')->value('voucher_codes'), true) ?? [])->toBe($expected);
})->with([
    'áp mã' => [[], ['code' => 'GIAM10'], 200, ['GIAM10'], 2],
    'mã sai' => [[], ['code' => 'KHONGCO'], 422, [], 1],
    'đổi mã' => [['GIAM10'], ['code' => 'GIAM20', 'replace' => 'GIAM10'], 200, ['GIAM20'], 2],
    'bỏ một mã' => [['GIAM10'], ['remove' => 'GIAM10'], 200, [], 2],
    'bỏ hết' => [['GIAM10'], ['code' => ''], 200, [], 2],
]);

it('đổi mã khi tab khác vừa sửa giỏ: giỏ dựng mới, không dùng bản cũ', function () {
    ['s' => $s] = C::store();
    C::promotion(['name' => 'Mã'], ['GIAM10' => null]);
    app(CurrentContext::class)->set(new ContextScope(Actor::guest(), 'vi'));
    $carts = app(Carts::class);
    $key = $carts->create('VND')->key;
    $carts->addLine($key, $s->id, 1);
    $carts->view($key);
    DB::table('cart_lines')->update(['quantity' => 3]);
    DB::table('carts')->increment('lock_version');

    $view = $carts->setVoucherCodes($key, ['GIAM10']);

    expect($view->itemCount)->toBe(3)->and($view->voucherCodes)->toBe(['GIAM10'])->and($carts->view($key)->itemCount)->toBe(3);
});

it('đổi số lượng và thêm vào giỏ bằng AJAX (khách đăng nhập): dựng giỏ một lần, không đọc lại giỏ của khách', function (string $action) {
    H::fakeOtp();
    ['s' => $s, 'm' => $m] = C::store();
    H::webLogin($this);
    $lineId = $this->postJson('/gio-hang', ['variant_id' => $s->id, 'quantity' => 1])->assertOk()->json('cart.lines.0.id');

    app()->forgetScopedInstances();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $response = $action === 'update'
        ? $this->postJson("/gio-hang/{$lineId}", ['quantity' => 3])
        : $this->postJson('/gio-hang', ['variant_id' => $m->id, 'quantity' => 2]);
    $queries = QueryLog::queries();
    $count = fn (string $pattern): int => count(array_filter($queries, fn (string $sql): bool => (bool) preg_match($pattern, $sql)));

    $response->assertOk()->assertJsonPath('count', 3)
        ->assertJsonPath('change.action', 'add')->assertJsonPath('change.quantity', 2);
    expect($count('/^select \* from "cart_lines" where "cart_lines"."cart_id"/'))->toBe(1)
        ->and($count('/^select \* from "products"/'))->toBe(1)
        ->and($count('/^select .* from "prices"/'))->toBe(1)
        ->and($count('/^select \* from "carts" where "customer_id"/'))->toBe(1);
})->with(['update', 'add']);

it('trang sản phẩm khi giỏ có hàng (cache MISS): tồn của trang đọc một lần', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    ['s' => $s] = C::store();
    $this->post('/gio-hang', ['variant_id' => $s->id, 'quantity' => 1]);
    app()->forgetScopedInstances();

    DB::enableQueryLog();
    $this->get('/san-pham/'.$s->product->slug)->assertOk()->assertHeader('X-Vani-Cache', 'MISS');

    expect(cartQueryCounter()('stock_levels'))->toBe(1);
});

it('trang sản phẩm khi tắt cache vẫn gộp lần đọc tồn của plugin trong cùng request', function () {
    config(['vanishop.storefront.page_cache.mode' => 'off']);
    ['s' => $s] = C::store();
    $slug = $s->product->slug;

    app(HookManager::class)->onSlot('vani.storefront.pdp.after_price', function (array $product): ?SlotView {
        app(AvailabilityReader::class)->forVariants(array_map('intval', array_column($product['variants'], 'id')));

        return null;
    });
    app()->forgetScopedInstances();
    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->get('/san-pham/'.$slug)->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    expect(cartQueryCounter()('stock_levels'))->toBe(1);
});

it('Storefront API sản phẩm khi tắt cache vẫn gộp lần đọc tồn của plugin trong cùng request', function () {
    config(['vanishop.storefront.page_cache.mode' => 'off']);
    ['s' => $s] = C::store();
    app(Extensions::class)->contribute(StorefrontEnricher::TAG, StockReadingProductEnricher::class, 'vani.cod');
    app()->forgetScopedInstances();
    DB::flushQueryLog();
    DB::enableQueryLog();

    $response = $this->getJson('/api/storefront/v1/products/'.$s->product->slug)->assertOk();
    expect($response->json('data.extensions'))->toBe(['vani.cod' => ['read' => true]]);

    expect(cartQueryCounter()('stock_levels'))->toBe(1);
});

it('trang sản phẩm cache off không đọc lại session mới', function () {
    config(['vanishop.storefront.page_cache.mode' => 'off', 'session.driver' => 'database']);
    ['s' => $s] = C::store();
    $existingSessions = DB::table('sessions')->count();
    app()->forgetScopedInstances();
    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->get('/san-pham/'.$s->product->slug)->assertOk();
    $sessionReads = count(array_filter(QueryLog::entries(), fn (array $query): bool => (bool) preg_match('/^select .* from "sessions"/', $query['query'])));

    expect($sessionReads)->toBe(1)
        ->and(DB::table('sessions')->count())->toBe($existingSessions + 1);
});

it('trang sản phẩm không tải lại quan hệ SKU và giỏ khách đang mở', function () {
    H::fakeOtp();
    ['s' => $s] = C::store();
    $this->post('/gio-hang', ['variant_id' => $s->id, 'quantity' => 1])->assertRedirect();
    $customer = H::webLogin($this);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get('/san-pham/'.$s->product->slug)->assertOk();
    $queries = QueryLog::entries();
    $productTranslationReads = count(array_filter($queries, fn (array $query): bool => str_contains($query['query'], 'from "product_translations"')
        && str_contains($query['query'], '"product_translations"."product_id" in ('.$s->product_id.')')));
    $customerCartReads = count(array_filter($queries, fn (array $query): bool => str_contains($query['query'], 'from "carts" where "customer_id"')
        && in_array($customer->id, $query['bindings'], true)));
    $duplicateQueries = collect($queries)
        ->countBy(fn (array $query): string => serialize([$query['query'], $query['bindings']]))
        ->filter(fn (int $count): bool => $count > 1)
        ->all();

    expect($productTranslationReads)->toBe(1)
        ->and($customerCartReads)->toBe(1)
        ->and($duplicateQueries)->toBe([]);
});

it('không trả SKU ngừng bán khi tái sử dụng biến thể đã nạp ở trang chi tiết', function () {
    ['s' => $s] = C::store();
    $s->update(['status' => 'inactive']);
    $catalog = app(CatalogReader::class);
    $catalog->productDetail($s->product->slug, 'vi', now()->getTimestamp());

    expect($catalog->sellableVariants([$s->id], 'vi', now()->getTimestamp()))->toBe([]);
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
        $queries = QueryLog::queries();

        return array_map(fn (string $pattern): int => count(array_filter($queries, fn (string $sql): bool => (bool) preg_match($pattern, $sql))),
            ['carts' => '/^select \* from "carts" where "public_id"/', 'promotions' => '/^select \* from "promotions" where "status"/']);
    };

    expect($count(fn () => $this->get('/thanh-toan')->assertOk()))->toBe(['carts' => 1, 'promotions' => 1])
        ->and($count(fn () => $this->post('/thanh-toan', [
            'contact' => ['full_name' => 'Nguyễn Thị Lan', 'phone' => '0912345678'],
            'shipping_address' => ['region_code' => '29', 'city_code' => '70101065', 'street_line' => '12 Lê Lợi'],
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
        'shipping_address' => ['region_code' => '29', 'city_code' => '70101065', 'street_line' => '12 Lê Lợi'],
        'shipping_method' => 'standard', 'payment_method' => 'cod', 'expected_total' => 330_000, 'idempotency_key' => 'native-order-0001',
    ])->assertRedirectContains('/don-hang/');
    $built = count(array_filter(QueryLog::queries(), fn (string $sql): bool => str_starts_with($sql, 'select * from "cart_lines"')));

    expect($built)->toBe(1)->and(cartQueryCounter()('prices'))->toBe(1);
});

it('Storefront API: xem giỏ và tính báo giá đọc giỏ, khuyến mãi đang bật một lần như trang giỏ/checkout', function (string $endpoint) {
    ['s' => $s] = C::store();
    C::promotion(['name' => 'Tự động'], []);
    C::promotion(['name' => 'Mã'], ['GIAM10' => null]);
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $cart = $created->json('data.id');
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $s->id, 'quantity' => 1], $headers)->assertOk();
    $this->putJson("/api/storefront/v1/carts/{$cart}/vouchers", ['codes' => ['GIAM10']], $headers)->assertOk();

    app()->forgetScopedInstances();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $response = $endpoint === 'cart'
        ? $this->getJson("/api/storefront/v1/carts/{$cart}", $headers)
        : $this->postJson("/api/storefront/v1/checkout/{$cart}/quote", [], $headers);
    $queries = QueryLog::entries();
    $duplicates = collect($queries)
        ->countBy(fn (array $query): string => serialize([$query['query'], $query['bindings']]))
        ->filter(fn (int $count): bool => $count > 1)
        ->keys()->map(fn (string $key): string => unserialize($key)[0])->values()->all();
    $count = cartQueryCounter();

    $response->assertOk();
    expect($count('carts'))->toBe(1)
        ->and($count('promotions'))->toBe(1)
        ->and($duplicates)->toBe([]);
})->with(['cart', 'quote']);

/** Plugin giả đọc tồn các SKU của trang sản phẩm như Preorder/ScarcitySignals. */
final class StockReadingProductEnricher implements StorefrontEnricher
{
    public function resource(): string
    {
        return 'product';
    }

    public function enrich(array $items, string $locale): array
    {
        $result = [];
        foreach ($items as $item) {
            app(AvailabilityReader::class)->forVariants(array_map('intval', array_column((array) $item['variants'], 'id')));
            $result[$item['id']] = ['read' => true];
        }

        return $result;
    }
}

it('trang sản phẩm: giá và tồn của sản phẩm chính với sản phẩm liên kết tra chung một lượt', function () {
    ['s' => $s, 'brand' => $brand, 'location' => $location] = C::store();
    [$skirt] = P::variants(T::product($brand->id, ['name' => 'Chân váy xoè']), ['F']);
    P::priceList(['code' => 'vay'], [$skirt->id => [210_000]]);
    I::stock($location, $skirt->id, 5);
    T::seed(fn () => app(ProductLinkService::class)->link($s->product, LinkType::factory()->create(['code' => 'similar']), [$skirt->product->product_code], oneWay: true));
    app()->forgetScopedInstances();

    DB::enableQueryLog();
    $this->get("/san-pham/{$s->product->slug}")->assertOk()->assertSee('Chân váy xoè')->assertSee('210.000')->assertSee('300.000');

    expect(cartQueryCounter()('prices'))->toBe(1)->and(cartQueryCounter()('stock_levels'))->toBe(1);
});
