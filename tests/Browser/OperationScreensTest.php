<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Admin\AdminExtensions;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Domain\Plugin\PluginStatus;
use Modules\Extension\Persistence\Models\PluginRecord;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Payment\Application\ReconciliationLedger;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Returns\Domain\ReturnStatus;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| EP v3 X1 trên trình duyệt thật: màn vận hành mở cho plugin — công cụ tải file của plugin hiện và mở được, không lỗi JS.
| Plugin thử `test.screens` (bản ghi plugin đang bật + công cụ đăng ký thẳng vào registry Admin), không cần plugin thật.
*/

beforeEach(function () {
    ['s' => $this->s, 'm' => $this->m] = C::store(stock: 5);
    $this->actingAs(T::staff(['admin.access', 'fulfillment.view', 'returns.view', 'payments.view', 'promotion.view', 'inventory.view', 'inventory.adjust']), 'staff');
});

it('màn vận hành hiện công cụ nhập file của plugin và mở được hộp thoại, không lỗi JS', function (string $url, string $resource) {
    PluginRecord::query()->create(['id' => 'test.screens', 'version' => '1.0.0', 'status' => PluginStatus::Enabled, 'installed_at' => now()]);
    PluginActivation::forgetCache();
    app(PluginActivation::class)->flush();
    app(AdminExtensions::class)->tool($resource, 'test.screens', 'import_flags', 'Nhập đánh dấu thử', 'admin.access',
        handle: fn (): string => 'Đã nhập.', help: 'File .csv/.xlsx: mỗi dòng một id ở cột đầu.');

    visit($url)->assertSee('Nhập đánh dấu thử')->click('Nhập đánh dấu thử')->assertSee('mỗi dòng một id ở cột đầu')->assertNoJavaScriptErrors();
})->with([
    'vận đơn' => ['/admin/fulfillment/shipments', 'shipment'],
    'đổi trả' => ['/admin/returns/returns', 'return'],
    'thanh toán' => ['/admin/payment/payments', 'payment'],
    'khuyến mãi' => ['/admin/promotion/promotions', 'promotion'],
    'tồn kho' => ['/admin/inventory/stock', 'stock'],
]);

it('chọn hai dòng đối soát rồi đánh dấu cả hai bằng một ghi chú', function () {
    $this->actingAs(T::staff(['admin.access', 'payments.view', 'payments.confirm']), 'staff');
    $ledger = app(ReconciliationLedger::class);
    $ledger->record('test-bank', 'TX-1', false);
    $ledger->record('test-bank', 'TX-2', false);

    visit('/admin/payment/payments')
        ->click('[data-reconciliation] input[aria-label="TX-1"]')
        ->click('[data-reconciliation] input[aria-label="TX-2"]')
        ->click('[data-resolve-mismatches]')
        ->fill('[role="alertdialog"] input', 'Đã kiểm tra sao kê')
        ->click('[role="alertdialog"] button[type="submit"]')
        ->assertSee('Đã xử lý 2 dòng đối soát')
        ->assertMissing('[data-reconciliation]')
        ->assertNoJavaScriptErrors();
});

it('chọn tình trạng từng dòng trong hộp thoại nhận hàng trả', function () {
    C::autoConfirmCod();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'returns.view', 'returns.manage']), 'staff');
    $cart = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $id = $cart->json('data.id');
    $headers = ['X-Vani-Cart-Token' => $cart->json('meta.token')];
    foreach ([$this->s, $this->m] as $variant) {
        $this->postJson("/api/storefront/v1/carts/{$id}/lines", ['variant_id' => $variant->id, 'quantity' => 1], $headers)->assertOk();
    }
    $this->postJson("/api/storefront/v1/checkout/{$id}/orders", C::orderPayload(['expected_total' => 530_000]), [...$headers, 'Idempotency-Key' => "k-{$id}"])->assertCreated();
    $order = Order::query()->sole();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () use ($order): void {
        $shipment = Shipment::query()->where('order_id', $order->id)->sole();
        $service = app(FulfillmentService::class);
        $service->book($shipment->id, 'RT-123');
        $service->updateStatus($shipment->id, ShipmentStatus::PickedUp, 'RT-picked', 'staff');
        $service->updateStatus($shipment->id, ShipmentStatus::Delivered, 'RT-delivered', 'staff');
    });
    $this->post('/admin/returns/returns', ['order_id' => $order->id, 'lines' => array_fill_keys($order->lines()->pluck('id')->all(), 1), 'reason_code' => 'wrong_size'])->assertRedirect();
    $return = ReturnRequest::query()->sole();
    $this->post('/admin/returns/returns/bulk-approve', ['ids' => [$return->id]])->assertSessionHasNoErrors();
    $sellable = $return->lines()->where('variant_id', $this->s->id)->sole();
    $damaged = $return->lines()->where('variant_id', $this->m->id)->sole();

    $page = visit('/admin/returns/returns')
        ->click('input[aria-label="Chọn '.$return->number.'"]')
        ->click('[data-extension-action="receive_mixed"]')
        ->assertSee($this->m->sku)
        ->assertVisible('button[form="mixed-return-receive-form"]:disabled')
        ->click("#return-condition-{$sellable->id}")->click('[role="option"] >> text=Bán lại được')
        ->assertVisible('button[form="mixed-return-receive-form"]:disabled')
        ->click("#return-condition-{$damaged->id}")->click('[role="option"] >> text=Hư hỏng')
        ->click('button[form="mixed-return-receive-form"]')
        ->assertSee('Đã nhận hàng 1 yêu cầu theo tình trạng từng dòng')
        ->assertNoJavaScriptErrors();

    expect($return->fresh()->status)->toBe(ReturnStatus::Received)
        ->and($sellable->fresh()->condition)->toBe('sellable')
        ->and($damaged->fresh()->condition)->toBe('damaged');

    $page->script(<<<'JS'
        () => {
            window.orderConsoleErrors = [];
            const originalError = console.error;
            console.error = (...args) => {
                window.orderConsoleErrors.push(args.map(String).join(' '));
                originalError.apply(console, args);
            };
        }
        JS);

    $orderPath = "/admin/orders/orders/{$order->id}";
    $page->click("a[href$=\"{$orderPath}\"]")
        ->assertPathIs($orderPath)
        ->assertSee("Đơn {$order->number}")
        ->assertSee($return->number)
        ->assertScript('window.orderConsoleErrors', [])
        ->assertNoJavaScriptErrors();
});

it('hộp kết quả nêu lý do: sản phẩm đã có đơn không xoá được; yêu cầu trả hàng người khác vừa nhận khi khung nhận hàng còn mở', function () {
    C::autoConfirmCod();
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage', 'orders.view', 'returns.view', 'returns.manage']), 'staff');
    $cart = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $id = $cart->json('data.id');
    $headers = ['X-Vani-Cart-Token' => $cart->json('meta.token')];
    $this->postJson("/api/storefront/v1/carts/{$id}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("/api/storefront/v1/checkout/{$id}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => "k-{$id}"])->assertCreated();
    $order = Order::query()->sole();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () use ($order): void {
        $shipment = Shipment::query()->where('order_id', $order->id)->sole();
        $service = app(FulfillmentService::class);
        $service->book($shipment->id, 'RT-124');
        $service->updateStatus($shipment->id, ShipmentStatus::PickedUp, 'RT-picked', 'staff');
        $service->updateStatus($shipment->id, ShipmentStatus::Delivered, 'RT-delivered', 'staff');
    });
    $this->post('/admin/returns/returns', ['order_id' => $order->id, 'lines' => [$order->lines()->sole()->id => 1], 'reason_code' => 'wrong_size'])->assertRedirect();
    $return = ReturnRequest::query()->sole();
    $this->post('/admin/returns/returns/bulk-approve', ['ids' => [$return->id]])->assertSessionHasNoErrors();
    $product = $this->s->product;
    $line = $return->lines()->sole();

    visit('/admin/catalog/products')
        ->click('input[aria-label="Chọn '.$product->product_code.'"]')
        ->click('[data-extension-action="delete"]')->click('[role="alertdialog"] button[type="submit"]')
        ->assertSee('1 mục bị bỏ qua')->assertSeeIn('[data-bulk-result] section', 'đơn hàng')->assertSeeIn('[data-bulk-result] section a', $product->product_code)
        ->press('Đóng')->assertMissing('[data-bulk-result]')->assertNoJavaScriptErrors();

    $page = visit('/admin/returns/returns')
        ->click('input[aria-label="Chọn '.$return->number.'"]')->click('[data-extension-action="receive_mixed"]')
        ->click("#return-condition-{$line->id}")->click('[role="option"] >> text=Bán lại được');
    $this->post("/admin/returns/returns/{$return->id}/receive", ['conditions' => [$line->id => 'damaged']])->assertSessionHasNoErrors();
    $page->click('button[form="mixed-return-receive-form"]')
        ->assertSee('1 mục bị bỏ qua')->assertSeeIn('[data-bulk-result] section', 'Yêu cầu đang ở trạng thái "Đã nhận hàng"')
        ->assertMissing('[data-mixed-return-receive]')
        ->press('Đóng')->assertMissing('[data-bulk-result]')
        ->click('input[aria-label="Chọn '.$return->number.'"]')->click('[data-extension-action="receive_mixed"]')
        ->assertSeeIn('[data-mixed-return-receive] section a', $return->number)
        ->assertNoJavaScriptErrors();

    expect($line->fresh()->condition)->toBe('damaged');
});

it('thao tác nâng cao một ô tồn kho mở trong bảng trượt, lưu xong thì đóng', function () {
    visit('/admin/inventory/stock')
        ->click('button[title="Cộng/trừ, tồn an toàn"] >> nth=0')
        ->assertVisible('[data-stock-advanced]')
        ->assertSeeIn('[role="dialog"]:has([data-stock-advanced]) h2', 'Thao tác')
        ->type('[data-stock-advanced] input[type="number"]', '2')
        ->type('[data-stock-advanced] input[placeholder="Lý do (bắt buộc)"]', 'Hàng về thêm')
        ->click('button[form="stock-advanced-form"]')
        ->assertMissing('[data-stock-advanced]')
        ->assertNoJavaScriptErrors();

    expect((int) DB::table('stock_levels')->whereIn('variant_id', [$this->s->id, $this->m->id])->sum('on_hand'))->toBe(12);
});

it('trừ tồn một ô: hiện ô loại lý do, chọn Hỏng thì không cần ghi chữ', function () {
    visit('/admin/inventory/stock')
        ->click('button[title="Cộng/trừ, tồn an toàn"] >> nth=0')
        ->assertMissing('[data-stock-advanced] [aria-label="Loại lý do"]')
        ->type('[data-stock-advanced] input[type="number"]', '-2')
        ->click('[data-stock-advanced] [aria-label="Loại lý do"]')
        ->click('[role="option"]:has-text("Hỏng")')
        ->click('button[form="stock-advanced-form"]')
        ->assertMissing('[data-stock-advanced]')
        ->assertNoJavaScriptErrors();

    expect(DB::table('stock_movements')->where('cause', 'damaged')->value('on_hand_delta'))->toEqual(-2);
});

it('nhận set trả về hỏng một phần: nhập số hỏng từng món, món còn tốt về kho', function () {
    C::autoConfirmCod();
    C::freeShipping();
    $brand = Brand::query()->sole();
    [$sock] = P::variants(T::product($brand->id, ['name' => 'Tất']), ['F']);
    I::stock(Location::query()->sole(), $sock->id, 5);
    ['S' => $set] = C::sets($brand, ['S' => [$this->s->id => 1, $sock->id => 2]]);
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'returns.view', 'returns.manage']), 'staff');
    $cart = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $id = $cart->json('data.id');
    $headers = ['X-Vani-Cart-Token' => $cart->json('meta.token')];
    $this->postJson("/api/storefront/v1/carts/{$id}/lines", ['variant_id' => $set->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("/api/storefront/v1/checkout/{$id}/orders", C::orderPayload(['expected_total' => 400_000]), [...$headers, 'Idempotency-Key' => "k-{$id}"])->assertCreated();
    $order = Order::query()->sole();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () use ($order): void {
        $shipment = Shipment::query()->where('order_id', $order->id)->sole();
        $service = app(FulfillmentService::class);
        $service->book($shipment->id, 'RS-123');
        $service->updateStatus($shipment->id, ShipmentStatus::PickedUp, 'RS-picked', 'staff');
        $service->updateStatus($shipment->id, ShipmentStatus::Delivered, 'RS-delivered', 'staff');
    });
    $this->post('/admin/returns/returns', ['order_id' => $order->id, 'lines' => [$order->lines()->sole()->id => 1], 'reason_code' => 'wrong_size'])->assertRedirect();
    $return = ReturnRequest::query()->sole();
    $this->post('/admin/returns/returns/bulk-approve', ['ids' => [$return->id]])->assertSessionHasNoErrors();

    visit("/admin/returns/returns/{$return->id}")
        ->click('button[role=combobox][aria-label="Tình trạng"]')->click('[role="option"] >> text=Hỏng một phần')
        ->assertVisible('[data-receive]:disabled')
        ->clear('input[aria-label="Số lượng hỏng '.$sock->sku.'"]')->type('input[aria-label="Số lượng hỏng '.$sock->sku.'"]', '1')
        ->click('[data-receive]:not([disabled])')
        ->assertSee('hỏng 1')
        ->assertNoJavaScriptErrors();

    expect($return->lines()->sole())->condition->toBe('partial')->damaged_components->toBe([$sock->id => 1])
        ->and((int) DB::table('stock_levels')->where('variant_id', $sock->id)->value('on_hand'))->toBe(4);
});
