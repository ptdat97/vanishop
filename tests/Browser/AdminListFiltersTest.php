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
