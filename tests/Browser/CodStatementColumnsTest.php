<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| L42: bảng kê COD có tiêu đề riêng của hãng — chọn cột ngay ở trang xem trước (không tải lại file), xem lại rồi áp dụng.
*/

it('chọn cột cho bảng kê tiêu đề lạ, xem lại thấy dòng khớp và áp dụng được (L42)', function () {
    ['s' => $s] = C::store();
    C::autoConfirmCod();
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $cart = $created->json('data.id');
    $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $s->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['payment_method' => 'cod', 'expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'cod-browser'])->assertCreated();
    DB::table('shipments')->update(['tracking_number' => 'GHN001', 'status' => 'delivered']);
    $disk = Storage::fake('statements');
    $disk->put('ghtk.csv', "Mã ĐH;Label GHTK;Tiền COD thực thu;Tổng cước\nX1;GHN001;330000;21000\n");
    $this->actingAs(T::staff(['admin.access', 'fulfillment.view', 'payments.view', 'payments.confirm']), 'staff');

    visit('/admin/fulfillment/shipments')
        ->click('[data-cod-statement-toggle]')
        ->attach('[data-cod-statement] input[type="file"]', $disk->path('ghtk.csv'))
        ->click('#cod-statement-form button[type="submit"], [form="cod-statement-form"]')
        ->assertSee('Thiếu cột mã vận đơn / tiền thu hộ')
        ->click('#statement-column-tracking')->click('[role="option"]:has-text("2. Label GHTK")')
        ->click('#statement-column-amount')->click('[role="option"]:has-text("3. Tiền COD thực thu")')
        ->click('#statement-column-fee')->click('[role="option"]:has-text("4. Tổng cước")')
        ->click('[data-statement-remap]')
        ->assertSee('Khớp')
        ->click('[data-apply]')
        ->assertNoJavaScriptErrors();

    expect(DB::table('shipments')->value('actual_carrier_fee'))->toBe(21_000)
        ->and(DB::table('reconciliation_entries')->value('status'))->toBe('matched');
});
