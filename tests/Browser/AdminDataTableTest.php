<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/../../modules/Pricing/Tests/Feature/PricingTestHelpers.php';

/*
| DataTable mở trang theo dòng (`rowUrl`) trên trình duyệt thật — danh sách bảng giá làm mẫu.
*/

beforeEach(function () {
    $this->actingAs(T::staff(['admin.access', 'pricing.view', 'pricing.manage']), 'staff');
    $list = P::priceList(['code' => 'sale-1111', 'type' => 'sale'], []);
    $this->index = '/admin/pricing/price-lists';
    $this->prices = "{$this->index}/{$list->id}/prices";
    $this->edit = "{$this->index}/{$list->id}/edit";
    $this->row = "tr[data-row-url$=\"{$this->prices}\"]";
});

it('bấm dòng mở trang chính; liên kết trong ô mở trang riêng của nó', function () {
    visit($this->index)->click("{$this->row} td:first-child")->assertPathIs($this->prices)->assertNoJavaScriptErrors();
    visit($this->index)->click("{$this->row} a[href$=\"{$this->edit}\"]")->assertPathIs($this->edit)->assertNoJavaScriptErrors();
});

it('bàn phím: Enter trên dòng mở trang', function () {
    visit($this->index)->keys($this->row, 'Enter')->assertPathIs($this->prices)->assertNoJavaScriptErrors();
});

it('Ctrl + bấm hoặc nút giữa chuột mở tab mới, trang danh sách giữ nguyên; bấm liên kết trong ô không mở dòng', function () {
    $page = visit($this->index)->assertPresent($this->row);
    $page->script('window.opened = []; window.open = (url) => { window.opened.push(url); return null; }; true');
    $cell = json_encode("{$this->row} td");
    $page->script("document.querySelector({$cell}).dispatchEvent(new MouseEvent('click', { bubbles: true, ctrlKey: true }))");
    $page->script("document.querySelector({$cell}).dispatchEvent(new MouseEvent('auxclick', { bubbles: true, button: 1 }))");
    $link = json_encode("{$this->row} a");
    $page->script("document.querySelector({$link}).dispatchEvent(new MouseEvent('auxclick', { bubbles: true, button: 1 }))");

    $page->assertScript('window.opened.map((url) => new URL(url, location.href).pathname).join()', "{$this->prices},{$this->prices}")->assertPathIs($this->index)->assertNoJavaScriptErrors();
});

it('bôi đen chữ trong dòng để sao chép không mở trang', function () {
    $page = visit($this->index)->assertPresent($this->row);
    $cell = json_encode("{$this->row} td");
    $page->script("(() => { const cell = document.querySelector({$cell}); window.getSelection().selectAllChildren(cell); cell.click(); })()");

    $page->wait(0.5)->assertPathIs($this->index)->assertNoJavaScriptErrors();
});

it('lọc không ra dòng: báo "không có kết quả khớp bộ lọc" và nút Xoá bộ lọc về danh sách đầy đủ, khác với chưa có dữ liệu', function () {
    $history = '/admin/pricing/history';
    $page = visit("{$history}?q=khong-co-sku-nay&per_page=50")->assertPresent('[data-filtered-empty]')->assertSee('Không có kết quả khớp bộ lọc.');

    $page->click('[data-clear-filters]')->assertQueryStringMissing('q')->assertQueryStringHas('per_page', '50')
        ->assertMissing('[data-filtered-empty]')->assertSee('Chưa có lần đổi giá nào.')->assertNoJavaScriptErrors();
});
