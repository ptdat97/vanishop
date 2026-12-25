<?php

use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

it('nền, chữ, thanh cuộn của trang, nút chính và bộ số lượng theo giao diện Flat Luxury', function () {
    ['s' => $variant] = C::store();
    $page = visit("/san-pham/{$variant->product->slug}?sku={$variant->sku}");

    $style = fn (string $selector, string $property): string => $page->script("getComputedStyle(document.querySelector('{$selector}')).getPropertyValue('{$property}')");
    $button = 'form[data-variant-form] button[type="submit"]:not([name])';
    $quantity = 'form[data-variant-form] .vani-quantity';

    $page->assertNoJavaScriptErrors();
    expect([
        'html' => [$style('html', 'background-color'), $style('html', 'color-scheme'), $style('html', 'scrollbar-gutter'), $style('html', 'scrollbar-color')],
        'body' => [$style('body', 'background-color'), $style('body', 'color'), $style('body', 'line-height')],
        'button' => [$style($button, 'background-color'), $style($button, 'color'), $style($button, 'border-radius'), $style($button, 'padding-top'), $style($button, 'font-size')],
        'link' => [$style('.vani-site-header a', 'color'), $style('.vani-site-header a', 'text-decoration-line')],
        'quantity' => [$style($quantity, 'border-top-width'), $style($quantity, 'border-top-color'), $style($quantity, 'border-radius'), $style($quantity, 'height')],
    ])->toBe([
        'html' => ['rgba(0, 0, 0, 0)', 'normal', 'auto', 'auto'],
        'body' => ['rgb(252, 252, 251)', 'rgb(24, 24, 22)', '23.1px'],
        'button' => ['rgb(24, 24, 22)', 'rgb(255, 255, 255)', '8px', '12px', '12px'],
        'link' => ['rgb(24, 24, 22)', 'none'],
        'quantity' => ['1px', 'rgb(229, 227, 220)', '8px', '46px'],
    ]);
});

it('trang sản phẩm: nút − / + đổi số lượng trong khoảng cho phép và thêm đúng số vào giỏ; chữ S nằm giữa ô', function () {
    ['s' => $variant] = C::store();
    $page = visit("/san-pham/{$variant->product->slug}?sku={$variant->sku}")->on()->mobile()
        ->assertAttribute('#quantity-less', 'aria-disabled', 'true')
        ->click('#quantity-more')
        ->click('#quantity-more')
        ->assertValue('#quantity', '3')
        ->assertAttributeMissing('#quantity-less', 'aria-disabled')
        ->click('#quantity-less')
        ->assertValue('#quantity', '2');

    // Lệch tâm giữa chữ và ô của giá trị dạng nút (S / M / L), tính bằng px.
    $offset = $page->script(<<<'JS'
        (() => {
            const box = document.querySelector('[data-option-axis="size"] label[data-option-status]');
            const [a, b] = [box, box.querySelector('span')].map((node) => node.getBoundingClientRect());
            return Math.max(Math.abs(a.x + a.width / 2 - b.x - b.width / 2), Math.abs(a.y + a.height / 2 - b.y - b.height / 2));
        })()
        JS);
    expect($offset)->toBeLessThan(1);

    $page->click('[data-pdp-purchase]')->assertVisible('.vani-drawer[open] .vani-quantity')
        ->assertSeeIn('.vani-drawer[open] .vani-quantity', '2')
        ->assertNoJavaScriptErrors();
});

it('nút đặc gọn và nút viền theo giao diện Flat Luxury', function (string $url, string $selector, array $expected, ?float $width = null) {
    C::store();
    $page = visit($url)->resize(1280, 800);
    $page->script('async () => { await document.fonts.ready; }');
    $properties = array_keys($expected);
    $actual = json_decode($page->script('JSON.stringify(Object.fromEntries('.json_encode($properties)."
        .map((property) => [property, getComputedStyle(document.querySelector('{$selector}')).getPropertyValue(property)])))"), true);

    expect($actual)->toBe($expected);
    if ($width !== null) {
        $actualWidth = $page->script("getComputedStyle(document.querySelector('{$selector}')).width");
        $fieldWidth = $page->script("getComputedStyle(document.querySelector('{$selector}').parentElement).width");
        expect($actualWidth)->toBe($fieldWidth)
            ->and(abs((float) $actualWidth - $width))->toBeLessThan(1);
    }

    $page->assertNoJavaScriptErrors();
})->with([
    'nút đặc gọn, cả dòng (đăng nhập)' => ['/tai-khoan/dang-nhap', 'form[data-vani-login] button[type="submit"]', [
        'display' => 'inline-flex', 'background-color' => 'rgb(24, 24, 22)', 'color' => 'rgb(255, 255, 255)', 'border-top-width' => '0px',
        'border-radius' => '8px', 'padding-top' => '8px', 'padding-right' => '16px', 'font-size' => '12px', 'font-weight' => '500',
        'line-height' => '16.5px', 'height' => '44px', 'text-transform' => 'uppercase', 'letter-spacing' => '1.92px',
    ]],
    'nút đặc gọn trong lưới (tra cứu đơn)' => ['/tra-cuu-don', 'main form button[type="submit"]', [
        'display' => 'flex', 'background-color' => 'rgb(24, 24, 22)', 'color' => 'rgb(255, 255, 255)', 'border-top-width' => '0px',
        'border-radius' => '8px', 'padding-top' => '8px', 'padding-right' => '16px', 'font-size' => '12px', 'font-weight' => '500',
        'line-height' => '16.5px', 'height' => '44px', 'text-transform' => 'uppercase', 'letter-spacing' => '1.92px',
    ]],
    'nút viền (mở bộ lọc)' => ['/tim-kiem?q=dam', 'button[aria-controls="vani-listing-filters"]', [
        'display' => 'flex', 'background-color' => 'rgb(255, 255, 255)', 'color' => 'rgb(24, 24, 22)', 'border-top-width' => '1px',
        'border-top-color' => 'rgb(229, 227, 220)', 'border-radius' => '8px', 'padding-top' => '0px', 'padding-right' => '16px',
        'font-size' => '12px', 'font-weight' => '500', 'line-height' => '16.5px', 'min-height' => '44px', 'height' => '44px',
    ]],
    'ô nhập (email đăng nhập)' => ['/tai-khoan/dang-nhap', 'form[data-vani-login] input[name="email"]', [
        'display' => 'inline-block', 'width' => '640px', 'margin-top' => '4px', 'background-color' => 'rgb(255, 255, 255)', 'border-top-width' => '1px',
        'border-top-color' => 'rgb(229, 227, 220)', 'border-radius' => '8px', 'padding-top' => '8px', 'padding-left' => '14px', 'font-size' => '16px', 'height' => '44px',
    ]],
    'ô nhập (mã đơn, tra cứu)' => ['/tra-cuu-don', '#number', [
        'display' => 'inline-block', 'margin-top' => '4px', 'background-color' => 'rgb(255, 255, 255)', 'border-top-width' => '1px',
        'border-top-color' => 'rgb(229, 227, 220)', 'border-radius' => '8px', 'padding-top' => '8px', 'padding-left' => '14px', 'font-size' => '16px', 'height' => '44px',
    ], 541.391],
]);

it('bo tròn badge đếm trong header, thanh điều hướng dưới và tóm tắt checkout', function () {
    ['s' => $variant] = C::store();
    $properties = ['position', 'top', 'right', 'min-width', 'height', 'padding-left', 'border-radius', 'background-color', 'color', 'font-size', 'font-weight', 'line-height', 'text-align'];
    $style = fn ($page, string $selector): array => json_decode($page->script('JSON.stringify(Object.fromEntries('.json_encode($properties)."
        .map((property) => [property, getComputedStyle(document.querySelector('{$selector}')).getPropertyValue(property)])))"), true);

    $page = visit("/san-pham/{$variant->product->slug}?sku={$variant->sku}")->resize(1280, 800)
        ->click('form[data-variant-form] button[type="submit"]:not([name])')
        ->assertVisible('[data-vani-header="desktop"] [data-vani-cart-count]');
    expect($style($page, '[data-vani-header="desktop"] [data-vani-cart-count]'))->toBe([
        'position' => 'absolute', 'top' => '-4px', 'right' => '-4px', 'min-width' => '20px', 'height' => '20px', 'padding-left' => '6px',
        'border-radius' => '9999px', 'background-color' => 'rgb(24, 24, 22)', 'color' => 'rgb(255, 255, 255)', 'font-size' => '11px',
        'font-weight' => '400', 'line-height' => '20px', 'text-align' => 'center',
    ]);

    $bottomBadge = '[data-vani-bottom-nav] [data-vani-cart-count]';
    $page->resize(390, 844)->assertVisible($bottomBadge);
    expect($style($page, $bottomBadge)['border-radius'])->toBe('9999px');

    $page->resize(1280, 800)->navigate('/thanh-toan');
    expect($style($page, '[data-checkout-summary] span.absolute[aria-label]'))->toBe([
        'position' => 'absolute', 'top' => '-8px', 'right' => '-8px', 'min-width' => '20px', 'height' => '20px', 'padding-left' => '6px',
        'border-radius' => '9999px', 'background-color' => 'rgb(24, 24, 22)', 'color' => 'rgb(255, 255, 255)', 'font-size' => '11px',
        'font-weight' => '500', 'line-height' => '20px', 'text-align' => 'center',
    ]);
});
