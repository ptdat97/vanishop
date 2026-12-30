<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Link giỏ dựng sẵn trên trình duyệt thật: nhân viên tìm món, đặt số lượng và mã, lấy link; khách mở link rồi tự thêm vào giỏ.
*/

it('nhân viên dựng link có hai món và mã giảm giá, khách mở link rồi thêm vào giỏ', function () {
    ['s' => $s, 'm' => $m] = C::store();
    C::promotion([], ['GIAM10' => null]);
    $this->actingAs(T::staff(['admin.access', 'storefront.cart_links']), 'staff');

    $page = visit('/admin/storefront/cart-links')->assertPresent('[data-cart-link-copy][disabled]');
    foreach ([$s, $m] as $variant) {
        $page->fill('[data-cart-link-search] input, input[data-cart-link-search]', $variant->sku)
            ->click("[role=\"option\"]:has-text(\"{$variant->sku}\")")
            ->assertPresent("[data-link-item=\"{$variant->sku}\"]")->assertValue('[data-cart-link-search] input, input[data-cart-link-search]', '')
            // Ô tìm xoá chữ khi danh sách đóng: chờ đóng hẳn và link dựng xong rồi mới gõ món kế.
            ->assertNotPresent('[role="listbox"]')->assertNotPresent('[data-cart-link-copy][disabled]');
    }
    $page->fill("[data-link-item=\"{$s->sku}\"] input", '2')->fill('[data-cart-link-voucher]', 'GIAM10')
        ->assertSee('Mã dùng được')->assertSee('800.000 ₫')->assertNotPresent('[data-cart-link-copy][disabled]')
        ->assertNoJavaScriptErrors();
    $page->screenshot(filename: 'cart-link-admin');
    $url = $page->value('[data-cart-link-url]');
    expect($url)->toContain("items={$s->id}:2,{$m->id}:1")->toContain('voucher=GIAM10');

    $customer = visit((string) parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY))->resize(390, 844)
        ->assertVisible("[data-cart-link-item=\"{$s->id}\"]")->assertVisible("[data-cart-link-item=\"{$m->id}\"]");
    $customer->screenshot(filename: 'cart-link-customer');
    $customer->click('[data-cart-link] button[type="submit"]')
        ->assertPathIs('/gio-hang')->assertSee('GIAM10')->assertNoJavaScriptErrors();
});
