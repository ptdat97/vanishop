<?php

use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Ordering\Persistence\Models\Order;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Admin trên điện thoại (390px, rà soát 2026-12-18): không trang nào rộng hơn màn hình (ô lưới co được, bảng cuộn trong
| khung); thanh đầu một dòng, ngôn ngữ/tài khoản ở cuối menu trượt; nút cài đặt bảng luôn trong màn hình; bảng lệnh không
| hiện gợi ý phím. Bảng danh sách (L104, 2026-12-23): mỗi dòng một thẻ, không cuộn ngang, ô chọn và nút thao tác đủ to để bấm,
| ô nhập 16px (iPhone không tự phóng to); máy tính vẫn là bảng. Ctrl/⌘ + S khi đang mở hộp thoại không mở "Lưu trang" của trình duyệt.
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

it('danh sách đơn: thanh thao tác hàng loạt chỉ hiện khi đã chọn, dính đáy màn hình; "Bỏ chọn" ẩn lại', function () {
    $page = visit('/admin/orders/orders')->assertMissing('[data-bulk-bar]');
    $page->click('input[aria-label="Chọn '.$this->order->number.'"]')
        ->assertSeeIn('[data-bulk-bar]', 'Đã chọn 1')
        ->assertPresent('[data-bulk-bar] [data-extension-action="status"]');
    expect($page->script('() => getComputedStyle(document.querySelector("[data-bulk-bar]")).position'))->toBe('sticky');
    $page->click('[data-bulk-clear]')->assertMissing('[data-bulk-bar]')->assertNoJavaScriptErrors();
});

it('trang đơn trên điện thoại: thẻ Trạng thái đơn và Khách hàng đứng trước sản phẩm và lịch sử; máy tính giữ hai cột', function () {
    $page = visit("/admin/orders/orders/{$this->order->id}")->resize(390, 844);
    $page->refresh();
    $top = fn (string $selector): float => (float) $page->script("() => document.querySelector('{$selector}').getBoundingClientRect().top");
    expect($top('[data-status-card]'))->toBeLessThan($top('[data-customer-card]'))
        ->and($top('[data-customer-card]'))->toBeLessThan($top('[data-order-history]'))
        ->and($page->script('() => document.documentElement.scrollWidth'))->toBeLessThanOrEqual(390);

    $page->resize(1440, 900);
    $page->refresh();
    expect($top('[data-status-card]'))->toBeLessThan($top('[data-order-history]'))
        ->and($page->script('() => document.querySelector("[data-status-card]").getBoundingClientRect().left > document.querySelector("[data-order-history]").getBoundingClientRect().right'))->toBeTrue();
});

it('trang đơn: đầu trang một nhãn giai đoạn (không lặp "Chờ xác nhận"); thẻ trạng thái không lặp nút bước tiếp theo', function () {
    $page = visit("/admin/orders/orders/{$this->order->id}")
        ->assertSeeIn('[data-page-badges]', 'Cần xác nhận')
        ->assertDontSeeIn('[data-page-badges]', 'Chờ xác nhận')
        ->assertPresent('[data-next-action]');
    $next = $page->script('() => document.querySelector("[data-next-action]").textContent.trim()');
    expect($page->script('() => [...document.querySelectorAll("[data-status-card] [data-status-action]")].map((b) => b.textContent.trim())'))->not->toContain($next);
    $page->assertNoJavaScriptErrors();
});

it('bộ chọn kỳ trên điện thoại: một ô chọn kỳ, ô ngày chỉ hiện khi chọn "Tuỳ chọn"; máy tính giữ hàng nút', function () {
    $page = visit('/admin')->resize(390, 844);
    $page->refresh();
    $page->assertVisible('[data-period-select]')->assertMissing('[data-period-custom]');
    $page->click('[data-period-select] button')->click('[role="option"]:has-text("Tuỳ chọn")')->assertVisible('[data-period-custom]');
    expect($page->script('() => document.documentElement.scrollWidth'))->toBeLessThanOrEqual(390);

    $page->resize(1440, 900);
    $page->refresh();
    $page->assertMissing('[data-period-select]')->assertVisible('[data-period-custom]')->assertNoJavaScriptErrors();
});

it('bảng trên điện thoại: mỗi dòng một thẻ có nhãn cột, không cuộn ngang; máy tính vẫn là bảng', function () {
    $page = visit('/admin/orders/orders')->resize(390, 844);
    foreach (['/admin/orders/orders', '/admin/payment', '/admin/inventory/stock', "/admin/orders/orders/{$this->order->id}"] as $path) {
        $page->navigate($path)->assertPresent('.vani-table td[data-cell="title"]');
        expect($page->script('() => [...document.querySelectorAll(".vani-table")].every((table) => table.parentElement.scrollWidth <= table.parentElement.clientWidth)'))->toBeTrue($path);
    }

    $page->navigate('/admin/orders/orders')->assertPresent('.vani-table td[data-cell="field"]');
    $label = '() => { const cell = document.querySelector(".vani-table td[data-cell=field]"); return getComputedStyle(cell, "::before").content.includes(cell.dataset.label); }';
    expect($page->script($label))->toBeTrue();

    $page->resize(1440, 900);
    $page->refresh();
    expect($page->script('() => getComputedStyle(document.querySelector(".vani-table tbody tr")).display'))->toBe('table-row')
        ->and($page->script($label))->toBeFalse();
    $page->assertNoJavaScriptErrors();
});

it('chạm trên điện thoại: ô chọn dòng rộng ít nhất 44px và không mở đơn; nút thao tác cao ít nhất 40px; ô nhập 16px', function () {
    $page = visit('/admin/orders/orders')->resize(390, 844);
    $page->refresh();
    $size = $page->script('() => { const box = document.querySelector("tbody td[data-cell=select] label").getBoundingClientRect(); return Math.min(box.width, box.height); }');
    expect($size)->toBeGreaterThanOrEqual(44);
    $page->click('tbody td[data-cell="select"] label')->assertSeeIn('[data-bulk-bar]', 'Đã chọn 1')->assertPathIs('/admin/orders/orders');

    $page->navigate('/admin/payment')->assertPresent('td[data-cell="actions"] button');
    expect($page->script('() => document.querySelector("td[data-cell=actions] button").getBoundingClientRect().height'))->toBeGreaterThanOrEqual(40);

    $page->navigate('/admin/inventory/stock')->assertPresent('[data-cell="0-0"]');
    expect($page->script('() => getComputedStyle(document.querySelector("input[type=number]")).fontSize'))->toBe('16px');
    $page->assertNoJavaScriptErrors();
});
