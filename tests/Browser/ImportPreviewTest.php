<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Persistence\Models\Order;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Trang xem trước khi nhập file (L104): component chung `ImportPreview` cho tồn kho và mã vận đơn (giá: PriceListPricesTest).
*/

beforeEach(function () {
    C::autoConfirmCod();
    ['s' => $this->s] = C::store(stock: 30);
    $this->file = function (string $content): string {
        $path = tempnam(sys_get_temp_dir(), 'nhap').'.csv';
        file_put_contents($path, $content);

        return $path;
    };
});

it('nhập mã vận đơn từ danh sách đơn: xem trước dòng đúng và dòng lỗi, áp dụng rồi về danh sách đơn', function () {
    $cart = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $cart->json('meta.token')];
    $id = $cart->json('data.id');
    $this->postJson("/api/storefront/v1/carts/{$id}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
    $total = $this->postJson("/api/storefront/v1/checkout/{$id}/quote", C::orderPayload(['payment_method' => 'cod']), $headers)->json('data.total.amount');
    $this->postJson("/api/storefront/v1/checkout/{$id}/orders", C::orderPayload(['payment_method' => 'cod', 'expected_total' => $total]), [...$headers, 'Idempotency-Key' => 'nhap-ma-van-don-1'])->assertCreated();
    $order = Order::query()->sole();
    $path = ($this->file)("Mã đơn;Mã vận đơn;Hãng\n{$order->number};VTP001;Viettel Post\nLUM2611-999999;VTP002;Viettel Post\n");
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'fulfillment.view', 'fulfillment.manage']), 'staff');

    $page = visit('/admin/orders/orders');
    $page->click('Nhập mã vận đơn từ file')->attach('[data-tool="import_tracking"] input[type="file"]', $path)->click('button[form="order-tool-form"]')
        ->assertSee('Sẽ ghi mã: 1')->assertSee('Không có đơn: 1')->assertSee('VTP001')
        ->assertSeeIn('[data-apply]', 'Ghi 1 mã vận đơn');
    expect(Shipment::query()->sole()->tracking_number)->toBeNull();

    $page->click('[data-apply]')->assertSee('Đã ghi 1 mã vận đơn.')->assertPathIs('/admin/orders/orders')->assertNoJavaScriptErrors();
    expect(Shipment::query()->sole()->tracking_number)->toBe('VTP001');
});

it('nhập tồn CSV: ẩn dòng không đổi, bật lại để xem, áp dụng ghi tồn mới', function () {
    $location = DB::table('locations')->where('id', DB::table('stock_levels')->where('variant_id', $this->s->id)->value('location_id'))->value('code');
    $skus = DB::table('stock_levels')->join('variants', 'variants.id', '=', 'stock_levels.variant_id')->where('variant_id', '!=', $this->s->id)->pluck('on_hand', 'sku');
    $path = ($this->file)("sku,location,on_hand\n{$this->s->sku},{$location},12\nKHONG-CO,{$location},3\n{$skus->keys()->first()},{$location},".(int) $skus->first()."\n");
    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'inventory.adjust']), 'staff');

    $page = visit('/admin/inventory/stock');
    $page->click('Nhập từ file')->attach('[data-stock-import] input[type="file"]', $path)->click('button[form="stock-import-form"]')
        ->assertSee('Thay đổi: 1')->assertSee('KHONG-CO')->assertDontSee($skus->keys()->first())
        ->click('Ẩn dòng không đổi')->assertSee($skus->keys()->first())
        ->click('[data-apply]')->assertPathIs('/admin/inventory/stock')->assertNoJavaScriptErrors();
    expect((int) DB::table('stock_levels')->where('variant_id', $this->s->id)->value('on_hand'))->toBe(12);
});
