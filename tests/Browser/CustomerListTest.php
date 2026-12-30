<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;

require_once __DIR__.'/../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';

it('sắp xếp cột khách hàng qua máy chủ, giữ bộ lọc và cập nhật aria-sort', function () {
    H::account('0912345678')->update(['full_name' => 'Minh Nhóm']);
    H::account('0912345679')->update(['full_name' => 'An Nhóm']);
    H::account('0912345680')->update(['full_name' => 'Khách khác']);
    $this->actingAs(T::staff(['admin.access', 'customers.view']), 'staff');

    $sort = 'th button[title="Sắp xếp theo Khách"]';
    $firstName = "document.querySelector('tbody tr td span.font-medium')?.textContent.trim()";
    visit('/admin/customers')
        ->fill('input[aria-label="Tìm khách hàng"]', 'Nhóm')
        ->press('Áp dụng')
        ->assertDontSee('Khách khác')
        ->click($sort)
        ->assertPresent('th[aria-sort="ascending"]')
        ->assertScript($firstName, 'A. Nhóm')
        ->click($sort)
        ->assertPresent('th[aria-sort="descending"]')
        ->assertScript($firstName, 'M. Nhóm')
        ->assertValue('input[aria-label="Tìm khách hàng"]', 'Nhóm')
        ->assertDontSee('Khách khác')
        ->assertNoJavaScriptErrors();
});

it('lọc khách theo số đơn, chi tiêu và lần mua gần nhất; bỏ một chip vẫn giữ các bộ lọc khác', function () {
    foreach ([['Khách Quen', 5, 4_000_000, 120], ['Mua Lẻ', 1, 300_000, 120], ['Mới Mua', 6, 5_000_000, 5]] as $i => [$name, $orders, $spent, $daysAgo]) {
        H::account('091234568'.$i)->update(['full_name' => $name, 'orders_count' => $orders, 'total_spent' => $spent, 'last_order_at' => now()->subDays($daysAgo)]);
    }
    $this->actingAs(T::staff(['admin.access', 'customers.view', 'customers.pii']), 'staff');

    $page = visit('/admin/customers')
        ->fill('input[aria-label="Số đơn từ"]', '2')
        ->fill('input[aria-label="Chi tiêu từ"]', '1000000')
        ->press('Áp dụng')
        ->assertDontSee('Mua Lẻ')->assertSee('Khách Quen')->assertSee('Mới Mua')->assertSee('4.000.000 ₫')
        ->click('[role="combobox"][aria-label="Mua gần nhất"]')
        ->click('[role="option"]:has-text("Quá 90 ngày chưa mua lại")')
        ->press('Áp dụng')
        ->assertDontSee('Mới Mua')->assertSee('Khách Quen');
    $page->screenshot(filename: 'customer-purchase-filters');
    $page->click('button[aria-label*="Số đơn từ"]')
        ->assertQueryStringMissing('orders_min')->assertQueryStringHas('spent_min', '1000000')->assertQueryStringHas('last_order', 'over_90')
        ->assertSee('Khách Quen')->assertNoJavaScriptErrors();
});
