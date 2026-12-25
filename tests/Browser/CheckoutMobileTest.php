<?php

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Persistence\Models\CustomerAddress;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Extension\Application\Checkout\CheckoutFieldRegistry;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Ordering\Persistence\Models\Order;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Checkout trên điện thoại (stabilization S2): thanh tổng + "Đặt hàng" ở đáy màn hình, tìm phường/xã gõ không dấu, tính
| lại khi đổi phường, tóm tắt lỗi nhận focus, chọn địa chỉ đã lưu.
*/

beforeEach(function () {
    ['s' => $this->s] = C::store();
    $this->buyNow = fn () => visit("/san-pham/{$this->s->product->slug}?sku={$this->s->sku}")->on()->mobile()
        ->click('Mua ngay')
        ->assertPathIs('/thanh-toan');
});

it('khách vãng lai đặt COD trên điện thoại: tìm phường không dấu, bấm "Đặt hàng" ở thanh đáy', function () {
    $page = ($this->buyNow)();
    $page->assertVisible('[data-checkout-bar]')
        ->assertMissing('[data-checkout-summary] button[type="submit"]:not([name])')
        ->assertSeeIn('[data-checkout-bar]', '330.000')
        ->assertScript(<<<'JS'
            (() => {
                const casing = (selector) => getComputedStyle(document.querySelector(selector)).textTransform;
                return casing('legend.vani-checkout-heading') === 'uppercase'
                    && casing('label[for="contact.full_name"]') === 'uppercase'
                    && casing('[data-checkout-bar] button[type="submit"]') === 'uppercase'
                    && casing('[data-checkout-summary-toggle] [data-total]') === 'none';
            })()
            JS, true);

    $page->script("() => { document.querySelector('[data-checkout-summary]').dataset.stale = '1'; }");
    $page->fill('#contact\\.full_name', 'Nguyễn Thị Lan')
        ->fill('#contact\\.phone', '0912345678')
        ->select('#province_code', '29')
        ->assertVisible('[data-ward-filter]')
        ->type('[data-ward-filter]', 'phuong ben thanh')
        ->assertValue('#ward_code', '70101065')
        ->fill('#shipping_address\\.street_line', '12 Lê Lợi')
        ->wait(0.5)
        // Chọn phường → tính lại: khung tóm tắt là bản server vừa render (không còn đánh dấu cũ).
        ->assertScript("document.querySelector('[data-checkout-summary]').dataset.stale === undefined", true)
        ->click('[data-checkout-bar] button[type="submit"]')
        ->assertPathBeginsWith('/don-hang/')
        ->assertNoJavaScriptErrors();

    expect(Order::query()->count())->toBe(1)
        ->and(Order::query()->value('shipping_address'))->toMatchArray(['ward_code' => '70101065']);
});

it('còn ô bắt buộc trống: báo đúng từng ô, đưa tới ô đầu tiên, không tải lại trang; điền xong thì lỗi tắt', function () {
    $page = ($this->buyNow)();
    // Kiểm phần báo lỗi tại chỗ của JS: bấm trước khi JS tải xong thì server báo lỗi thay.
    $page->assertScript('document.readyState', 'complete')
        ->script('() => { window.checkoutNotReloaded = true; }');
    $page->click('[data-checkout-bar] button[type="submit"]')
        ->assertSee('Vui lòng nhập họ tên người nhận.')
        ->assertSee('Vui lòng nhập số điện thoại.')
        ->assertSee('Vui lòng chọn tỉnh/thành phố.')
        ->assertSee('Vui lòng chọn phường/xã.')
        ->assertSee('Vui lòng nhập số nhà, tên đường.')
        ->assertScript("document.activeElement?.id === 'contact.full_name'", true)
        // Ô đầu tiên nằm trọn trong màn hình, không bị thanh đặt hàng che.
        ->assertScript("(() => { const box = document.activeElement.getBoundingClientRect(); return box.top >= 0 && box.bottom <= document.querySelector('[data-checkout-bar]').getBoundingClientRect().top; })()", true)
        ->assertScript('window.checkoutNotReloaded', true);

    $page->fill('#contact\\.full_name', 'Nguyễn Thị Lan')
        ->fill('#contact\\.phone', '0912345678')
        ->select('#province_code', '29')
        ->type('[data-ward-filter]', 'phuong ben thanh')
        ->assertValue('#ward_code', '70101065')
        ->fill('#shipping_address\\.street_line', '12 Lê Lợi')
        ->wait(0.5)
        ->assertNotPresent('[data-checkout-form] [aria-invalid="true"], [data-checkout-form] .vani-field-error')
        ->click('[data-checkout-bar] button[type="submit"]')
        ->assertPathBeginsWith('/don-hang/')
        ->assertNoJavaScriptErrors();
    expect(Order::query()->count())->toBe(1);
});

it('trường của plugin theo ô tích: ẩn khi chưa tích, tích thì hiện và bắt buộc, bỏ tích thì đặt được và giữ chữ đã gõ', function () {
    app(CheckoutFieldRegistry::class)->register('vani.shipping-flat-rate', [
        FieldDefinition::bool('gift', 'Gói quà tặng'),
        FieldDefinition::string('gift_from', 'Tên người tặng', required: true)->onlyWhen('gift'),
        FieldDefinition::string('gift_message', 'Lời nhắn', required: true)->onlyWhen('gift'),
    ]);
    $id = '#extra\\.vani\\.shipping-flat-rate\\.';
    $page = ($this->buyNow)();
    $page->fill('#contact\\.full_name', 'Nguyễn Thị Lan')
        ->fill('#contact\\.phone', '0912345678')
        ->select('#province_code', '29')
        ->type('[data-ward-filter]', 'phuong ben thanh')
        ->fill('#shipping_address\\.street_line', '12 Lê Lợi')
        ->wait(0.5)
        ->assertMissing("{$id}gift_from")
        ->click("{$id}gift")
        ->assertVisible("{$id}gift_from")
        ->fill("{$id}gift_message", 'Chúc mừng')
        ->click('[data-checkout-bar] button[type="submit"]')
        ->assertSee('Tên người tặng không được để trống.')
        ->assertScript("document.activeElement?.id === 'extra.vani.shipping-flat-rate.gift_from'", true)
        ->click("{$id}gift")
        ->assertMissing("{$id}gift_from")
        ->assertNotPresent('[data-checkout-form] [aria-invalid="true"]')
        ->click("{$id}gift")
        ->assertValue("{$id}gift_message", 'Chúc mừng')
        ->click("{$id}gift")
        ->click('[data-checkout-bar] button[type="submit"]')
        ->assertPathBeginsWith('/don-hang/')
        ->assertNoJavaScriptErrors();
    expect(Order::query()->count())->toBe(1);
});

it('server từ chối: tóm tắt lỗi đầu trang nhận focus, sửa ô nào thì dòng lỗi của ô đó tắt', function () {
    $page = ($this->buyNow)();
    $page->fill('#contact\\.full_name', 'Nguyễn Thị Lan')
        ->fill('#contact\\.phone', '12345')
        ->select('#province_code', '29')
        ->type('[data-ward-filter]', 'phuong ben thanh')
        ->fill('#shipping_address\\.street_line', '12 Lê Lợi')
        ->wait(0.5)
        ->click('[data-checkout-bar] button[type="submit"]')
        ->assertPathIs('/thanh-toan')
        ->assertVisible('[data-checkout-errors]')
        ->assertScript("document.activeElement?.id === 'checkout-errors'", true)
        ->assertPresent('[data-checkout-errors] a[href="#contact.phone"]')
        ->fill('#contact\\.phone', '0912345678')
        ->assertNotPresent('[data-checkout-errors]')
        ->assertNotPresent('[data-checkout-form] [aria-invalid="true"]')
        ->assertNoJavaScriptErrors();

    expect(Order::query()->count())->toBe(0);
});

it('chỉ áp dụng báo giá mới nhất và giữ nút đặt hàng chờ báo giá', function () {
    $page = ($this->buyNow)();
    $page->script(<<<'JS'
        async () => {
            if (document.readyState !== 'complete') {
                await new Promise((resolve) => window.addEventListener('load', resolve, { once: true }));
            }
            const original = window.fetch;
            const form = document.querySelector('[data-checkout-form]');
            const radio = form.querySelector('input[name="payment_method"]');
            window.quoteRequests = [];
            window.fetch = (url, options) => options?.body?.get?.('action') === 'quote'
                ? new Promise((resolve) => window.quoteRequests.push({ resolve, signal: options.signal }))
                : original(url, options);
            window.completeQuote = async (index, total) => {
                const page = new DOMParser().parseFromString(document.documentElement.outerHTML, 'text/html');
                page.querySelector('[name="expected_total"]').setAttribute('value', total);
                window.quoteRequests[index].resolve(new Response(page.documentElement.outerHTML));
                await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
            };
            radio.dispatchEvent(new Event('change', { bubbles: true }));
            radio.dispatchEvent(new Event('change', { bubbles: true }));
            const submitter = form.querySelector('[data-checkout-bar] [data-checkout-submit]');
            window.placementPrevented = !form.dispatchEvent(new SubmitEvent('submit', { submitter, cancelable: true }));
        }
    JS);
    $page->assertScript('window.quoteRequests[0].signal.aborted', true)
        ->assertScript('window.placementPrevented', true)
        ->assertPresent('[data-checkout-bar] [data-checkout-submit][aria-disabled="true"]')
        ->script('() => window.completeQuote(1, 350000)');
    $page->assertValue('input[name="expected_total"]', '350000')
        ->script('() => window.completeQuote(0, 340000)');
    $page->assertValue('input[name="expected_total"]', '350000')
        ->assertNotPresent('[data-checkout-submit][aria-disabled="true"]')
        ->assertNoJavaScriptErrors();
});

it('khách chọn tỉnh trước khi JS của trang chạy: phường vẫn được tải', function () {
    // Script thường ở cuối trang chạy trước module của theme: đúng lúc khách mạng chậm chọn tỉnh.
    Event::listen(RequestHandled::class, function (RequestHandled $handled): void {
        if ($handled->request->is('thanh-toan') && str_contains((string) $handled->response->getContent(), 'id="province_code"')) {
            $handled->response->setContent(str_replace('</body>', "<script>document.getElementById('province_code').value = '29'</script></body>", (string) $handled->response->getContent()));
        }
    });

    ($this->buyNow)()
        ->assertValue('#province_code', '29')
        ->type('[data-ward-filter]', 'ben thanh')
        ->assertValue('#ward_code', '70101065')
        ->assertNoJavaScriptErrors();
});

it('cho phép tải lại phường khi mạng lỗi và giữ mã đang nhập khi cập nhật báo giá', function () {
    $page = ($this->buyNow)();
    $provinceForFailedRequest = $page->value('#province_code') === '29' ? '01' : '29';
    $page->offline()
        ->select('#province_code', $provinceForFailedRequest)
        ->assertVisible('[data-ward-retry]')
        ->online()
        ->click('[data-ward-retry]')
        ->assertVisible('[data-ward-filter]')
        ->select('#province_code', '29')
        ->click('[data-checkout-bar] a')
        ->assertScript("document.activeElement?.id === 'checkout-summary'", true)
        // Ô mã nằm trong popup (0.5.196): mở popup, gõ, đóng; báo giá thay khối tóm tắt (cả popup) vẫn phải giữ chữ đang gõ.
        ->click('[data-checkout-vouchers] [data-voucher-trigger]')
        ->fill('#voucher_code', 'MA-DANG-NHAP')
        ->click('#voucher-dialog-checkout [data-vani-modal-close]')
        ->select('#ward_code', '70101065')
        ->assertSeeIn('[data-checkout-quote-status]', 'Đã cập nhật')
        ->assertValue('#voucher_code', 'MA-DANG-NHAP')
        ->assertNoJavaScriptErrors();
});

it('điện thoại: tóm tắt đơn thu gọn sau nút kèm tổng, bấm mở / đóng, giữ trạng thái khi tính lại; link ở thanh đáy mở tóm tắt; máy tính luôn hiện', function () {
    $toggle = '[data-checkout-summary-toggle]';
    $page = ($this->buyNow)();
    $page->assertVisible($toggle)
        ->assertSeeIn($toggle, 'Hiện tóm tắt đơn hàng')
        ->assertSeeIn($toggle, '330.000')
        ->assertMissing('#checkout-summary')
        ->click($toggle)
        ->assertVisible('#checkout-summary')
        ->assertSeeIn($toggle, 'Ẩn tóm tắt đơn hàng')
        ->select('#province_code', '29')
        ->type('[data-ward-filter]', 'phuong ben thanh')
        ->assertSeeIn('[data-checkout-quote-status]', 'Đã cập nhật')
        ->assertVisible('#checkout-summary')
        ->assertSeeIn($toggle, 'Ẩn tóm tắt đơn hàng')
        ->click($toggle)
        ->assertMissing('#checkout-summary')
        ->assertSeeIn($toggle, 'Hiện tóm tắt đơn hàng')
        ->click('[data-checkout-bar] a')
        ->assertVisible('#checkout-summary')
        ->assertScript("document.activeElement?.id === 'checkout-summary'", true)
        ->resize(1280, 800)
        ->assertMissing($toggle)
        ->assertVisible('#checkout-summary');

    $page->resize(375, 812)->click($toggle)->assertMissing('#checkout-summary')
        ->resize(1280, 800)->assertVisible('#checkout-summary')
        // Máy tính: khung tóm tắt dính đầu màn hình khi cuộn form.
        ->assertScript("(async () => { scrollTo(0, 600); await new Promise((resolve) => requestAnimationFrame(resolve)); return scrollY > 100 && Math.round(document.querySelector('#checkout-summary').getBoundingClientRect().top) >= 0; })()", true)
        ->assertNoJavaScriptErrors();
});

it('áp, nhập sai và bỏ mã giảm giá trong popup không tải lại trang (như trang giỏ)', function () {
    C::promotion(['name' => 'Giảm 10%'], ['GIAM10' => null]);
    $dialog = '#voucher-dialog-checkout';
    $page = ($this->buyNow)();
    // Kiểm phần báo lỗi tại chỗ của JS: bấm trước khi JS tải xong thì server báo lỗi thay.
    $page->assertScript('document.readyState', 'complete')
        ->script('() => { window.checkoutNotReloaded = true; }');

    $page->click('[data-checkout-summary-toggle]')
        ->click('[data-checkout-vouchers] [data-voucher-trigger]')
        ->fill('#voucher_code', 'GIAM10')
        ->click("{$dialog} button[name=\"action\"][value=\"quote\"]")
        ->assertSeeIn('[data-checkout-bar]', '300.000')
        ->assertMissing("{$dialog}[open]")
        ->assertSeeIn('[data-vani-toast="success"]', __('storefront::messages.voucher_applied', ['code' => 'GIAM10']))
        ->assertSeeIn('[data-checkout-vouchers] [data-voucher-trigger]', 'GIAM10')
        ->assertScript('document.activeElement?.matches("[data-voucher-trigger]")', true)
        ->assertValue('input[name="expected_total"]', '300000')
        // Mã không dùng được: không gắn, dòng nhắc trong khung tóm tắt.
        ->click('[data-checkout-vouchers] [data-voucher-trigger]')
        ->fill('#voucher_code', 'KHONG-CO')
        ->click("{$dialog} button[name=\"action\"][value=\"quote\"]")
        ->assertVisible('[data-voucher-notice]')
        ->assertSeeIn('[data-checkout-bar]', '300.000')
        ->click('[data-checkout-vouchers] [data-voucher-trigger]')
        ->assertValue('#voucher_code', '')
        ->click("{$dialog} button[name=\"voucher_remove\"]")
        ->assertSeeIn('[data-checkout-bar]', '330.000')
        ->assertMissing('[data-checkout-vouchers] [data-voucher-chip]')
        ->assertSeeIn('[data-vani-toast="success"]', __('storefront::messages.voucher_code_removed', ['code' => 'GIAM10']))
        ->assertScript('window.checkoutNotReloaded', true)
        ->assertPathIs('/thanh-toan')
        ->assertNoJavaScriptErrors();
});

it('khách đăng nhập chọn địa chỉ đã lưu: điền người nhận, tỉnh, phường', function () {
    $customer = H::account('0912345678');
    foreach ([['Nhà', '01', 'Thành phố Hà Nội', '10101003', 'Phường Ba Đình', true], ['Công ty', '29', 'Thành phố Hồ Chí Minh', '70101065', 'Phường Bến Thành', false]] as [$label, $province, $provinceName, $ward, $wardName, $default]) {
        CustomerAddress::query()->create([
            'customer_id' => $customer->id, 'label' => $label, 'full_name' => "Người nhận {$label}", 'phone' => '+84987654321',
            'province_code' => $province, 'province_name' => $provinceName, 'ward_code' => $ward, 'ward_name' => $wardName,
            'street_line' => "Số 1 {$label}", 'is_default' => $default,
        ]);
    }
    // Cùng một trang trình duyệt (cùng phiên): đăng nhập rồi mua ngay.
    $page = visit('/tai-khoan/dang-nhap')->on()->mobile()
        ->fill('email', $customer->email)->fill('password', H::PASSWORD)->click('form[data-vani-login]:has(#vani-page-login-email) button[type="submit"]')->wait(1)
        ->assertPathIs('/tai-khoan')
        ->navigate("/san-pham/{$this->s->product->slug}?sku={$this->s->sku}")
        ->click('Mua ngay')
        ->assertPathIs('/thanh-toan');
    $page->assertValue('#contact\\.full_name', 'Người nhận Nhà')
        ->assertValue('#ward_code', '10101003')
        ->select('[data-checkout-saved-address]', (string) CustomerAddress::query()->where('label', 'Công ty')->value('id'))
        ->wait(1)
        ->assertValue('#contact\\.full_name', 'Người nhận Công ty')
        ->assertValue('#shipping_address\\.street_line', 'Số 1 Công ty')
        ->assertValue('#province_code', '29')
        ->assertValue('#ward_code', '70101065')
        ->assertNoJavaScriptErrors();
});
