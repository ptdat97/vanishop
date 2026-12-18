<?php

use Modules\Catalog\Application\Products\ProductOptions;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

it('thêm sản phẩm chỉ có một SKU từ trang mobile mà không yêu cầu chọn biến thể', function () {
    ['location' => $location] = C::store();
    $product = T::product(null, ['name' => 'Khăn lụa']);
    $variant = T::seed(fn () => app(ProductOptions::class)->createVariant($product, [], ['sku' => 'KHAN-LUA']));
    P::priceList([], [$variant->id => [200_000]]);
    I::stock($location, $variant->id, 5);

    visit("/san-pham/{$product->slug}")->on()->mobile()->resize(390, 550)
        ->assertPresent('input[type="hidden"][name="variant_id"]')
        ->assertVisible('[data-pdp-shortcut]')
        ->click('[data-pdp-shortcut] a')
        ->assertScript("document.activeElement?.id === 'vani-purchase'", true)
        ->assertMissing('[data-pdp-shortcut]')
        ->click('[data-pdp-purchase]')
        ->assertVisible('[data-vani-offcanvas-cart][open]')
        ->assertSeeIn('[data-vani-mini-cart-body]', 'Khăn lụa')
        ->assertNoJavaScriptErrors();
});

it('bấm thêm hai lần chỉ thêm một món và phát một sự kiện, giỏ mini cho phép đổi số lượng', function () {
    ['s' => $variant] = C::store();
    $page = visit("/san-pham/{$variant->product->slug}?sku={$variant->sku}")->on()->mobile();
    $page->script(<<<'JS'
        () => {
            window.cartAdds = 0;
            document.addEventListener('vani:cart-updated', ({ detail }) => {
                if (detail.action === 'add') window.cartAdds++;
            });
            const form = document.querySelector('form[data-variant-form]');
            const add = form.querySelector('button[type=submit]:not([name])');
            form.requestSubmit(add);
            form.requestSubmit(add);
        }
    JS);
    $page->assertVisible('dialog[data-vani-offcanvas-cart][open]')
        // Đã thêm: toast nằm trong giỏ mini đang mở nên bấm đóng được.
        ->assertVisible('[data-vani-offcanvas-cart] [data-vani-toast="success"]')
        ->click('[data-vani-offcanvas-cart] [data-vani-toast-close]')
        ->assertMissing('[data-vani-toast]')
        ->assertSeeIn('[data-vani-header="mobile"] [data-vani-cart-count]', '1')
        ->assertScript('window.cartAdds', 1);
    $page->script(<<<'JS'
        () => {
            const originalFetch = window.fetch;
            let offline = false;
            window.fetch = async (url, options) => {
                if (options?.method === 'POST') offline = true;
                if (offline) {
                    if (url === window.vani.urls.cart && options?.method === 'GET') window.fetch = originalFetch;
                    throw new TypeError('Connection lost');
                }
                return originalFetch(url, options);
            };
        }
    JS);
    $page->click('[data-cart-quantity][data-quantity="2"]')
        ->assertSeeIn('[data-vani-offcanvas-cart] [data-vani-toast="error"]', 'Connection lost')
        ->click('[data-vani-toast-close]')
        ->assertMissing('[data-vani-toast]')
        ->click('[data-cart-quantity][data-quantity="2"]')
        ->assertSeeIn('[data-vani-header="mobile"] [data-vani-cart-count]', '2')
        // Đổi số lượng không bật toast che nút; trình đọc màn hình vẫn được báo.
        ->assertMissing('[data-vani-toast]')
        ->assertScript("document.querySelector('[data-vani-cart-status]').textContent !== ''", true)
        ->navigate('/gio-hang')
        ->assertValue('input[data-autosubmit]', '2')
        ->assertNoJavaScriptErrors();
});

it('trang giỏ: xoá dòng báo bằng toast; thông báo của lần chuyển trang cũng thành toast, không in hai lần', function () {
    ['s' => $variant] = C::store();
    $page = visit("/san-pham/{$variant->product->slug}?sku={$variant->sku}")->on()->mobile()
        ->click('[data-pdp-purchase]')
        ->assertVisible('[data-vani-offcanvas-cart][open]')
        ->navigate('/gio-hang')
        ->assertMissing('[data-vani-toast]');
    $page->script("() => document.querySelector('[data-cart-remove-form]').requestSubmit()");
    $page->assertSeeIn('[data-vani-toast="success"]', __('storefront::messages.cart_line_removed'))
        ->navigate('/tai-khoan/quen-mat-khau')
        ->fill('email', 'khach@example.com');
    $page->script("() => document.querySelector('main form input[name=email]').form.submit()");
    $page->assertSeeIn('[data-vani-toast="success"]', __('storefront::messages.password_reset_sent'))
        ->assertScript("document.querySelectorAll('[data-vani-notification]').length", 0)
        ->assertNoJavaScriptErrors();
});

it('mất phản hồi sau khi máy chủ thêm hàng: mở giỏ với số lượng đã ghi đúng một lần', function () {
    ['s' => $variant] = C::store();
    $page = visit("/san-pham/{$variant->product->slug}?sku={$variant->sku}")->on()->mobile();
    $page->script(<<<'JS'
        () => {
            const originalFetch = window.fetch;
            window.fetch = async (url, options) => {
                const response = await originalFetch(url, options);
                if (url === window.vani.urls.cart_add && options?.method === 'POST' && response.ok) {
                    throw new TypeError('Connection lost');
                }
                return response;
            };
        }
    JS);
    $page->click('form[data-variant-form] button[type="submit"]:not([name])')
        ->assertPathIs('/gio-hang')
        ->assertValue('input[data-autosubmit]', '1')
        ->assertNoJavaScriptErrors();
});

it('giỏ ở 320px giữ nút thanh toán trong tầm tay và giữ focus khi tăng số lượng', function () {
    ['s' => $variant] = C::store();
    $page = visit("/san-pham/{$variant->product->slug}?sku={$variant->sku}")->on()->mobile()
        ->click('[data-pdp-purchase]')
        ->assertVisible('[data-vani-offcanvas-cart][open]')
        ->navigate('/gio-hang')
        ->resize(320, 550);

    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertScript("document.querySelector('[data-cart-bottom]').getBoundingClientRect().bottom <= innerHeight", true)
        ->click('[data-cart-step="1"]')
        ->assertValue('input[data-autosubmit]', '2')
        ->assertScript("document.activeElement?.dataset.cartStep === '1'", true)
        ->assertSeeIn('[data-cart-bottom]', '600.000')
        ->assertNoJavaScriptErrors();
});

it('chọn / bỏ chọn dòng ở trang giỏ tính lại tạm tính tại chỗ, không báo lỗi', function () {
    ['s' => $s, 'm' => $m] = C::store();
    $page = visit("/san-pham/{$s->product->slug}?sku={$s->sku}")->on()->mobile()
        ->click('[data-pdp-purchase]')
        ->assertVisible('[data-vani-offcanvas-cart][open]')
        ->navigate("/san-pham/{$m->product->slug}?sku={$m->sku}")
        ->click('[data-pdp-purchase]')
        ->assertVisible('[data-vani-offcanvas-cart][open]')
        ->navigate('/gio-hang')
        ->assertSeeIn('[data-vani-value="cart.selected_subtotal"]', '500.000');
    $page->script('() => { window.cartNotReloaded = true; }');
    $lineOfS = (int) $page->script("() => document.querySelector('[data-select-line]:checked').value");

    $page->click("#cart-select-{$lineOfS}")
        ->assertSeeIn('[data-vani-value="cart.selected_subtotal"]', '200.000')
        ->assertNotChecked("#cart-select-{$lineOfS}")
        ->assertMissing('[data-vani-toast="error"]')
        ->click('#cart-select-all')
        ->assertSeeIn('[data-vani-value="cart.selected_subtotal"]', '500.000')
        ->assertChecked("#cart-select-{$lineOfS}")
        ->assertScript('window.cartNotReloaded', true)
        ->assertNoJavaScriptErrors();
});

it('ở trang giỏ: nút giỏ và cart.open() không mở giỏ mini; thêm hàng cập nhật ngay trang giỏ', function () {
    ['s' => $variant] = C::store();
    $miniCart = '[data-vani-offcanvas-cart][open]';
    $page = visit("/san-pham/{$variant->product->slug}?sku={$variant->sku}")->on()->mobile()
        ->click('[data-pdp-purchase]')
        ->assertVisible($miniCart)
        ->navigate('/gio-hang');

    $page->click('[data-vani-header="mobile"] [data-vani-cart-open]')
        ->wait(0.3)
        ->assertMissing($miniCart)
        ->click('[data-vani-bottom-nav] [data-vani-cart-open]')
        ->wait(0.3)
        ->assertMissing($miniCart)
        ->assertPathIs('/gio-hang')
        ->assertNotPresent('[data-vani-cart-open][aria-haspopup]');

    $page->script("() => window.vani.cart.add({$variant->id}, 1).then((state) => window.vani.cart.open(state))");
    $page->assertMissing($miniCart)
        ->assertVisible('[data-vani-toast="success"]')
        ->assertValue('[data-vani-cart-page] [data-autosubmit]', '2')
        ->assertNoJavaScriptErrors();
});
