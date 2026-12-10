<?php

use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Giao diện nền của theme vani-base (kế hoạch .ai/plans/2026-12-10-ui-daisyui-basecoat.md): khi dựng lại lớp `vani-*`
| (nút, ô nhập…) bằng @apply hay thêm JS Basecoat, nền / chữ / thanh cuộn của trang, nút chính và ô nhập giữ nguyên.
| Số đo lấy trên code trước khi đổi (2026-12-11).
*/

it('nền, chữ, thanh cuộn của trang, nút chính và ô nhập giữ giao diện hiện tại', function () {
    ['s' => $variant] = C::store();
    $page = visit("/san-pham/{$variant->product->slug}?sku={$variant->sku}");

    $style = fn (string $selector, string $property): string => $page->script("getComputedStyle(document.querySelector('{$selector}')).getPropertyValue('{$property}')");
    $button = 'form[data-variant-form] button[type="submit"]:not([name])';
    $quantity = 'form[data-variant-form] input[name="quantity"]';

    $page->assertNoJavaScriptErrors();
    expect([
        'html' => [$style('html', 'background-color'), $style('html', 'color-scheme'), $style('html', 'scrollbar-gutter'), $style('html', 'scrollbar-color')],
        'body' => [$style('body', 'background-color'), $style('body', 'color'), $style('body', 'line-height')],
        'button' => [$style($button, 'background-color'), $style($button, 'color'), $style($button, 'border-radius'), $style($button, 'padding-top'), $style($button, 'font-size')],
        'link' => [$style('.vani-site-header a', 'color'), $style('.vani-site-header a', 'text-decoration-line')],
        'input' => [$style($quantity, 'border-top-width'), $style($quantity, 'border-top-color'), $style($quantity, 'border-radius'), $style($quantity, 'height')],
    ])->toBe([
        'html' => ['rgba(0, 0, 0, 0)', 'normal', 'auto', 'auto'],
        'body' => ['rgb(255, 255, 255)', 'rgb(31, 31, 29)', '22.4px'],
        'button' => ['rgb(31, 31, 29)', 'rgb(255, 255, 255)', '2px', '12px', '14px'],
        'link' => ['rgb(31, 31, 29)', 'none'],
        'input' => ['1px', 'rgb(214, 214, 209)', '2px', '44px'],
    ]);
});
