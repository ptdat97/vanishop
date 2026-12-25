<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Inventory\Application\StockAdjustmentService;
use Modules\Inventory\Application\StockReceiptService;
use Modules\Inventory\Contracts\AvailabilityReader;
use Modules\Inventory\Contracts\IncomingStock;
use Modules\Inventory\Events\StockAdjusted;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Plugin\Preorder\Console\ReplayReceivedStockCommand;
use Plugin\Preorder\PreorderServiceProvider;

require_once __DIR__.'/../../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| vani.preorder — tham chiếu EP v3 X7 (ADR-047): IncomingStock (nhập từ file ở Tồn kho, cột "Đang về") + BackorderPolicy
| (bán vượt tồn tới số đang về), trang sản phẩm "Đặt trước", chặn đẩy hãng đơn còn chờ hàng, nhập kho trừ số đang về.
*/

beforeEach(function () {
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(PluginManager::class)->install(PreorderServiceProvider::ID);
        app(PluginManager::class)->enable(PreorderServiceProvider::ID);
    });
    app()->register(PreorderServiceProvider::class);
    app(Kernel::class)->registerCommand(app(ReplayReceivedStockCommand::class));
    $this->incoming = fn (): int => app(IncomingStock::class)->forVariants([$this->s->id])[$this->s->id]->quantity ?? 0;
    $this->adjust = fn (int $delta) => T::seed(fn () => app(StockAdjustmentService::class)->adjust($this->location, $this->s->id, $delta, 'nhập'));
    ['s' => $this->s, 'm' => $this->m, 'location' => $this->location] = C::store(stock: 0);
    $this->product = $this->s->product;
    $this->place = function (): Order {
        $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
        $this->postJson("/api/storefront/v1/checkout/{$created->json('data.id')}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'order-key-'.$created->json('data.id')])->assertCreated();

        return Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    };
    $this->ats = fn () => app(AvailabilityReader::class)->forVariants([$this->s->id])[$this->s->id];
});

it('nhập hàng đang về từ file ở Tồn kho: kiểm quyền, SKU lạ, ngày sai; cột "Đang về" hiện số và ngày', function () {
    $url = route('admin.extensions.tool', ['resource' => 'stock', 'plugin' => PreorderServiceProvider::ID, 'key' => 'import_incoming']);
    $file = fn (string $content) => UploadedFile::fake()->createWithContent('incoming.csv', $content);

    $this->actingAs(T::staff(['admin.access', 'inventory.view']), 'staff');
    $this->post($url, ['file' => $file("{$this->s->sku},5\n")])->assertForbidden();

    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'inventory.adjust']), 'staff');
    $this->post($url, ['file' => $file("{$this->s->sku},5,31-11\n")])->assertSessionHasErrors('file');
    $this->post($url, ['file' => $file("SKU,so_luong,ngay_ve\n{$this->s->sku},5,30/11/2026\nKHONG-CO,1,\n")])
        ->assertSessionHas('success', 'Đã cập nhật hàng đang về cho 1 SKU. Không tìm thấy: KHONG-CO.');

    expect(app(IncomingStock::class)->forVariants([$this->s->id])[$this->s->id])->quantity->toBe(5)->expectedOn->toBe('2026-11-30')
        ->and($this->get('/admin/inventory/stock')->viewData('page')['props']['extensions']['values'][$this->s->id]['vani.preorder:incoming'])->toBe('5 · về 30/11');
});

it('nhập hàng đang về: số lượng có dấu ngăn nghìn (1.000 / 1,000) hoặc phần thập phân đọc đúng; số âm hoặc chữ bị từ chối', function () {
    $url = route('admin.extensions.tool', ['resource' => 'stock', 'plugin' => PreorderServiceProvider::ID, 'key' => 'import_incoming']);
    $file = fn (string $content) => UploadedFile::fake()->createWithContent('incoming.csv', $content);
    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'inventory.adjust']), 'staff');
    $quantity = fn (): int => app(IncomingStock::class)->forVariants([$this->s->id])[$this->s->id]->quantity;

    $this->post($url, ['file' => $file("SKU;Số lượng\n{$this->s->sku};1.200\n")])->assertSessionHasNoErrors();
    expect($quantity())->toBe(1_200);
    $this->post($url, ['file' => $file("SKU;Số lượng\n{$this->s->sku};\"1,500\"\n")])->assertSessionHasNoErrors();
    expect($quantity())->toBe(1_500);
    $this->post($url, ['file' => $file("SKU;Số lượng\n{$this->s->sku};40.00\n")])->assertSessionHasNoErrors();
    expect($quantity())->toBe(40);

    $this->post($url, ['file' => $file("SKU;Số lượng\n{$this->s->sku};-5\n")])->assertSessionHasErrors('file');
    $this->post($url, ['file' => $file("SKU;Số lượng\n{$this->s->sku};năm\n")])->assertSessionHasErrors('file');
    expect($quantity())->toBe(40);
});

it('SKU hết hàng có hàng đang về: bán được tới % đang về; trang sản phẩm báo "Đặt trước"; tắt % thì hết', function () {
    expect(($this->ats)())->toBe(0);
    T::seed(fn () => app(IncomingStock::class)->set($this->s->id, 10, '2026-11-30', 'staff'));
    T::seed(fn () => app(Settings::class)->set(PreorderServiceProvider::ID, 'share_percent', 50));
    expect(($this->ats)())->toBe(5);

    $extension = $this->getJson('/api/storefront/v1/products/'.$this->product->slug)->assertOk()->json('data.extensions')[PreorderServiceProvider::ID] ?? null;
    expect($extension)->toBe(['variants' => [(string) $this->s->id => '2026-11-30']])
        ->and($this->get('/san-pham/'.$this->product->slug)->assertOk()->getContent())->toContain('data-preorder')->toContain('Đặt trước — dự kiến có hàng __D__');

    T::seed(fn () => app(Settings::class)->set(PreorderServiceProvider::ID, 'share_percent', 0));
    expect(($this->ats)())->toBe(0);
});

it('đổi lịch và xoá hàng đang về cập nhật trang sản phẩm đã cache', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    $api = '/api/storefront/v1/products/'.$this->product->slug;
    $incoming = app(IncomingStock::class);
    foreach (['2026-11-30', '2026-12-02', null] as $date) {
        T::seed(fn () => $incoming->set($this->s->id, $date === null ? 0 : 3, $date, 'staff'));
        $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
        $response = $this->getJson($api)->assertOk()->assertHeader('X-Vani-Cache', 'MISS');
        $variants = $response->json('data.extensions')[PreorderServiceProvider::ID]['variants'] ?? [];
        expect($variants)->toBe($date === null ? [] : [$this->s->id => $date]);
        $this->getJson($api)->assertHeader('X-Vani-Cache', 'HIT');
    }
});

it('đơn đặt trước: thẻ "chờ hàng" trên trang đơn, không đẩy lên hãng được; nhập kho trừ số đang về và mở chốt', function () {
    $this->travelTo('2026-11-25 10:00'); // trước ngày dự kiến về 30/11 (đơn quá ngày có test riêng bên dưới)
    C::autoConfirmCod();
    T::seed(fn () => app(IncomingStock::class)->set($this->s->id, 3, '2026-11-30', 'staff'));
    $order = ($this->place)();
    $shipment = Shipment::query()->where('order_id', $order->id)->sole();

    expect(app(FulfillmentService::class)->pushBlockers($shipment))->toBe(["Vận đơn còn món chờ hàng: {$this->s->sku} × 1 — nhập kho khi hàng về rồi đẩy lên hãng, hoặc \"Giao trước phần có hàng\" trên trang đơn"]);
    $this->actingAs(T::staff(['admin.access', 'orders.view']), 'staff');
    $panels = collect($this->get("/admin/orders/orders/{$order->id}")->viewData('page')['props']['panels'])->keyBy('title');
    expect($panels['Đặt trước — chờ hàng']['rows'])->toBe([['label' => "{$this->s->sku} × 1", 'value' => 'dự kiến 30/11']]);

    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(StockAdjustmentService::class)->adjust($this->location, $this->s->id, 3, 'receive'));

    expect(app(IncomingStock::class)->forVariants([$this->s->id]))->toBe([])
        ->and(app(FulfillmentService::class)->pushBlockers($shipment->fresh()))->toBe([])
        ->and(($this->ats)())->toBe(2);
});

it('L37: đơn COD có món có hàng + món đặt trước → "Giao trước phần có hàng": kiện 1 đẩy được, kiện 2 chặn tới khi hàng về; COD thu theo từng kiện', function () {
    C::autoConfirmCod();
    C::freeShipping();
    T::seed(fn () => app(IncomingStock::class)->set($this->s->id, 3, now()->subDays(2)->format('Y-m-d'), 'staff'));
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(StockAdjustmentService::class)->adjust($this->location, $this->m->id, 2, 'receive'));
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    foreach ([$this->s, $this->m] as $variant) {
        $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $variant->id, 'quantity' => 1], $headers)->assertOk();
    }
    $this->postJson("/api/storefront/v1/checkout/{$created->json('data.id')}/orders", C::orderPayload(['expected_total' => 500_000]), [...$headers, 'Idempotency-Key' => 'split-'.$created->json('data.id')])->assertCreated();
    $order = Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    $shipment = Shipment::query()->where('order_id', $order->id)->sole();
    expect(app(FulfillmentService::class)->pushBlockers($shipment))->not->toBe([]);

    // Nhắc CSKH: SKU đặt trước còn đơn chờ, quá ngày dự kiến.
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'fulfillment.view', 'fulfillment.manage', 'inventory.view']), 'staff');
    $tasks = collect($this->get('/admin')->viewData('page')['props']['tasks'] ?? [])->keyBy('key');
    expect($tasks['preorder.overdue']['count'] ?? null)->toBe(1);
    // Ô mở Tồn kho đã lọc đúng SKU trễ; nhân viên không có quyền kho không thấy ô.
    $products = $this->get($tasks['preorder.overdue']['url'])->assertOk()->viewData('page')['props']['products'];
    expect(collect($products)->flatMap(fn (array $product): array => $product['variants'])->pluck('id')->all())->toBe([$this->s->id]);
    $this->actingAs(T::staff(['admin.access', 'orders.view']), 'staff');
    expect(collect($this->get('/admin')->viewData('page')['props']['tasks'])->pluck('key'))->not->toContain('preorder.overdue');
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'fulfillment.view', 'fulfillment.manage', 'inventory.view']), 'staff');
    $panels = $this->get("/admin/orders/orders/{$order->id}")->viewData('page')['props']['panels'];
    expect(collect($panels)->flatMap(fn (array $panel): array => $panel['rows'] ?? [])->pluck('value')->implode(' '))->toContain('Quá ngày dự kiến');

    // Trang đơn có thao tác tách, mỗi dòng một ô "giao sau".
    $actions = collect($this->get("/admin/orders/orders/{$order->id}")->viewData('page')['props']['panels'])->flatMap(fn (mixed $panel) => $panel['actions'] ?? [])->keyBy('key');
    $split = $actions["{$shipment->id}-split"];
    expect(collect($split['fields'])->pluck('key')->sort()->values()->all())->toBe(collect(DB::table('order_lines')->where('order_id', $order->id)->pluck('id'))->map(fn (mixed $id) => "move_{$id}")->sort()->values()->all());

    $sLine = (int) DB::table('order_lines')->where('order_id', $order->id)->where('variant_id', $this->s->id)->value('id');
    $this->post($split['url'], ["move_{$sLine}" => '1'])->assertSessionHasNoErrors();
    $this->post($split['url'], ["move_{$sLine}" => '5'])->assertSessionHasErrors('business'); // còn 0 món s ở kiện 1

    [$first, $second] = Shipment::query()->where('order_id', $order->id)->orderBy('id')->get()->all();
    expect([$first->cod_amount, $second->cod_amount])->toBe([200_000, 300_000]) // tiền hàng từng kiện (đơn được miễn phí giao)
        ->and(app(FulfillmentService::class)->pushBlockers($first))->toBe([])
        ->and(app(FulfillmentService::class)->pushBlockers($second))->not->toBe([]);

    // Giao kiện 1: thu 200.000 — khoản COD chưa "đã thu"; hàng về, giao kiện 2: đủ 500.000 → đã thu.
    $deliver = fn (Shipment $one) => app(CurrentContext::class)->runAs(ContextScope::system('test'), function () use ($one): void {
        $service = app(FulfillmentService::class);
        $service->book($one->id, 'T'.$one->id);
        foreach ([ShipmentStatus::PickedUp, ShipmentStatus::Delivered] as $status) {
            $service->updateStatus($one->id, $status, "test:{$one->id}:{$status->value}", 'staff');
        }
    });
    $deliver($first);
    expect(Payment::query()->withoutGlobalScopes()->where('order_id', $order->id)->value('status')->value)->toBe('pending');
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(StockAdjustmentService::class)->adjust($this->location, $this->s->id, 1, 'receive'));
    expect(app(FulfillmentService::class)->pushBlockers($second->fresh()))->toBe([]);
    $deliver($second);
    expect(Payment::query()->withoutGlobalScopes()->where('order_id', $order->id)->value('status')->value)->toBe('paid')
        ->and((int) DB::table('payment_transactions')->where('type', 'cod_collected')->sum('amount'))->toBe(500_000);
});

it('set có món đặt trước: vận đơn bị chặn đẩy theo món còn thiếu, hàng về thì mở', function () {
    C::freeShipping();
    C::autoConfirmCod();
    ['F' => $set] = C::sets(Brand::query()->firstOrFail(), ['F' => [$this->s->id => 1, $this->m->id => 1]]);
    T::seed(fn () => app(IncomingStock::class)->set($this->s->id, 3, now()->addDays(5)->format('Y-m-d'), 'staff'));
    $receive = fn (int $variantId, int $quantity) => app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(StockAdjustmentService::class)->adjust($this->location, $variantId, $quantity, 'receive'));
    $receive($this->m->id, 2);
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $set->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("/api/storefront/v1/checkout/{$created->json('data.id')}/orders", C::orderPayload(['expected_total' => 400_000]), [...$headers, 'Idempotency-Key' => 'set-'.$created->json('data.id')])->assertCreated();
    $shipment = Shipment::query()->latest('id')->firstOrFail();

    expect(app(FulfillmentService::class)->pushBlockers($shipment)[0] ?? '')->toContain("{$this->s->sku} × 1")->not->toContain($this->m->sku);

    $receive($this->s->id, 1);
    expect(app(FulfillmentService::class)->pushBlockers($shipment->fresh()))->toBe([]);
});

it('phiếu nhập kho trừ hàng đang về đúng một lần', function () {
    T::seed(fn () => app(IncomingStock::class)->set($this->s->id, 10, '2026-11-30', 'staff'));
    T::seed(function (): void {
        $receipts = app(StockReceiptService::class);
        $receipts->receive($receipts->saveDraft(null, $this->location, null, null, [$this->s->id => 3]));
    });

    expect(($this->incoming)())->toBe(7);
    $this->artisan('vani:preorder:replay')->expectsOutputToContain('Đã bù 0')->assertSuccessful();
    expect(($this->incoming)())->toBe(7);
});

it('mất sự kiện nhập kho: vani:preorder:replay trừ nốt đúng một lần; phiếu nhập đã được Core trừ', function () {
    T::seed(fn () => app(IncomingStock::class)->set($this->s->id, 20, '2026-11-30', 'staff'));
    ($this->adjust)(1);
    $listeners = Event::getFacadeRoot()->getRawListeners()[StockAdjusted::class];
    Event::forget(StockAdjusted::class);
    ($this->adjust)(4);
    ($this->adjust)(-2);
    T::seed(function (): void {
        $receipts = app(StockReceiptService::class);
        $receipts->receive($receipts->saveDraft(null, $this->location, null, null, [$this->s->id => 5]));
    });
    expect(($this->incoming)())->toBe(14);

    $this->artisan('vani:preorder:replay')->expectsOutputToContain('Đã bù 2')->assertSuccessful();
    expect(($this->incoming)())->toBe(10);
    $this->artisan('vani:preorder:replay')->expectsOutputToContain('Đã bù 0')->assertSuccessful();

    // Sự kiện đến muộn sau khi lệnh đã bù: không trừ lần nữa.
    Event::listen(StockAdjusted::class, $listeners[0]);
    $movement = DB::table('stock_movements')->where('on_hand_delta', 4)->sole();
    event(new StockAdjusted($this->location->id, $this->s->id, 4, 'nhập', (int) $movement->id, 'adjust'));
    expect(($this->incoming)())->toBe(10);
});

it('nhập lại số đang về từ file sau khi mất sự kiện: số mới giữ nguyên, không bị trừ', function () {
    ($this->adjust)(1);
    Event::forget(StockAdjusted::class);
    ($this->adjust)(4);
    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'inventory.adjust']), 'staff');
    $this->post(route('admin.extensions.tool', ['resource' => 'stock', 'plugin' => PreorderServiceProvider::ID, 'key' => 'import_incoming']),
        ['file' => UploadedFile::fake()->createWithContent('incoming.csv', "{$this->s->sku},6\n")])->assertSessionHasNoErrors();

    $this->artisan('vani:preorder:replay')->expectsOutputToContain('Đã bù 0')->assertSuccessful();
    expect(($this->incoming)())->toBe(6);
});

it('không có mốc (chưa xét biến động nào) thì không trừ hàng nhập từ trước khi bật plugin; dọn dòng cũ vẫn giữ mốc', function () {
    Event::forget(StockAdjusted::class);
    ($this->adjust)(4);
    T::seed(fn () => app(IncomingStock::class)->set($this->s->id, 6, null, 'staff'));
    $this->artisan('vani:preorder:replay')->expectsOutputToContain('Đã bù 0')->assertSuccessful();
    expect(($this->incoming)())->toBe(6);

    DB::table('plg_preorder_movements')->insert([['movement_id' => 900_001, 'created_at' => now()->subDays(40)], ['movement_id' => 900_002, 'created_at' => now()->subDays(30)]]);
    $this->artisan('vani:preorder:replay')->assertSuccessful();
    expect(DB::table('plg_preorder_movements')->pluck('movement_id')->all())->toBe([900_002]);
});
