<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Application\Menus\MenuRepository;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';

it('cập nhật giá, tài khoản và số món sau khi khách đăng nhập', function (string $mode) {
    config(['vanishop.storefront.page_cache.mode' => $mode]);
    $cachePages = $mode !== 'off';
    T::seed(fn () => app(Settings::class)->set('core', 'storefront.price_visibility', 'members'));
    ['s' => $variant] = C::store();
    $customer = H::account('0912345678');

    $page = visit('/')
        ->assertScript('document.documentElement.hasAttribute("data-vani-session")', $cachePages)
        ->assertAttributeContains('header [data-vani-account]', 'href', '/tai-khoan/dang-nhap')
        ->assertMissing('[data-vani-header="desktop"] [data-vani-cart-count]')
        ->assertVisible('[data-vani-price-for]')
        ->assertNoJavaScriptErrors();

    $page->navigate('/tai-khoan/dang-nhap')
        ->fill('email', $customer->email)->fill('password', H::PASSWORD)
        ->click('form[data-vani-login]:has(#vani-page-login-email) button[type="submit"]')
        ->assertPathIs('/tai-khoan')
        ->navigate("/san-pham/{$variant->product->slug}?sku={$variant->sku}")
        ->waitForEvent('networkidle')
        ->waitForText('300.000')
        ->assertScript("performance.getEntriesByType('resource').filter((entry) => new URL(entry.name).pathname.endsWith('/me/prices')).length", 1);

    if ($cachePages) {
        $page->assertMissing('[data-vani-price-for]')
            ->assertScript("(() => { const entry = performance.getEntriesByType('resource').find(({ name }) => new URL(name).pathname.endsWith('/me/prices')); if (!entry) return false; const query = new URL(entry.name).searchParams; return query.has('product_ids[]') && query.has('variant_ids[]'); })()", true);
    }

    $page->click('form[data-variant-form] button[type="submit"]:not([name])')
        ->assertVisible('dialog[data-vani-offcanvas-cart][open]')
        ->assertSeeIn('[data-vani-mini-cart-body]', 'Đầm lụa')
        ->navigate('/')
        ->assertSeeIn('[data-vani-header="desktop"] [data-vani-cart-count]', '1')
        ->assertAttributeContains('header [data-vani-account]', 'href', '/tai-khoan')
        ->assertAttributeDoesntContain('header [data-vani-account]', 'href', '/dang-nhap')
        ->assertScript('window.vaniSession.signed_in', true)
        ->assertNoJavaScriptErrors();
})->with(['off', 'app', 'cdn']);

it('ẩn giá với khách chưa đăng nhập: vùng DOM thay sau (lọc danh sách, giỏ mini, plugin) cũng được điền giá cho khách đã đăng nhập', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    T::seed(fn () => app(Settings::class)->set('core', 'storefront.price_visibility', 'members'));
    ['s' => $variant] = C::store();
    $customer = H::account('0912345678');
    $productId = $variant->product_id;

    $page = visit('/tai-khoan/dang-nhap')
        ->fill('email', $customer->email)->fill('password', H::PASSWORD)
        ->click('form[data-vani-login]:has(#vani-page-login-email) button[type="submit"]')
        ->assertPathIs('/tai-khoan')
        ->navigate('/')
        ->assertScript('window.vaniSession.signed_in', true);

    $page->script(<<<JS
        () => {
            const box = document.createElement('div');
            box.id = 'vani-test-replaced';
            box.innerHTML = '<span data-vani-price-for="{$productId}">Đăng nhập để xem giá</span>';
            document.body.append(box);
            document.dispatchEvent(new CustomEvent('vani:content-updated', { detail: { element: box } }));
        }
    JS);
    $page->waitForText('200.000')
        ->assertSeeIn('#vani-test-replaced', '300.000')
        ->assertMissing('#vani-test-replaced [data-vani-price-for]')
        ->assertNoJavaScriptErrors();
});

it('trang khôi phục từ back/forward cache lấy lại phiên: số món mới; /_vani/phien lỗi thì thử lại, gọi cùng lúc chỉ một request', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    ['s' => $variant] = C::store();

    $page = visit('/')->assertMissing('[data-vani-header="desktop"] [data-vani-cart-count]')->assertNoJavaScriptErrors();
    // Tab khác thêm vào giỏ (cùng phiên), rồi khách bấm Back về trang cũ.
    $page->script(<<<JS
        async () => {
            await fetch('/gio-hang', { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ variant_id: {$variant->id}, quantity: 2 }) });
            const original = window.fetch;
            window.sessionCalls = 0;
            window.fetch = (url, options) => {
                if (String(url).includes('/_vani/phien')) {
                    window.sessionCalls++;
                    if (window.sessionCalls === 1) return Promise.reject(new TypeError('mạng lỗi'));
                }
                return original(url, options);
            };
            window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
            window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
        }
    JS);
    $page->assertSeeIn('[data-vani-header="desktop"] [data-vani-cart-count]', '2')
        ->assertScript('window.sessionCalls', 2)
        ->assertNoJavaScriptErrors();
});

it('trang giỏ khôi phục từ back/forward cache hiện món vừa thêm ở trang khác', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    ['s' => $variant] = C::store();

    $page = visit('/gio-hang')->assertMissing('[data-vani-cart-page] input[id^="qty-"]')->assertNoJavaScriptErrors();
    $page->script(<<<JS
        async () => {
            await fetch('/gio-hang', { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ variant_id: {$variant->id}, quantity: 2 }) });
            window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
        }
    JS);
    $page->assertPresent('[data-vani-cart-page] input[id^="qty-"]')->assertNoJavaScriptErrors();
});

it('trang công khai khôi phục từ back/forward cache: dưới 5 phút giữ nguyên, quá hạn thì tải lại để có giá mới', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    ['s' => $variant] = C::store();

    $page = visit("/san-pham/{$variant->product->slug}")->assertNoJavaScriptErrors();
    $restore = fn (int $minutes) => $page->script(<<<JS
        () => {
            window.restoredPage = true;
            const now = Date.now();
            Date.now = () => now + {$minutes} * 60 * 1000;
            window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
        }
    JS);

    $restore(1);
    $page->wait(1)->assertScript('window.restoredPage === true', true);
    $restore(6);
    $page->wait(1)->assertScript('window.restoredPage === undefined', true)->assertNoJavaScriptErrors();
});

it('Escape giữ hộp gợi ý ẩn khi phản hồi đến chậm, đóng modal trả focus về nút tìm kiếm', function () {
    C::store();
    $opener = '[data-vani-bottom-nav] [data-vani-drawer-open="vani-search-drawer"]';
    $input = '#vani-search-q';
    $box = '#vani-search-drawer [data-vani-suggest-box]';
    $page = visit('/')->resize(375, 812)->click($opener)
        // Mở ra là gõ được ngay.
        ->assertScript("document.activeElement === document.querySelector('{$input}')", true)
        ->fill($input, 'lua')
        ->assertSeeIn($box, 'Đầm lụa');

    $page->script(<<<'JS'
        () => {
            const fetchOriginal = window.fetch;
            window.delayedSuggestionReady = new Promise((ready) => {
                window.fetch = async (url, options) => {
                    if (new URL(url, location.href).searchParams.get('q') !== 'dam') {
                        return fetchOriginal(url, options);
                    }
                    const response = await fetchOriginal(url, { ...options, signal: undefined });
                    const data = await response.json();
                    return new Promise((resolve) => {
                        window.finishDelayedSuggestion = () => resolve({ ok: response.ok, json: async () => data });
                        ready(true);
                    });
                };
            });
        }
    JS);
    $page->fill($input, 'dam')
        ->assertScript('window.delayedSuggestionReady', true)
        ->keys($input, 'Escape');
    $page->script('() => { window.finishDelayedSuggestion(); return new Promise(requestAnimationFrame); }');
    $page->assertScript("document.querySelector('{$box}').childElementCount", 0)
        ->assertAttribute($box, 'hidden', '')
        ->keys('#vani-search-drawer [data-vani-drawer-close]', 'Enter')
        ->assertMissing('#vani-search-drawer')
        ->assertScript('document.activeElement.matches(\'[data-vani-bottom-nav] [data-vani-drawer-open="vani-search-drawer"]\')', true)
        ->assertNoJavaScriptErrors();
});

it('tìm kiếm: phủ kín màn hình điện thoại, hộp nổi giữa màn hình máy tính; có từ khoá, liên kết nhanh, sản phẩm; gợi ý thay chỗ các phần đó', function (int $width, int $height, string $frame) {
    T::seed(fn () => app(Settings::class)->set('core', 'storefront.popular_searches', 'áo linen'));
    $menus = app(MenuRepository::class);
    $menus->saveDraft('search', [['link' => ['type' => 'route', 'value' => 'storefront.track'], 'label' => ['vi' => 'Tra cứu đơn']]]);
    $menus->publish('search');
    C::store();
    $drawer = '#vani-search-drawer';
    $page = visit('/')->resize($width, $height);
    $page->script("() => [...document.querySelectorAll('[data-vani-drawer-open=\"vani-search-drawer\"]')].find((button) => button.checkVisibility()).click()");
    $page->wait(0.4)
        ->assertScript("(() => { const box = document.querySelector('{$drawer}').getBoundingClientRect(); return [box.x, box.y, box.width, box.height].join(); })()", $frame)
        ->assertSeeIn("{$drawer} [data-vani-search-popular]", 'áo linen')
        ->assertSeeIn("{$drawer} [data-vani-search-links]", 'Tra cứu đơn')
        // Dải sản phẩm tải khi mở khung, link tới trang sản phẩm.
        ->assertSeeIn("{$drawer} [data-vani-search-products]", 'Đầm lụa')
        ->assertAttributeContains("{$drawer} [data-vani-search-products] a", 'href', '/san-pham/')
        ->fill('#vani-search-q', 'lua')
        ->assertSeeIn("{$drawer} [data-vani-suggest-box]", 'Đầm lụa')
        ->assertMissing("{$drawer} [data-vani-search-popular]")
        ->fill('#vani-search-q', 'zzzq')
        ->assertSeeIn("{$drawer} [data-vani-suggest-status]", 'zzzq')
        ->assertVisible("{$drawer} [data-vani-search-popular]")
        ->click("{$drawer} [data-vani-drawer-close]")
        ->assertMissing($drawer)
        ->assertNoJavaScriptErrors();
})->with([[375, 812, '0,0,375,812'], [1280, 800, '384,32,512,736']]);

it('điện thoại: header gồm menu · logo · giỏ, thanh điều hướng đáy (tìm kiếm · giỏ · tài khoản) không che thanh tổng tiền giỏ; máy tính giữ header đầy đủ', function () {
    ['s' => $variant] = C::store();
    $mobileHeader = '[data-vani-header="mobile"]';
    $page = visit('/')->resize(375, 812)
        ->assertScript("[...document.querySelectorAll('{$mobileHeader} a, {$mobileHeader} button')].map((element) => element.matches('[data-vani-mobile-menu-open]') ? 'menu' : (element.matches('[data-vani-cart-open]') ? 'cart' : 'logo')).join()", 'menu,logo,cart')
        ->assertScript("(() => { const logo = document.querySelector('{$mobileHeader} a:not([data-vani-cart-open])').getBoundingClientRect(); return Math.abs(logo.left + logo.width / 2 - innerWidth / 2) < 2; })()", true)
        ->assertMissing('[data-vani-header="desktop"]')
        ->assertScript("[...document.querySelectorAll('[data-vani-bottom-nav] a')].map((tab) => tab.textContent.trim()).join()", 'Tìm kiếm,Giỏ hàng,Tài khoản')
        ->assertMissing('[data-vani-bottom-nav] a[aria-current]')
        ->click("{$mobileHeader} [data-vani-mobile-menu-open]")
        ->assertVisible('#vani-mobile-menu[open]')
        ->keys('#vani-mobile-menu', 'Escape')
        ->assertMissing('#vani-mobile-menu[open]')
        ->click('[data-vani-bottom-nav] a[data-vani-drawer-open="vani-search-drawer"]')
        ->assertVisible('#vani-search-drawer[open]')
        ->keys('#vani-search-drawer', 'Escape')
        ->assertNoJavaScriptErrors();

    $page->script("() => fetch('/gio-hang', { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ variant_id: {$variant->id}, quantity: 1 }) })");
    $page->navigate('/gio-hang')
        ->assertScript('new URL(document.querySelector(\'[data-vani-bottom-nav] a[aria-current="page"]\').href).pathname', '/gio-hang')
        ->assertScript('document.querySelector("[data-cart-bottom]").getBoundingClientRect().bottom <= document.querySelector("[data-vani-bottom-nav]").getBoundingClientRect().top + 1', true)
        ->resize(1280, 800)
        ->assertMissing('[data-vani-bottom-nav]')
        ->assertMissing($mobileHeader)
        ->assertVisible('[data-vani-header="desktop"] [data-vani-search-open]')
        ->assertVisible('[data-vani-header="desktop"] [data-vani-account]')
        ->assertNoJavaScriptErrors();
});
