<?php

use Modules\Identity\Persistence\Models\StaffUser;

/*
| Thanh lọc danh sách Admin dùng chung (L99): bộ lọc đang áp hiện dạng chip, bấm × bỏ riêng bộ lọc đó, "Xoá bộ lọc" bỏ hết;
| mũi tên quay lại ở trang chi tiết trả về danh sách với bộ lọc vừa xem.
*/

beforeEach(function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['*'])->create(), 'staff');
});

it('chip bộ lọc đang áp: × bỏ một bộ lọc, "Xoá bộ lọc" bỏ hết', function () {
    $page = visit('/admin/customers?q=lan&status=active')
        ->assertSeeIn('[data-filter-chip="q"]', 'lan')
        ->assertSeeIn('[data-filter-chip="status"]', 'Hoạt động');

    $page->click('[data-filter-chip="q"] button')
        ->assertMissing('[data-filter-chip="q"]')
        ->assertPresent('[data-filter-chip="status"]');
    expect($page->script('() => location.search'))->toContain('status=active')->not->toContain('q=');

    $page->click('[data-filter-clear]')->assertMissing('[data-filter-chips]')->assertNoJavaScriptErrors();
    expect($page->script('() => location.search'))->not->toContain('status=');
});

it('quay lại từ trang chi tiết: về danh sách kèm bộ lọc vừa xem', function () {
    $page = visit('/admin/promotion/promotions?q=tet')->assertPresent('[data-filter-chip="q"]');
    $page->navigate('/admin/promotion/promotions/create')->click('[data-page-back]')
        ->assertPresent('[data-filter-chip="q"]')
        ->assertNoJavaScriptErrors();
    expect($page->script('() => location.pathname + location.search'))->toBe('/admin/promotion/promotions?q=tet');
});

it('tab trạng thái (L116): bấm tab lọc theo hàng đợi, bỏ trạng thái chi tiết; "Xoá bộ lọc" giữ tab', function () {
    $page = visit('/admin/fulfillment/shipments?status=cancelled')
        ->assertPresent('[data-status-tab="all"][aria-current="page"]')
        ->click('[data-status-tab="in_transit"]')
        ->assertPresent('[data-status-tab="in_transit"][aria-current="page"]')
        ->assertMissing('[data-filter-chip="status"]');
    expect($page->script('() => location.search'))->toContain('queue=in_transit')->not->toContain('status=');

    $page->navigate('/admin/fulfillment/shipments?queue=to_book&order=VN0000')
        ->assertPresent('[data-filter-chip="order"]')
        ->click('[data-filter-clear]')
        ->assertMissing('[data-filter-chip="order"]')
        ->assertPresent('[data-status-tab="to_book"][aria-current="page"]')
        ->assertNoJavaScriptErrors();
    expect($page->script('() => location.search'))->toContain('queue=to_book')->not->toContain('order=');

    visit('/admin/payment/payments')->click('[data-status-tab="paid"]')
        ->assertPresent('[data-status-tab="paid"][aria-current="page"]')->assertNoJavaScriptErrors();
    visit('/admin/returns/returns')->click('[data-status-tab="requested"]')
        ->assertPresent('[data-status-tab="requested"][aria-current="page"]')->assertNoJavaScriptErrors();
});

it('thanh lọc Tồn kho trên máy tính: ô tìm, ô chọn và nút Lọc nằm chung một hàng', function () {
    $page = visit('/admin/inventory/stock')->resize(1440, 900);
    $page->refresh();
    $page->assertPresent('[data-list-filters] [role="combobox"]');
    $centers = $page->script('() => [...document.querySelectorAll("[data-list-filters] > div:first-child > *")].map((e) => { const box = e.getBoundingClientRect(); return Math.round(box.top + box.height / 2); })');
    expect(max($centers) - min($centers))->toBeLessThanOrEqual(2);
});

it('bộ lọc lưu sẵn (L116): lưu kèm tab, mở lại đúng ô lọc, xoá; tải lại trang vẫn còn', function () {
    $page = visit('/admin/fulfillment/shipments')->assertMissing('[data-saved-filters]');
    $page->navigate('/admin/fulfillment/shipments?queue=to_book&order=VN01&page=1')
        ->click('[data-saved-filter-save]')
        ->fill('[role="alertdialog"] input, [role="dialog"] input', 'Chờ gửi hàng')
        ->click('[role="alertdialog"] button[type="submit"], [role="dialog"] button[type="submit"]')
        ->assertSee('Đã lưu bộ lọc "Chờ gửi hàng".')
        ->assertPresent('[data-saved-filter="Chờ gửi hàng"] [aria-current="page"]')
        ->assertMissing('[data-saved-filter-save]');

    $page->navigate('/admin/fulfillment/shipments')
        ->assertMissing('[data-filter-chip="order"]')
        ->click('[data-saved-filter="Chờ gửi hàng"] [data-saved-filter-open]')
        ->assertPresent('[data-status-tab="to_book"][aria-current="page"]')
        ->assertSeeIn('[data-filter-chip="order"]', 'VN01');
    expect($page->script('() => [...document.querySelectorAll("[data-list-filters] input")].some((input) => input.value === "VN01")'))->toBeTrue();

    $page->click('[data-saved-filter-delete]')
        ->click('[role="alertdialog"] button[type="submit"], [role="dialog"] button[type="submit"]')
        ->assertMissing('[data-saved-filter]')
        ->assertPresent('[data-saved-filter-save]')
        ->assertNoJavaScriptErrors();
});
