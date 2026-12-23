<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| L124: màn Đối soát tồn kho — nút "Nhả hàng" hỏi xác nhận, bấm xong đơn rời danh sách và dòng lệch đóng.
*/

it('nhả hàng của đơn đã huỷ từ màn đối soát', function () {
    ['s' => $s] = C::store();
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $cart = $created->json('data.id');
    $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $s->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'hold-browser'])->assertCreated();
    DB::table('orders')->update(['order_status' => 'cancelled', 'updated_at' => now()->subHour()]);
    $this->artisan('vani:orders:verify-holds')->assertFailed();
    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'inventory.adjust']), 'staff');

    visit(route('admin.inventory.reconciliations.show', DB::table('inventory_reconciliations')->max('id'), absolute: false))
        ->assertSee('Đơn đã đóng còn giữ hàng')
        ->click('[data-settle-hold]')
        ->assertSee('Chỉ nhả khi hàng còn trong kho')
        ->click('[role="alertdialog"] button:has-text("Nhả hàng"), [role="dialog"] button:has-text("Nhả hàng")')
        ->assertSee('Đã nhả / trừ kho')
        ->assertDontSee('Đơn đã đóng còn giữ hàng')
        ->assertNoJavaScriptErrors();

    expect((int) DB::table('stock_levels')->where('variant_id', $s->id)->value('reserved'))->toBe(0);
});
