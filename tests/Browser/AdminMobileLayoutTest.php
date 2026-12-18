<?php

use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Ordering\Persistence\Models\Order;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Admin trên điện thoại (390px, rà soát 2026-12-18): không trang nào rộng hơn màn hình (ô lưới co được, bảng cuộn trong
| khung); thanh đầu một dòng, ngôn ngữ/tài khoản ở cuối menu trượt; nút cài đặt bảng luôn trong màn hình; bảng lệnh không
| hiện gợi ý phím. Ctrl/⌘ + S khi đang mở hộp thoại không mở "Lưu trang" của trình duyệt.
*/

beforeEach(function () {
    ['s' => $s] = C::store();
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $s->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("/api/storefront/v1/checkout/{$created->json('data.id')}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'k-mobile-layout'])->assertCreated();
    $this->order = Order::query()->withoutGlobalScopes()->sole();
    $this->customer = Customer::query()->whereKey($this->order->customer_id)->sole();
    $this->productId = $s->product_id;
    $this->actingAs(StaffUser::factory()->withPermissions(['*'])->create(), 'staff');
});

it('trang không rộng hơn màn hình điện thoại', function () {
    $page = visit('/admin')->resize(390, 844);
    foreach ([
        "/admin/orders/orders/{$this->order->id}", "/admin/customers/{$this->customer->public_id}", '/admin/orders/orders', '/admin/orders/new',
        '/admin/catalog/option-types', '/admin/catalog/link-types', '/admin/media/sizes', '/admin/returns/reasons', '/admin/settings', '/admin/storefront/menus',
    ] as $path) {
        $page->navigate($path);
        expect($page->script('() => new Promise((r) => setTimeout(() => r(document.documentElement.scrollWidth), 300))'))->toBeLessThanOrEqual(390, $path);
    }
});

it('thanh đầu một dòng, tài khoản ở menu trượt; nút cài đặt bảng trong màn hình; bảng lệnh không gợi ý phím', function () {
    $page = visit('/admin/orders/orders')->resize(390, 844);
    $page->refresh();
    expect($page->script('() => document.querySelector("[data-admin-topbar]").getBoundingClientRect().height'))->toBeLessThan(70)
        ->and($page->script('() => document.querySelector("[data-table-settings]").getBoundingClientRect().right'))->toBeLessThanOrEqual(390);

    $page->click('[aria-controls="admin-navigation"]')->assertSeeIn('[data-mobile-account]', 'Đăng xuất')->assertSeeIn('[data-mobile-account]', 'Xem cửa hàng');
    $page->keys('#admin-navigation', 'Escape');

    $page->click('[data-open-command-palette]')->assertPresent('[data-command-palette]')->assertMissing('[data-command-palette-hints]')->assertNoJavaScriptErrors();
});

it('Ctrl/⌘ + S khi đang mở hộp thoại: không lưu form, chặn "Lưu trang" của trình duyệt', function () {
    $page = visit("/admin/catalog/products/{$this->productId}/edit");
    $page->click('[data-open-command-palette]')->assertPresent('[data-command-palette]');
    $prevented = $page->script('() => { const mac = /Mac/.test(navigator.platform); return !window.dispatchEvent(new KeyboardEvent("keydown", { key: "s", metaKey: mac, ctrlKey: !mac, cancelable: true, bubbles: true })); }');
    expect($prevented)->toBeTrue();
    $page->assertPathIs("/admin/catalog/products/{$this->productId}/edit")->assertNoJavaScriptErrors();
});
