<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Ordering\Tests\Feature\OrderEditHelpers;

require_once __DIR__.'/../../modules/Ordering/Tests/Feature/OrderEditHelpers.php';

/*
| Nút "Chép tin" (L151): chép đúng nội dung, không gửi gì lên máy chủ; trang mở qua HTTP (không có `navigator.clipboard`) vẫn chép được.
*/
it('nhân viên chép tin cho khách ở trang đơn, cả khi trình duyệt không có API bộ nhớ tạm', function () {
    OrderEditHelpers::prepare($this);
    $order = ($this->place)();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'customers.pii']), 'staff');
    $button = "[data-panel-action=\"copy-order_placed:{$order->id}\"]";

    $page = visit("/admin/orders/orders/{$order->id}")->on()->mobile()->assertSeeIn($button, 'Chép tin đã nhận đơn');
    $page->script("() => Object.defineProperty(navigator, 'clipboard', { configurable: true, value: { writeText: async (text) => { window.copiedText = text; } } })");
    $page->click($button)->assertSee('Đã chép tin')
        ->assertScript("window.copiedText.includes('{$order->number}') && window.copiedText.includes('\\n- 1 × Đầm lụa')", true);

    $page->script("() => { Object.defineProperty(navigator, 'clipboard', { configurable: true, value: undefined }); window.copiedText = null; document.addEventListener('copy', () => { window.copiedText = document.activeElement.value; }); }");
    $page->click($button)->wait(0.3)
        ->assertScript("window.copiedText.includes('{$order->number}')", true)
        ->assertScript("document.querySelectorAll('body > textarea').length", 0)
        ->assertNoJavaScriptErrors()->screenshot(true, 'copy-message');
});
