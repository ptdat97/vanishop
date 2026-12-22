<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\PluginAssets;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Testing\StorefrontApiContract;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Testing\StorefrontEnricherContract;
use Plugin\TrackingPixels\Infrastructure\CartEventsEnricher;
use Plugin\TrackingPixels\Infrastructure\OrderEventsEnricher;
use Plugin\TrackingPixels\Infrastructure\ProductCardEventsEnricher;
use Plugin\TrackingPixels\Infrastructure\ProductEventsEnricher;
use Plugin\TrackingPixels\Infrastructure\SendServerPurchase;
use Plugin\TrackingPixels\Infrastructure\TrackingSettings;
use Plugin\TrackingPixels\TrackingPixelsServiceProvider;

require_once __DIR__.'/../../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    ['s' => $this->s] = C::store();
    $this->assets = storage_path('framework/testing/tracking-pixels-assets-'.uniqid());
    app()->instance(PluginAssets::class, new PluginAssets($this->assets, 'https://shop.test/plugins'));
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(PluginManager::class)->install(TrackingPixelsServiceProvider::ID);
        app(PluginManager::class)->enable(TrackingPixelsServiceProvider::ID);
    });
    app()->register(TrackingPixelsServiceProvider::class);
    $this->configure = fn (array $values) => app(CurrentContext::class)->runAs(ContextScope::system('test'), function () use ($values) {
        foreach ($values as $key => $value) {
            app(Settings::class)->set(TrackingPixelsServiceProvider::ID, $key, $value);
        }
    });
    $this->product = fn () => $this->get('/san-pham/'.$this->s->product->slug)->assertOk()->getContent();
    $this->placeOrder = function (array $cookies = []) {
        $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();

        return $this->withCredentials()->withUnencryptedCookies($cookies)->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => "tp-{$cart}"])->assertCreated();
    };
});

afterEach(fn () => File::deleteDirectory($this->assets));

// R26: enricher sự kiện (G41) chạy bộ contract test của Core; đã cấu hình mã để enricher có dữ liệu.
$configured = function (array $items): Closure {
    return function () use ($items): array {
        app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(Settings::class)->set(TrackingPixelsServiceProvider::ID, 'meta_pixel_id', '123456789012345'));

        return $items;
    };
};
$money = ['amount' => 100_000, 'currency' => 'VND'];
StorefrontEnricherContract::define('vani.tracking-pixels product', fn () => app(ProductEventsEnricher::class), items: $configured([
    ['id' => 1, 'name' => 'Áo', 'product_code' => 'A1', 'brand' => null, 'price' => ['min' => $money], 'options' => [],
        'variants' => [['sku' => 'A1-S', 'is_default' => true, 'price' => ['amount' => $money], 'option_values' => []]]],
]));
StorefrontEnricherContract::define('vani.tracking-pixels product_card', fn () => app(ProductCardEventsEnricher::class), items: $configured([
    ['id' => 1, 'name' => 'Áo', 'product_code' => 'A1', 'brand' => null, 'price' => ['min' => $money]],
    ['id' => 2, 'name' => 'Váy', 'product_code' => 'V1', 'brand' => ['name' => 'Vani'], 'price' => null],
]));
StorefrontEnricherContract::define('vani.tracking-pixels cart', fn () => app(CartEventsEnricher::class), items: $configured([
    ['id' => 'cart-a', 'currency' => 'VND', 'selected_subtotal' => $money, 'lines' => [
        ['variant_id' => 5, 'sku' => 'A1-S', 'quantity' => 1, 'selected' => true, 'unit_price' => $money, 'product' => ['name' => 'Áo', 'variant_label' => 'S']],
    ]],
    ['id' => 'cart-b', 'currency' => 'VND', 'selected_subtotal' => ['amount' => 0, 'currency' => 'VND'], 'lines' => []],
]));
StorefrontEnricherContract::define('vani.tracking-pixels order', fn () => app(OrderEventsEnricher::class), items: $configured([
    ['id' => 'order-a', 'number' => 'VS1', 'payment_method' => 'cod', 'total' => $money, 'tax_included' => $money, 'shipping_fee' => $money,
        'pricing' => ['vouchers' => []], 'lines' => [['sku' => 'A1-S', 'name' => 'Áo', 'unit_price' => $money, 'quantity' => 1]]],
]));

/**
 * @return array<string, array<string, mixed>> tên sự kiện => dữ liệu
 */
function trackedEvents(string $html): array
{
    preg_match_all('/<script type="application\/json" data-vani-track="([a-z_]+)">(.*?)<\/script>/s', $html, $matches, PREG_SET_ORDER);

    return collect($matches)->mapWithKeys(fn (array $match): array => [$match[1] => json_decode($match[2], true)])->all();
}

it('chưa cấu hình mã nào → không có script hay sự kiện', function () {
    expect(($this->product)())->not->toContain('vani-tracking-config')->not->toContain('data-vani-track')->not->toContain('data-vani-consent');
});

it('có mã: trang sản phẩm có cấu hình + view_item đúng giá; danh sách/tìm kiếm có view_item_list, search; thanh đồng ý mặc định', function () {
    ($this->configure)(['meta_pixel_id' => '123456789012345', 'ga4_measurement_id' => 'G-TEST1234']);

    $html = ($this->product)();
    expect($html)->toContain('id="vani-tracking-config"')->toContain('"meta":"123456789012345"')->toContain('"consent":"banner"')->toContain('data-vani-consent')
        ->and(trackedEvents($html)['view_item'])->toMatchArray(['currency' => 'VND', 'value' => 300000])
        ->and(trackedEvents($html)['view_item']['items'][0])->toMatchArray(['item_id' => $this->s->sku, 'price' => 300000, 'quantity' => 1])
        // GA4 item_variant: tổ hợp tuỳ chọn của SKU mặc định.
        ->and(trackedEvents($html)['view_item']['items'][0]['item_variant'])->toEndWith(' / '.$this->s->valueOf('size')->label());

    $search = trackedEvents($this->get('/tim-kiem?q=lua')->assertOk()->getContent());
    expect($search['search'])->toBe(['search_term' => 'lua'])->and($search)->toHaveKey('view_item_list');

    // Storefront ngoài (G41): cùng dữ liệu view_item qua enricher của sản phẩm.
    expect($this->getJson('/api/storefront/v1/products/'.$this->s->product->slug)->assertOk()->json('data.extensions')[TrackingPixelsServiceProvider::ID]['view_item'])
        ->toBe(trackedEvents($html)['view_item']);
});

it('CSP của storefront cho phép script Google và Meta', function () {
    expect($this->get('/')->assertOk()->headers->get('Content-Security-Policy-Report-Only'))
        ->toContain("script-src 'self' https://*.googletagmanager.com https://connect.facebook.net;")->not->toContain('unsafe-eval');
});

it('đồng ý theo cookie của công cụ khác: đủ tên và giá trị mới có quy tắc', function () {
    $rule = fn (): mixed => $this->getJson('/api/storefront/v1/x/vani-tracking-pixels/config')->assertOk()->json('data.config.consent_cookie');
    ($this->configure)(['ga4_measurement_id' => 'G-TEST1234', 'consent_mode' => 'custom', 'consent_cookie_name' => 'CookieConsent']);
    expect($rule())->toBeNull();

    ($this->configure)(['consent_cookie_value' => 'marketing:true']);
    expect($rule())->toBe(['name' => 'CookieConsent', 'value' => 'marketing:true']);

    ($this->configure)(['consent_mode' => 'banner']);
    expect($rule())->toBeNull();
});

it('trang thanh toán có begin_checkout; trang đơn có purchase với mã sự kiện, không lộ email/SĐT trong dữ liệu sự kiện', function () {
    ($this->configure)(['ga4_measurement_id' => 'G-TEST1234', 'consent_mode' => 'none']);
    $this->post('/gio-hang', ['variant_id' => $this->s->id]);
    expect(trackedEvents($this->get('/thanh-toan')->assertOk()->getContent())['begin_checkout']['items'][0])->toMatchArray(['item_id' => $this->s->sku, 'quantity' => 1]);

    $placed = ($this->placeOrder)();
    $order = Order::query()->withoutGlobalScopes()->latest('id')->first();
    $html = $this->withSession(["vani.orders.{$order->public_id}" => ['token' => $placed->json('data.access_token')]])->get("/don-hang/{$order->public_id}")->assertOk()->getContent();
    $purchase = trackedEvents($html)['purchase'];

    expect($purchase)->toMatchArray(['transaction_id' => $order->number, 'event_id' => "purchase-{$order->public_id}", 'currency' => 'VND', 'value' => 330000, 'payment_type' => 'cod'])
        ->and($purchase['items'][0]['item_variant'])->toEndWith(' / '.$this->s->valueOf('size')->label())
        ->and(json_encode($purchase))->not->toContain('Lan@Example.com')->not->toContain('0912');

    // Storefront ngoài (G41): đơn qua API có cùng `purchase` (một nguồn: enricher của đơn).
    expect($this->getJson("/api/storefront/v1/orders/{$order->public_id}", ['X-Vani-Order-Token' => $placed->json('data.access_token')])
        ->assertOk()->json('data.extensions')[TrackingPixelsServiceProvider::ID]['purchase'])->toBe($purchase);
});

it('storefront ngoài (G41): GET /config trả cấu hình, script dùng chung, chữ thanh đồng ý; giỏ/thẻ sản phẩm có dữ liệu sự kiện; không lộ khoá bí mật', function () {
    $pluginPath = dirname(__DIR__, 2);
    $config = fn () => StorefrontApiContract::assertResponse($this->getJson('/api/storefront/v1/x/vani-tracking-pixels/config'), $pluginPath, '/config', 'GET');
    StorefrontApiContract::assertRoutesDocumented($pluginPath);
    $config()->assertExactJson(['data' => ['config' => null, 'script_url' => null, 'consent_text' => 'Chúng tôi dùng cookie để đo hiệu quả quảng cáo và cải thiện trải nghiệm mua sắm.']]);
    expect($this->getJson('/api/storefront/v1/products/'.$this->s->product->slug)->json('data.extensions'))->not->toHaveKey(TrackingPixelsServiceProvider::ID);

    ($this->configure)(['meta_pixel_id' => '123456789012345', 'consent_text.vi' => 'Cho phép cookie?', 'meta_access_token' => 'secret-token', 'ga4_api_secret' => 'secret-ga4']);
    $response = $config()->assertJsonPath('data.config.meta', '123456789012345')->assertJsonPath('data.config.consent', 'banner')
        ->assertJsonPath('data.config.cookie', 'vani_consent')->assertJsonPath('data.consent_text', 'Cho phép cookie?');
    expect($response->json('data.script_url'))->toMatch('#/plugins/vani\.tracking-pixels/tracking\.[0-9a-f]+\.js$#')->and($response->getContent())->not->toContain('secret-');
    // Blade nạp cùng script và cùng cấu hình.
    expect(($this->product)())->toContain('src="'.$response->json('data.script_url').'"')->toContain(json_encode($response->json('data.config')));

    $card = collect($this->getJson('/api/storefront/v1/products')->assertOk()->json('data'))->firstWhere('id', $this->s->product_id);
    expect($card['extensions'][TrackingPixelsServiceProvider::ID]['item'])->toMatchArray(['item_name' => $card['name'], 'quantity' => 1]);

    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $cartUrl = '/api/storefront/v1/carts/'.$created->json('data.id');
    expect($this->getJson($cartUrl, $headers)->json('data.extensions'))->not->toHaveKey(TrackingPixelsServiceProvider::ID); // giỏ trống
    $this->postJson($cartUrl.'/lines', ['variant_id' => $this->s->id, 'quantity' => 2], $headers)->assertSuccessful();
    expect($this->getJson($cartUrl, $headers)->assertOk()->json('data.extensions')[TrackingPixelsServiceProvider::ID]['begin_checkout'])
        ->toMatchArray(['currency' => 'VND', 'value' => 600000])
        ->and($this->getJson($cartUrl, $headers)->json('data.extensions')[TrackingPixelsServiceProvider::ID]['begin_checkout']['items'][0])
        ->toMatchArray(['item_id' => $this->s->sku, 'price' => 300000, 'quantity' => 2]);
});

it('server-side: chỉ gửi khi bật và khách đã đồng ý cookie; job băm email/SĐT, cùng mã sự kiện với trình duyệt', function () {
    Queue::fake();
    ($this->configure)(['meta_pixel_id' => '123456789012345', 'meta_capi_enabled' => true, 'meta_access_token' => 'tok', 'ga4_measurement_id' => 'G-TEST1234', 'ga4_mp_enabled' => true, 'ga4_api_secret' => 'sec']);

    ($this->placeOrder)();
    Queue::assertNotPushed(SendServerPurchase::class); // chưa đồng ý (chế độ thanh đồng ý)

    ($this->placeOrder)([TrackingSettings::CONSENT_COOKIE => 'granted', '_ga' => 'GA1.1.111.222', '_fbp' => 'fb.1.2.3']);
    $order = Order::query()->withoutGlobalScopes()->latest('id')->first();
    Queue::assertPushed(SendServerPurchase::class, fn (SendServerPurchase $job): bool => $job->meta && $job->ga4
        && $job->purchase['event_id'] === "purchase-{$order->public_id}" && $job->purchase['browser']['fbp'] === 'fb.1.2.3');
    // Hàng đợi (kể cả failed_jobs) chỉ giữ giá trị đã băm, không có email/SĐT gốc.
    $payload = serialize(Queue::pushed(SendServerPurchase::class)->first());
    expect($payload)->not->toContain('lan@example.com')->not->toContain('912345678');

    Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1]), 'www.google-analytics.com/*' => Http::response('', 204)]);
    /** @var SendServerPurchase $job */
    $job = Queue::pushed(SendServerPurchase::class)->first();
    $job->handle(app(TrackingSettings::class));

    Http::assertSent(fn (mixed $request): bool => str_contains($request->url(), 'graph.facebook.com/v19.0/123456789012345/events')
        && $request['data'][0]['user_data']['em'] === [hash('sha256', 'lan@example.com')]
        && $request['data'][0]['user_data']['ph'] === [hash('sha256', '84912345678')]
        && $request['data'][0]['event_id'] === "purchase-{$order->public_id}" && $request['access_token'] === 'tok');
    Http::assertSent(fn (mixed $request): bool => str_contains($request->url(), 'mp/collect') && $request['client_id'] === '111.222' && $request['events'][0]['params']['transaction_id'] === $order->number);
});

it('nền tảng lỗi: job ném lỗi để thử lại, hết lượt thì dừng không ném', function () {
    ($this->configure)(['ga4_measurement_id' => 'G-TEST1234', 'ga4_mp_enabled' => true, 'ga4_api_secret' => 'sec']);
    Http::fake(['*' => Http::response('', 500)]);
    $purchase = ['event_id' => 'purchase-x', 'event_time' => 1, 'source_url' => '', 'transaction_id' => 'VN1', 'currency' => 'VND', 'value' => 1, 'tax' => 0, 'shipping' => 0,
        'payment_type' => 'cod', 'items' => [], 'customer' => SendServerPurchase::hashedCustomer(null, null, null), 'browser' => ['ip' => null, 'user_agent' => '', 'fbp' => null, 'fbc' => null, 'ga' => null]];

    $job = (new SendServerPurchase($purchase, false, true))->withFakeQueueInteractions();
    expect(fn () => $job->handle(app(TrackingSettings::class)))->toThrow(RuntimeException::class);

    $job->job->attempts = 3;
    $job->handle(app(TrackingSettings::class)); // lượt cuối: không ném
    Http::assertSentCount(2);
});

it('cấu hình: mã sai định dạng bị từ chối', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'settings.manage'])->create(), 'staff');

    $this->put('/admin/settings', ['namespace' => TrackingPixelsServiceProvider::ID, 'values' => ['ga4_measurement_id' => 'UA-123']])->assertSessionHasErrors('values.ga4_measurement_id');
    $this->put('/admin/settings', ['namespace' => TrackingPixelsServiceProvider::ID, 'values' => ['ga4_measurement_id' => 'G-ABCD1234']])->assertSessionHasNoErrors();
});

it('quyền cài đặt riêng của plugin (settings.plugin.vani.tracking-pixels) thuộc vai trò mẫu Marketing; có quyền này là sửa được', function () {
    $permission = 'settings.plugin.'.TrackingPixelsServiceProvider::ID;
    expect(app(PermissionRegistry::class)->preset(PermissionRegistry::PRESET_MARKETING))->toContain($permission)
        ->and(app(PermissionRegistry::class)->preset(PermissionRegistry::PRESET_CONTENT))->not->toContain($permission);

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', $permission])->create(), 'staff');
    $this->put('/admin/settings', ['namespace' => TrackingPixelsServiceProvider::ID, 'values' => ['ga4_measurement_id' => 'G-ABCD1234']])->assertSessionHasNoErrors();
    $this->put('/admin/settings', ['namespace' => 'core', 'values' => ['tax.calculator' => 'zero_tax']])->assertForbidden();
});
