<?php

use Illuminate\Support\HtmlString;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as Catalog;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as Checkout;
use Modules\Extension\Application\Hooks\HookManager;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Extension\Testing\DemoContentContract;
use Modules\Extension\Testing\FakeDemoStore;
use Modules\Extension\Testing\StorefrontApiContract;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as Inventory;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as Pricing;
use Modules\Promotion\Contracts\ManagedPromotions;
use Modules\Promotion\Persistence\Models\Promotion;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\StoreClock;
use Plugin\Bundles\Application\Bundles;
use Plugin\Bundles\BundlesServiceProvider;
use Plugin\Bundles\Database\BundlesDemoContent;
use Plugin\Bundles\Persistence\Bundle;
use Tests\TestCase;

require_once dirname(__DIR__, 5).'/modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    Catalog::seed(function () {
        $plugins = app(PluginManager::class);
        $plugins->install(BundlesServiceProvider::ID);
        $plugins->enable(BundlesServiceProvider::ID);
    });
    app()->register(BundlesServiceProvider::class);
    app(PluginActivation::class)->flush();
});

function bundleProducts(): array
{
    ['s' => $shirt, 'm' => $lowStockShirt, 'location' => $warehouse] = Checkout::store();
    Inventory::stock($warehouse, $lowStockShirt->id, 1);

    $skirtProduct = Catalog::product(null, ['name' => 'Chân váy', 'slug' => 'chan-vay']);
    [$skirt, $unpricedSkirt] = Pricing::variants($skirtProduct);
    Inventory::stock($warehouse, $skirt->id, 10);
    Inventory::stock($warehouse, $unpricedSkirt->id, 10);
    Pricing::priceList([], [$skirt->id => [150_000]]);

    return [$shirt, $lowStockShirt, $skirt, $unpricedSkirt];
}

function bundlePayload(int $firstProduct, int $secondProduct): array
{
    return [
        'name' => 'Bộ công sở', 'slug' => 'bo-cong-so', 'description' => 'Hai áo và một chân váy.',
        'discount_percent' => 10, 'active' => true,
        'items' => [['product_id' => $firstProduct, 'quantity' => 2], ['product_id' => $secondProduct, 'quantity' => 1]],
    ];
}

function manageBundles(TestCase $test): void
{
    $test->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'bundles.view', 'bundles.manage', 'media.view', 'promotion.view', 'storefront.manage'])->create(), 'staff');
}

it('seed từng combo mẫu đủ sản phẩm và tạo khuyến mãi đúng một lần', function () {
    $shirt = Catalog::product(null, ['product_code' => 'VS-DSC6826']);
    $skirt = Catalog::product(null, ['product_code' => 'VS-DSC7406']);
    $blouse = Catalog::product(null, ['product_code' => 'VS-DTT9540']);
    $trousers = Catalog::product(null, ['product_code' => 'VS-VNQ9889']);
    $products = ['VS-DSC6826' => $shirt->id, 'VS-DSC7406' => $skirt->id, 'VS-DTT9540' => $blouse->id, 'VS-VNQ9889' => $trousers->id];

    app(BundlesDemoContent::class)->seed(new FakeDemoStore($products));
    $office = Bundle::query()->sole();
    expect($office->slug)->toBe('set-cong-so');
    expect($office->requirement())->toBe([$shirt->id => 1, $skirt->id => 1]);

    $cardigan = Catalog::product(null, ['product_code' => 'VS-VNQ7102']);
    app(BundlesDemoContent::class)->seed(new FakeDemoStore([...$products, 'VS-VNQ7102' => $cardigan->id]));
    $this->assertDatabaseCount('plg_bundles', 2);
    $this->assertModelExists($office);
    expect(app(ManagedPromotions::class)->ids(BundlesServiceProvider::ID))->toHaveCount(2);
});

it('lưu, sửa và xoá combo cùng khuyến mãi được quản lý trong Admin', function () {
    skipOnMysqlSearch();
    [$first, , $second] = bundleProducts();
    manageBundles($this);
    $payload = bundlePayload($first->product_id, $second->product_id);

    $this->getJson(route('admin.plugins.vani-bundles.products', ['q' => 'Chân váy']))
        ->assertJsonPath('data.0.value', (string) $second->product_id);
    $this->post(route('admin.plugins.vani-bundles.store'), [
        ...$payload, 'ends_at' => '2030-01-01T12:00',
    ])->assertSessionHasNoErrors();
    $bundle = Bundle::query()->sole();
    $promotion = Promotion::query()->where('managed_by', BundlesServiceProvider::ID)->sole();
    expect($promotion->action_config)->toBe(['items' => [$first->product_id => 2, $second->product_id => 1], 'basis_points' => 1000]);

    $this->get(route('admin.plugins.vani-bundles.index'))->assertInertia(fn (Assert $page) => $page->component('Bundles::Index')
        ->where('navigation', fn (mixed $items) => collect($items)->pluck('group', 'key')->get('bundles') === 'catalog')
        ->where('urls.media', route('admin.media.index'))
        ->where('bundleUrls.create', route('admin.plugins.vani-bundles.create'))
        ->where('bundleUrls.storefront', route('storefront.p.vani-bundles.index'))
        ->has('bundles.0.period', 1)
        ->where('bundles.0.promotion_url', route('admin.promotion.promotions.edit', $promotion)));
    $this->get(route('admin.plugins.vani-bundles.edit', $bundle))->assertInertia(fn (Assert $page) => $page->component('Bundles::Form')
        ->where('urls.media', route('admin.media.index'))
        ->where('bundleUrls.save', route('admin.plugins.vani-bundles.update', $bundle))
        ->where('bundle.items.0.quantity', 2)
        ->where('bundle.ends_at', '2030-01-01T12:00'));
    $this->get(route('admin.promotion.promotions.edit', $promotion))->assertInertia(fn (Assert $page) => $page
        ->where('promotion.managed.url', route('admin.plugins.vani-bundles.edit', $bundle))
        ->where('promotion.action_config.basis_points', 1000));

    $this->put(route('admin.plugins.vani-bundles.update', $bundle), [
        ...$payload, 'discount_percent' => 20, 'active' => false, 'items' => array_reverse($payload['items']),
    ])->assertSessionHasNoErrors();
    expect($promotion->fresh()->action_config['basis_points'])->toBe(2000);
    expect($promotion->fresh()->status)->toBe('inactive');
    expect($bundle->items()->first()->product_id)->toBe($second->product_id);

    $this->delete(route('admin.plugins.vani-bundles.destroy', $bundle))->assertRedirect(route('admin.plugins.vani-bundles.index'));
    $this->assertModelMissing($bundle);
    $this->assertModelMissing($promotion);
});

it('giữ nguyên dữ liệu khi lịch, ảnh hoặc sản phẩm trong combo không hợp lệ', function () {
    [$first, , $second] = bundleProducts();
    manageBundles($this);
    $payload = bundlePayload($first->product_id, $second->product_id);
    $url = route('admin.plugins.vani-bundles.store');

    $this->post($url, [...$payload, 'starts_at' => '2030-01-01T12:00', 'ends_at' => '2030-01-01T12:00'])
        ->assertSessionHasErrors('ends_at');
    $this->post($url, [...$payload, 'image_media_id' => 999999])->assertSessionHasErrors('image_media_id');
    $this->post($url, [...$payload, 'items' => [$payload['items'][0], ['product_id' => 999999, 'quantity' => 1]]])
        ->assertSessionHasErrors('items.1.product_id');
    $this->assertDatabaseCount('plg_bundles', 0);
    expect(app(ManagedPromotions::class)->ids(BundlesServiceProvider::ID))->toBe([]);
});

it('chặn lưu và tìm sản phẩm khi nhân viên chỉ có quyền xem combo', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'bundles.view'])->create(), 'staff');

    $this->get(route('admin.plugins.vani-bundles.index'))->assertInertia(fn (Assert $page) => $page
        ->where('can.manage', false)->where('urls.media', null));
    $this->getJson(route('admin.plugins.vani-bundles.products'))->assertForbidden();
    $this->post(route('admin.plugins.vani-bundles.store'))->assertForbidden();
});

it('trang Combo liệt kê combo đang chạy; slot trước và sau danh sách cho plugin chèn nội dung bằng code', function () {
    [$shirt, , $skirt] = bundleProducts();
    manageBundles($this);
    $this->get('/en/bundles')->assertOk()->assertSee('Product bundles')->assertSee('There are no bundles on this page.');

    $payload = bundlePayload($shirt->product_id, $skirt->product_id);
    $store = route('admin.plugins.vani-bundles.store');
    $this->post($store, $payload)->assertSessionHasNoErrors();
    $this->post($store, [...$payload, 'slug' => 'combo-tat', 'name' => 'Combo đã tắt', 'active' => false])->assertSessionHasNoErrors();
    $this->post($store, [...$payload, 'slug' => 'combo-tuong-lai', 'name' => 'Combo tương lai', 'starts_at' => '2030-01-01T12:00'])->assertSessionHasNoErrors();

    app(HookManager::class)->onSlot('vani.bundles.page.before_list', fn () => new HtmlString('<p>Phối đồ trong tuần</p>'));
    app(HookManager::class)->onSlot('vani.bundles.page.after_list', fn () => new HtmlString('<p>Hướng dẫn chọn size</p>'));

    $this->get('/combo')->assertOk()
        ->assertSeeInOrder(['Phối đồ trong tuần', 'data-vani-bundle-form', 'Hướng dẫn chọn size'], false)
        ->assertSee('Bộ công sở')->assertDontSee('Combo đã tắt')->assertDontSee('Combo tương lai');
    $pluginPath = dirname(__DIR__, 2);
    StorefrontApiContract::assertRoutesDocumented($pluginPath);
    StorefrontApiContract::assertResponse($this->getJson('/api/storefront/v1/x/vani-bundles/bundles'), $pluginPath, '/bundles', 'GET')
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Bộ công sở');
    // ?product= (G20): combo chứa sản phẩm, cùng nguồn với khung "Mua trọn bộ" ở PDP.
    StorefrontApiContract::assertResponse($this->getJson('/api/storefront/v1/x/vani-bundles/bundles?product='.$shirt->product_id), $pluginPath, '/bundles', 'GET')
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'bo-cong-so')->assertJsonPath('meta.has_next_page', false);
    $this->getJson('/api/storefront/v1/x/vani-bundles/bundles?product='.Catalog::product(null, ['slug' => 'ngoai-combo'])->id)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/storefront/v1/x/vani-bundles/bundles?product=abc')->assertUnprocessable()->assertJsonPath('error.code', 'validation.failed');
    $this->get(route('storefront.product', $shirt->product->slug))->assertSee(route('storefront.p.vani-bundles.index'), false);
});

it('phân trang combo theo thứ tự đã lưu', function () {
    [$shirt, , $skirt] = bundleProducts();
    $payload = bundlePayload($shirt->product_id, $skirt->product_id);
    Catalog::seed(function () use ($payload): void {
        $bundles = app(Bundles::class);
        foreach (range(9, 1) as $position) {
            $bundles->save([
                ...$payload, 'slug' => 'set-'.$position, 'name' => "Bộ phối số {$position}",
                'image_media_id' => null, 'position' => $position, 'starts_at' => null, 'ends_at' => null,
            ]);
        }
    });

    $this->get('/combo')->assertOk()->assertSeeInOrder(['Bộ phối số 1', 'Bộ phối số 8'])
        ->assertDontSee('Bộ phối số 9')->assertSee('rel="next"', false);
    $this->get('/combo?page=2')->assertOk()->assertSee('Bộ phối số 9')
        ->assertDontSee('Bộ phối số 8')->assertSee('rel="prev"', false)->assertDontSee('rel="next"', false);
});

it('hiện combo đang chạy trên PDP và block Combo ở trang chủ với giá từ SKU đủ hàng', function () {
    [$shirt, $lowStockShirt, $skirt, $unpricedSkirt] = bundleProducts();
    manageBundles($this);
    $this->travelTo(now()->setDate(2026, 11, 23)->setTime(8, 0));
    $payload = bundlePayload($shirt->product_id, $skirt->product_id);
    $this->post(route('admin.plugins.vani-bundles.store'), $payload)->assertSessionHasNoErrors();
    $bundle = Bundle::query()->sole();
    for ($position = 1; $position <= 6; $position++) {
        $this->post(route('admin.plugins.vani-bundles.store'), [
            ...$payload, 'slug' => 'sap-chay-'.$position, 'name' => 'Combo sắp chạy', 'position' => $position,
            'starts_at' => '2030-01-01T12:00',
        ])->assertSessionHasNoErrors();
    }
    $bundle->update(['position' => 7]);

    $this->put(route('admin.storefront.builder.update'), ['blocks' => [[
        'type' => 'bundle', 'config' => ['bundle' => (string) $bundle->id, 'title' => 'Phối đồ'],
    ]]])->assertSessionHasNoErrors();
    $this->get('/')->assertOk()->assertSee('data-block="bundle"', false)->assertSee('data-vani-bundle-total data-vani-amount="675000"', false);

    $pdp = route('storefront.product', $shirt->product->slug);
    $response = $this->get($pdp)->assertOk()
        ->assertSee('data-vani-bundles', false)
        ->assertSee('data-vani-bundle-total data-vani-amount="675000"', false)
        ->assertSee('name="items[0][quantity]" value="2"', false)
        ->assertDontSee('Combo sắp chạy');
    $html = $response->getContent();
    expect($html)->toMatch('/<option value="'.$lowStockShirt->id.'"\s+disabled/')
        ->and($html)->not->toContain('<option value="'.$unpricedSkirt->id.'"');
    expect(substr_count($html, 'data-vani-bundle-form'))->toBe(1);
    expect(substr_count($html, (string) app(PluginDirectory::class)->asset(BundlesServiceProvider::ID, 'bundles.js')))->toBe(1);

    Catalog::seed(fn () => app(Settings::class)->set('core', 'storefront.price_visibility', 'members'));
    $this->get($pdp)->assertDontSee('data-vani-bundle-total', false);
    Catalog::seed(fn () => $skirt->product->update(['status' => 'archived']));
    $this->get($pdp)->assertDontSee('data-vani-bundle-form', false);
});

it('chỉ giảm giá cho phần mua đủ bộ từ nhiều SKU và ghi nhận mức giảm trên đơn', function () {
    app(Settings::class)->set('vani.shipping-flat-rate', 'fee', 30_000);
    [$shirt, $lowStockShirt, $skirt] = bundleProducts();
    manageBundles($this);
    $this->post(route('admin.plugins.vani-bundles.store'), bundlePayload($shirt->product_id, $skirt->product_id))->assertSessionHasNoErrors();

    $cart = route('storefront.cart.add');
    $this->post($cart, ['items' => [
        ['variant_id' => $shirt->id, 'quantity' => 2], ['variant_id' => $lowStockShirt->id, 'quantity' => 1],
    ]])->assertRedirect(route('storefront.cart'));
    $this->get(route('storefront.checkout'))->assertViewHas('quote', fn (array $quote): bool => $quote['discount']['amount'] === 0);
    $added = $this->postJson($cart, ['variant_id' => $skirt->id])->assertOk()
        ->assertJsonPath('count', 4)->assertJsonPath('voucher', null);
    expect($added->json('html'))->toContain('−65.000 ₫');
    $this->get(route('storefront.cart'))->assertSee('−65.000 ₫');
    $this->postJson(route('storefront.cart.select'), ['lines' => [
        $added->json('cart.lines.0.id'), $added->json('cart.lines.1.id'),
    ]])->assertOk();
    $this->get(route('storefront.cart'))->assertDontSee('−65.000 ₫');
    $this->postJson(route('storefront.cart.select'), ['lines' => array_column($added->json('cart.lines'), 'id')])->assertOk();
    $this->get(route('storefront.checkout'))->assertViewHas('quote', fn (array $quote): bool => $quote['discount']['amount'] === 65_000);

    $this->post(route('storefront.checkout.store'), Checkout::orderPayload([
        'expected_total' => 915_000, 'idempotency_key' => 'bundle-checkout-01',
    ]))->assertSessionHasNoErrors();
    $order = Order::query()->withoutGlobalScopes()->sole();
    expect($order->discount_amount)->toBe(65_000);
    $this->assertDatabaseHas('promotion_usages', ['order_id' => $order->id, 'discount_amount' => 65_000]);
});

it('danh sách combo và ưu đãi trên giỏ cùng bắt đầu và kết thúc đúng giờ đã lưu', function () {
    $this->freezeSecond();
    [$shirt, , $skirt] = bundleProducts();
    manageBundles($this);
    $startsAt = now()->addMinutes(2)->startOfMinute();
    $endsAt = $startsAt->copy()->addMinutes(10);
    $this->post(route('admin.plugins.vani-bundles.store'), [
        ...bundlePayload($shirt->product_id, $skirt->product_id),
        'starts_at' => StoreClock::toInput($startsAt), 'ends_at' => StoreClock::toInput($endsAt),
    ])->assertSessionHasNoErrors();
    $this->postJson(route('storefront.cart.add'), ['items' => [
        ['variant_id' => $shirt->id, 'quantity' => 2], ['variant_id' => $skirt->id, 'quantity' => 1],
    ]])->assertOk();

    $api = '/api/storefront/v1/x/vani-bundles/bundles';
    $this->getJson($api)->assertOk()->assertJsonCount(0, 'data');
    $this->get(route('storefront.checkout'))->assertViewHas('quote', fn (array $quote): bool => $quote['discount']['amount'] === 0);

    $this->travelTo($startsAt);
    $this->getJson($api)->assertOk()->assertJsonPath('data.0.slug', 'bo-cong-so');
    $this->get(route('storefront.checkout'))->assertViewHas('quote', fn (array $quote): bool => $quote['discount']['amount'] === 75_000);

    $this->travelTo($endsAt);
    $this->getJson($api)->assertOk()->assertJsonCount(0, 'data');
    $this->get(route('storefront.checkout'))->assertViewHas('quote', fn (array $quote): bool => $quote['discount']['amount'] === 0);
});

it('khi khách bớt món, tính lại ưu đãi theo số lượng của combo lúc đặt đơn', function () {
    Checkout::autoConfirmCod();
    app(Settings::class)->set('vani.shipping-flat-rate', 'fee', 0);
    [$shirt, , $skirt] = bundleProducts();
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'bundles.manage', 'orders.manage', 'orders.cancel'])->create(), 'staff');
    $payload = bundlePayload($shirt->product_id, $skirt->product_id);
    $this->post(route('admin.plugins.vani-bundles.store'), $payload)->assertSessionHasNoErrors();
    $bundle = Bundle::query()->sole();
    $promotionId = app(ManagedPromotions::class)->ids(BundlesServiceProvider::ID)[$bundle->id];

    $this->postJson(route('storefront.cart.add'), ['items' => [
        ['variant_id' => $shirt->id, 'quantity' => 2], ['variant_id' => $skirt->id, 'quantity' => 1],
    ]])->assertOk();
    $this->post(route('storefront.checkout.store'), Checkout::orderPayload([
        'expected_total' => 675_000, 'idempotency_key' => 'bundle-clawback-01',
    ]))->assertSessionHasNoErrors();
    $order = Order::query()->withoutGlobalScopes()->sole();

    $payload['items'][0]['quantity'] = 1;
    $this->put(route('admin.plugins.vani-bundles.update', $bundle), $payload)->assertSessionHasNoErrors();
    expect(Promotion::query()->findOrFail($promotionId)->action_config['items'][$shirt->product_id])->toBe(1);
    $this->assertDatabaseHas('promotion_usages', ['promotion_id' => $promotionId, 'order_id' => $order->id, 'discount_amount' => 75_000]);

    $shirtLine = $order->lines()->where('variant_id', $shirt->id)->sole();
    $this->post("/admin/orders/orders/{$order->id}/cancel-lines", [
        'lines' => [$shirtLine->id => 1], 'cause' => 'customer', 'reason' => 'Khách bớt một món', 'lock_version' => $order->lock_version,
    ])->assertSessionHasNoErrors();

    expect($order->fresh())->discount_amount->toBe(0)->total_amount->toBe(450_000);
    $this->assertDatabaseHas('promotion_usages', ['promotion_id' => $promotionId, 'order_id' => $order->id, 'discount_amount' => 0]);
});

it('Builder trang chủ xếp loại block của plugin sau thành phần hệ thống, có nhãn plugin', function () {
    manageBundles($this);

    $this->get(route('admin.storefront.builder.edit'))->assertInertia(function (Assert $page): void {
        $types = $page->toArray()['props']['types'];
        $firstPlugin = array_search(true, array_map(fn (array $type): bool => $type['plugin'] !== null, $types), true);
        $owners = array_column($types, 'plugin');

        expect($firstPlugin)->not->toBeFalse()
            ->and(array_filter(array_slice($owners, 0, $firstPlugin), fn (?string $owner): bool => $owner !== null))->toBe([])
            ->and(array_filter(array_slice($owners, $firstPlugin), fn (?string $owner): bool => $owner === null))->toBe([])
            ->and(collect($types)->firstWhere('type', 'bundle')['plugin'])->toBe(BundlesServiceProvider::ID)
            ->and(collect($types)->firstWhere('type', 'product_grid')['plugin'])->toBeNull();
    });
});

DemoContentContract::define('vani.bundles', fn () => app(BundlesDemoContent::class), fn () => new FakeDemoStore(array_map(fn (string $code): int => Catalog::product(null, ['product_code' => $code])->id, array_combine($codes = ['VS-DSC6826', 'VS-DSC7406', 'VS-DTT9540', 'VS-VNQ9889', 'VS-VNQ7102'], $codes))));

it('danh sách combo: phân trang server, tìm theo tên hoặc đường dẫn', function () {
    foreach (range(1, 31) as $i) {
        Bundle::query()->create(['slug' => "combo-{$i}", 'translations' => ['vi' => ['name' => "Combo số {$i}"]], 'discount_basis_points' => 1000, 'position' => $i]);
    }
    Bundle::query()->create(['slug' => 'set-dam-he', 'translations' => ['vi' => ['name' => 'Bộ đầm mùa hè']], 'discount_basis_points' => 1000, 'position' => 99]);
    manageBundles($this);
    $url = route('admin.plugins.vani-bundles.index');

    $this->get($url)->assertInertia(fn (Assert $page) => $page->has('bundles', 30)->where('pagination.total', fn (int $total): bool => $total >= 32));
    $this->get("{$url}?q=set-dam")->assertInertia(fn (Assert $page) => $page->has('bundles', 1)->where('bundles.0.slug', 'set-dam-he'));
    $this->get("{$url}?q=combo-&per_page=50")->assertInertia(fn (Assert $page) => $page->has('bundles', 31)->where('pagination.per_page', 50));
    // L101: tên có dấu tìm được (JSON lưu \uXXXX); tên khoá JSON không khớp nhầm mọi combo.
    $this->get("{$url}?q=".rawurlencode('đầm mùa'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('bundles', 1)->where('bundles.0.slug', 'set-dam-he'));
    $this->get("{$url}?q=name")->assertInertia(fn (Assert $page) => $page->has('bundles', 0));
});

it('danh sách combo: lọc đang chạy / ngoài thời gian / tắt, sắp xếp theo mức giảm (L100)', function () {
    Bundle::query()->create(['slug' => 'chay', 'translations' => ['vi' => ['name' => 'Chạy']], 'discount_basis_points' => 1500, 'active' => true, 'position' => 1]);
    Bundle::query()->create(['slug' => 'sap', 'translations' => ['vi' => ['name' => 'Sắp']], 'discount_basis_points' => 500, 'active' => true, 'starts_at' => now()->addDay(), 'position' => 2]);
    Bundle::query()->create(['slug' => 'tat', 'translations' => ['vi' => ['name' => 'Tắt']], 'discount_basis_points' => 1000, 'active' => false, 'position' => 3]);
    manageBundles($this);
    $url = route('admin.plugins.vani-bundles.index');

    foreach (['running' => 'chay', 'outside_period' => 'sap', 'off' => 'tat'] as $state => $slug) {
        $this->get("{$url}?state={$state}")->assertInertia(fn (Assert $page) => $page->where('bundles', fn ($rows) => collect($rows)->pluck('slug')->contains($slug) && ! collect($rows)->pluck('slug')->intersect(array_diff(['chay', 'sap', 'tat'], [$slug]))->count()));
    }
    $this->get("{$url}?sort=discount_percent&direction=asc&q=a")->assertInertia(fn (Assert $page) => $page->where('bundles.0.slug', 'sap')->where('sort.key', 'discount_percent'));
});
