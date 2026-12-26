<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;

/*
| Ô nhập của form Admin trên trình duyệt thật: FormField gắn nhãn với ô (bấm nhãn → con trỏ vào ô), ô bắt buộc có dấu *
| và aria-required; MoneyInput nhóm nghìn khi gõ, có ký hiệu tiền, gửi số nguyên — form tạo khuyến mãi làm mẫu.
*/

beforeEach(function () {
    $this->actingAs(T::staff(['admin.access', 'promotion.view', 'promotion.manage']), 'staff');
});

it('nhãn gắn với ô; ô bắt buộc có dấu * và aria-required, ô tuỳ chọn thì không', function () {
    $page = visit('/admin/promotion/promotions/create');

    $page->click('label >> text=Tên')
        ->assertScript('document.activeElement === document.getElementById(document.querySelector("label[for]").htmlFor)')
        ->assertScript('document.activeElement.getAttribute("aria-required") === "true"')
        ->assertScript('!!document.activeElement.closest("[data-form-field-control]")?.previousElementSibling?.querySelector("[data-required-mark]")')
        ->assertScript('document.querySelector("[data-money-input] input").getAttribute("aria-required") === null')
        ->assertNoJavaScriptErrors();
});

it('ô tiền: gõ số → hiện nhóm nghìn và ký hiệu tiền; dán kèm ký hiệu vẫn đọc đúng', function () {
    $input = 'role=textbox[name="Ngân sách"]';
    $page = visit('/admin/promotion/promotions/create');

    $page->type($input, '1500000')->assertValue($input, '1.500.000')
        ->assertScript('[...document.querySelectorAll("[data-money-input]")].every((box) => box.textContent.includes("₫"))')
        ->clear($input)->type($input, '250.000 đ')->assertValue($input, '250.000')
        ->assertNoJavaScriptErrors();
});

it('khuyến mãi: mức giảm cao hơn trần của cửa hàng hiện cảnh báo, trong trần thì không', function () {
    $percent = 'role=spinbutton[name="Phần trăm giảm"]';

    visit('/admin/promotion/promotions/create')
        ->assertMissing('[data-discount-cap-warning]')
        ->clear($percent)->type($percent, '100')->assertSeeIn('[data-discount-cap-warning]', 'tối đa của cửa hàng (50%)')
        ->clear($percent)->type($percent, '50')->assertMissing('[data-discount-cap-warning]')
        ->assertNoJavaScriptErrors();
});
