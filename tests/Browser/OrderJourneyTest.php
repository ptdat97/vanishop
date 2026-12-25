<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Pricing\Persistence\Models\PriceList;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Luồng đặt hàng trọn vẹn theo hành vi khách: tìm → xem sản phẩm → chọn phân loại → giỏ mini → trang giỏ → thanh toán →
| trang đơn → tra cứu đơn. Chỉ thao tác như người dùng (bấm, gõ, chọn); kiểm số tiền ở từng bước.
| Giá: size S 300.000 ₫, size M 200.000 ₫; phí giao mặc định 30.000 ₫.
*/

beforeEach(function () {
    ['s' => $this->s, 'm' => $this->m, 'location' => $this->location] = C::store();
    // Ô size của biến thể M (trục size: mã option khác của S).
    $this->mSize = $this->m->optionValues()->pluck('option_values.id')->diff($this->s->optionValues()->pluck('option_values.id'))->sole();
});

it('khách vãng lai trên máy tính: tìm → chọn size → giỏ mini → trang giỏ → thanh toán COD → trang đơn → tra cứu đơn', function () {
    $page = visit('/')->on()->desktop();
    $page->script('() => { window.journeyNotReloaded = true; }');

    // Tìm sản phẩm rồi mở trang sản phẩm từ kết quả.
    $page->navigate('/tim-kiem?q='.urlencode('Đầm lụa'))
        ->assertSee('Đầm lụa')
        ->click('.vani-product-card-link')
        ->assertPathBeginsWith('/san-pham/');

    // Chọn size M (200.000 ₫) rồi thêm vào giỏ: giỏ mini mở, có món vừa thêm.
    $page->click("label:has(input[data-option-id=\"{$this->mSize}\"])")
        ->assertQueryStringHas('sku', $this->m->sku)
        ->click('[data-pdp-purchase]')
        ->assertVisible('[data-vani-offcanvas-cart][open]')
        ->assertSeeIn('[data-vani-mini-cart-body]', 'Đầm lụa')
        ->assertSeeIn('[data-vani-mini-cart-body] dl', '200.000');

    // Sang trang giỏ từ giỏ mini, tăng số lượng lên 2.
    $page->click('[data-vani-offcanvas-cart][open] a[href$="/gio-hang"]')
        ->assertPathIs('/gio-hang')
        ->click('[data-cart-step="1"]')
        ->assertValue('input[data-autosubmit]', '2')
        ->assertSeeIn('[data-vani-value="cart.selected_subtotal"]', '400.000');

    // Thanh toán: điền liên hệ, địa chỉ, chọn phường bằng cách gõ không dấu, đặt hàng.
    $page->click('[data-cart-bottom] a[href$="/thanh-toan"]')
        ->assertPathIs('/thanh-toan')
        ->assertSeeIn('[data-vani-value="quote.subtotal"]', '400.000')
        ->fill('#contact\\.full_name', 'Trần Minh Anh')
        ->fill('#contact\\.phone', '0987654321')
        ->select('#province_code', '29')
        ->type('[data-ward-filter]', 'ben thanh')
        ->assertValue('#ward_code', '70101065')
        ->fill('#shipping_address\\.street_line', '45 Nguyễn Huệ')
        ->wait(0.5)
        ->assertSeeIn('[data-vani-value="quote.total"]', '430.000')
        ->click('[data-checkout-submit]:visible')
        ->assertPathBeginsWith('/don-hang/');

    $order = Order::query()->sole();
    expect($order->total_amount)->toBe(430_000)->and($order->payment_method)->toBe('cod');
    $page->assertSee($order->number)
        ->assertSee('430.000')
        ->assertNoJavaScriptErrors();

    // Tra cứu đơn bằng mã đơn + số điện thoại.
    $page->navigate('/tra-cuu-don')
        ->fill('#number', $order->number)
        ->fill('#track-phone', '0987654321')
        ->press('Tra cứu')
        ->assertSee($order->number)
        ->assertSee('430.000')
        ->assertNoJavaScriptErrors();
});

it('khách đăng nhập trên điện thoại: hai size vào giỏ, bỏ chọn một, áp mã ở giỏ, thanh toán phần đã chọn, xem và huỷ đơn trong tài khoản', function () {
    C::promotion(['name' => 'Giảm 10%'], ['GIAM10' => null]);
    $customer = H::account('0912345678');
    $page = visit('/tai-khoan/dang-nhap')->on()->mobile()
        ->fill('email', $customer->email)->fill('password', H::PASSWORD)->click('form[data-vani-login]:has(#vani-page-login-email) button[type="submit"]')->wait(1)
        ->assertPathIs('/tai-khoan');

    // Thêm size S rồi size M từ cùng trang sản phẩm.
    $page->navigate("/san-pham/{$this->s->product->slug}?sku={$this->s->sku}")
        ->click('[data-pdp-purchase]')
        ->assertVisible('[data-vani-offcanvas-cart][open]')
        ->navigate("/san-pham/{$this->s->product->slug}?sku={$this->s->sku}")
        ->click("label:has(input[data-option-id=\"{$this->mSize}\"])")
        ->assertQueryStringHas('sku', $this->m->sku)
        ->click('[data-pdp-purchase]')
        ->assertVisible('[data-vani-offcanvas-cart][open]')
        ->assertSeeIn('[data-vani-header="mobile"] [data-vani-cart-count]', '2');

    // Trang giỏ: bỏ chọn size S, áp mã GIAM10 → tạm tính 200.000, giảm 20.000.
    $page->navigate('/gio-hang')
        ->assertSeeIn('[data-vani-value="cart.selected_subtotal"]', '500.000');
    $lineOfS = (int) $page->script("() => [...document.querySelectorAll('[data-select-line]')].find((input) => input.closest('li, article, [data-cart-line]')?.textContent.includes('300.000'))?.value");
    expect($lineOfS)->toBeGreaterThan(0);
    $page->click("#cart-select-{$lineOfS}")
        ->assertSeeIn('[data-vani-value="cart.selected_subtotal"]', '200.000')
        ->click('[data-cart-voucher] [data-voucher-trigger]')
        ->fill('#voucher-code-cart', 'GIAM10')
        ->click('[data-cart-voucher-form] button[type="submit"]')
        ->assertSeeIn('[data-cart-voucher] [data-voucher-trigger]', 'GIAM10')
        ->assertNoJavaScriptErrors();

    // Thanh toán: chỉ dòng size M; 200.000 − 20.000 + 30.000 phí giao = 210.000.
    $page->click('[data-cart-bottom] a[href$="/thanh-toan"], [data-cart-bottom] [data-cart-checkout-form] button')
        ->assertPathIs('/thanh-toan')
        ->click('[data-checkout-summary-toggle]')
        ->assertSeeIn('[data-vani-value="quote.subtotal"]', '200.000')
        ->assertSeeIn('[data-vani-value="quote.discount"]', '20.000')
        ->click('[data-checkout-summary-toggle]')
        ->fill('#contact\\.full_name', 'Lê Thu Hà')
        ->select('#province_code', '01')
        ->type('[data-ward-filter]', 'ba dinh')
        ->assertValue('#ward_code', '10101003')
        ->fill('#shipping_address\\.street_line', '8 Điện Biên Phủ')
        ->wait(0.5)
        ->assertSeeIn('[data-checkout-bar]', '210.000')
        ->click('[data-checkout-bar] [data-checkout-submit]')
        ->assertPathBeginsWith('/don-hang/')
        ->assertNoJavaScriptErrors();

    $order = Order::query()->sole();
    expect($order->total_amount)->toBe(210_000)
        ->and($order->discount_amount)->toBe(20_000)
        ->and($order->customer_id)->toBe($customer->id)
        ->and($order->lines()->pluck('variant_id')->all())->toBe([$this->m->id]);

    // Giỏ còn size S chưa mua; số trên header theo đó.
    $page->navigate('/gio-hang')
        ->assertSeeIn('[data-vani-value="cart.selected_subtotal"]', '300.000')
        ->assertSeeIn('[data-vani-header="mobile"] [data-vani-cart-count]', '1');

    // Tài khoản → đơn hàng → chi tiết → huỷ đơn.
    $page->navigate('/tai-khoan/don-hang')
        ->click($order->number)
        ->assertPathIs("/tai-khoan/don-hang/{$order->public_id}")
        ->assertSee('210.000');
    $reason = (string) $page->script("() => document.querySelector('#reason_code option:not([value=\\\"\\\"])')?.value");
    $page->select('#reason_code', $reason)
        ->press('Huỷ đơn')
        ->assertNoJavaScriptErrors();
    expect($order->refresh()->order_status)->toBe(OrderStatus::Cancelled);
});

/** Trang thanh toán của size S (300.000 ₫ + 30.000 ₫ phí giao) với thông tin nhận hàng đã điền. */
function filledCheckout(object $test): mixed
{
    return visit("/san-pham/{$test->s->product->slug}?sku={$test->s->sku}")->on()->mobile()
        ->click('[data-pdp-buy-now]')
        ->assertPathIs('/thanh-toan')
        ->fill('#contact\\.full_name', 'Phạm Quốc Bảo')
        ->fill('#contact\\.phone', '0901234567')
        ->select('#province_code', '29')
        ->type('[data-ward-filter]', 'ben thanh')
        ->assertValue('#ward_code', '70101065')
        ->fill('#shipping_address\\.street_line', '1 Lý Tự Trọng')
        ->wait(0.5)
        ->assertSeeIn('[data-checkout-bar]', '330.000');
}

it('giá tăng sau khi khách xem tổng: không đặt, báo và hiện tổng mới; bấm lại thì đặt theo giá mới', function () {
    $page = filledCheckout($this);
    T::seed(fn () => PriceList::query()->where('code', 'base')->sole()->prices()->where('variant_id', $this->s->id)->update(['amount' => 350_000]));
    // Server của test chạy trong cùng tiến trình và giữ controller đã dựng trên route (php-fpm thì mỗi request dựng mới):
    // bỏ đi để request sau không dùng lại bản dựng giỏ (giá cũ) nhớ trong controller.
    foreach (app('router')->getRoutes() as $route) {
        $route->flushController();
    }

    $page->click('[data-checkout-bar] [data-checkout-submit]')
        ->assertPathIs('/thanh-toan')
        ->assertVisible('[data-checkout-errors]')
        ->assertSeeIn('[data-checkout-bar]', '380.000')
        ->assertValue('#contact\\.full_name', 'Phạm Quốc Bảo')
        ->assertValue('#ward_code', '70101065');
    expect(Order::query()->count())->toBe(0);

    $page->click('[data-checkout-bar] [data-checkout-submit]')
        ->assertPathBeginsWith('/don-hang/')
        ->assertNoJavaScriptErrors();
    expect(Order::query()->sole()->total_amount)->toBe(380_000);
});

it('hết hàng trong lúc khách điền thông tin: không đặt, báo lý do, không tạo đơn', function () {
    $page = filledCheckout($this);
    T::seed(fn () => I::stock($this->location, $this->s->id, 0));

    $page->click('[data-checkout-bar] [data-checkout-submit]')
        ->assertPathIs('/thanh-toan')
        ->assertVisible('[data-checkout-errors]')
        ->assertNoJavaScriptErrors();
    expect(Order::query()->count())->toBe(0);
});

it('bấm "Đặt hàng" hai lần liền chỉ tạo một đơn; quay lại sau khi đặt không đặt lại được', function () {
    $page = filledCheckout($this);
    $page->script(<<<'JS'
        () => {
            const button = document.querySelector('[data-checkout-bar] [data-checkout-submit]');
            button.click();
            button.click();
        }
    JS);
    $page->assertPathBeginsWith('/don-hang/');
    expect(Order::query()->count())->toBe(1);

    $page->back()
        ->assertPathIsNot('/don-hang/'.Order::query()->value('public_id'));
    $page->navigate('/thanh-toan')
        ->assertPathIs('/gio-hang')
        ->assertNoJavaScriptErrors();
    expect(Order::query()->count())->toBe(1);
});

it('"Mua ngay" khi giỏ đã có món khác: chỉ thanh toán món vừa chọn, món kia vẫn ở giỏ', function () {
    $page = visit("/san-pham/{$this->m->product->slug}?sku={$this->m->sku}")->on()->mobile()
        ->click('[data-pdp-purchase]')
        ->assertVisible('[data-vani-offcanvas-cart][open]');
    $page = filledCheckout($this);
    $page->click('[data-checkout-bar] [data-checkout-submit]')
        ->assertPathBeginsWith('/don-hang/');
    expect(Order::query()->sole()->lines()->pluck('variant_id')->all())->toBe([$this->s->id]);

    $page->navigate('/gio-hang')
        ->assertSeeIn('[data-vani-value="cart.selected_subtotal"]', '200.000')
        ->assertNoJavaScriptErrors();
});

it('trang đơn chuyển khoản: số tiền theo định dạng, chép được số thô; có người nhận, địa chỉ; trang tra cứu không in địa chỉ', function () {
    config(['vani.bank-transfer.bank_code' => 'VCB', 'vani.bank-transfer.account' => ['bank' => 'Vietcombank', 'account_number' => '0123456789', 'account_name' => 'CONG TY VANI']]);
    $page = visit("/san-pham/{$this->s->product->slug}?sku={$this->s->sku}")->on()->mobile()
        ->click('Mua ngay')
        ->assertPathIs('/thanh-toan')
        ->fill('#contact\\.full_name', 'Trần Minh Anh')
        ->fill('#contact\\.phone', '0987654321')
        ->select('#province_code', '29')
        ->type('[data-ward-filter]', 'ben thanh')
        ->fill('#shipping_address\\.street_line', '45 Nguyễn Huệ')
        ->click('label:has(input[name="payment_method"][value="manual_bank_transfer"])')
        ->wait(0.8)
        ->click('[data-checkout-submit]:visible')
        ->assertPathBeginsWith('/don-hang/')
        ->assertSeeIn('[data-payment-instructions]', '330.000')
        ->assertScript("(() => { const qr = document.querySelector('[data-payment-qr] img'); return qr.complete && qr.naturalWidth > 200 && qr.getBoundingClientRect().right <= innerWidth; })()")
        ->assertSeeIn('[data-order-delivery]', 'Trần Minh Anh')
        ->assertSeeIn('[data-order-delivery]', '45 Nguyễn Huệ')
        ->assertPresent('[data-order-next]');
    $page->script("() => Object.defineProperty(navigator, 'clipboard', { value: { writeText: async (text) => { window.copiedText = text; } } })");
    $page->click('[data-payment-instructions] [data-copy="330000"]')
        ->assertSeeIn('[data-payment-instructions] [data-copy="330000"]', 'Đã chép')
        ->assertScript('window.copiedText', '330000')
        ->wait(2.2)
        ->assertScript("document.querySelector('[data-copy=\"330000\"]').textContent", 'Chép')
        ->navigate('/tra-cuu-don')
        ->fill('#number', Order::query()->sole()->number)
        ->fill('#track-phone', '0987654321')
        ->press('Tra cứu')
        ->assertSee('330.000')
        ->assertDontSee('45 Nguyễn Huệ')
        ->assertNoJavaScriptErrors();
});
