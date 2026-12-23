<?php

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Testing\TestResponse;
use Modules\Cart\Contracts\Data\CartSettings;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Application\NativeCart;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Khách vãng lai quay lại sau khi phiên web hết hạn (mặc định 120 phút): giỏ còn trong thời gian giữ giỏ của Admin → Cài đặt,
| và thông tin đang điền ở trang thanh toán không mất.
*/

beforeEach(function () {
    ['s' => $this->s] = C::store();
    $this->add = fn (): TestResponse => $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1])->assertRedirect();
    // Phiên hết hạn: trình duyệt chỉ còn cookie giỏ.
    $this->expireSession = function (?string $cookie): void {
        $this->flushSession();
        app('cookie')->flushQueuedCookies();
        $this->defaultCookies = $cookie === null ? [] : [NativeCart::COOKIE => $cookie];
    };
});

it('phiên hết hạn: giỏ lấy lại từ cookie mã hoá, HttpOnly, sống bằng thời gian giữ giỏ', function () {
    T::seed(fn () => app(Settings::class)->set('core', CartSettings::TTL_DAYS, 10));
    $response = ($this->add)();
    $cookie = $response->getCookie(NativeCart::COOKIE);

    expect($cookie->isHttpOnly())->toBeTrue()->and($cookie->getSameSite())->toBe('lax')
        ->and($cookie->getExpiresTime())->toEqualWithDelta(now()->addDays(10)->getTimestamp(), 5)
        ->and($response->getCookie(NativeCart::COOKIE, decrypt: false)->getValue())->not->toContain(session('vani.cart')['token']);

    ($this->expireSession)($cookie->getValue());
    $this->get('/gio-hang')->assertOk()->assertSee('Đầm lụa');
    expect(session('vani.cart'))->not->toBeNull();

    ($this->expireSession)($cookie->getValue());
    $this->get('/_vani/phien')->assertOk()->assertJsonPath('cart.count', 1); // số món trên đầu trang được cache

    ($this->expireSession)(null);
    $this->get('/gio-hang')->assertOk()->assertDontSee('Đầm lụa');
});

it('cookie sai hoặc giỏ đã đặt hàng: giỏ trống, cookie bị xoá', function () {
    ($this->expireSession)('rac.khongcogio');
    $this->get('/gio-hang')->assertOk()->assertCookieExpired(NativeCart::COOKIE);
    ($this->expireSession)('<script>');
    $this->get('/gio-hang')->assertOk();
});

it('đăng nhập sau khi phiên hết hạn: giỏ trong cookie gộp vào tài khoản, cookie bị xoá', function () {
    $value = ($this->add)()->getCookie(NativeCart::COOKIE)->getValue();
    $customer = H::account('0912345678');

    ($this->expireSession)($value);
    $this->post('/tai-khoan/dang-nhap', ['email' => $customer->email, 'password' => H::PASSWORD])->assertCookieExpired(NativeCart::COOKIE);
    $this->defaultCookies = [];
    $this->get('/gio-hang')->assertOk()->assertSee('Đầm lụa');
});

it('trang thanh toán mở quá hạn phiên: không đặt đơn, quay lại form còn thông tin đã điền; bấm lại thì đặt được', function () {
    $value = ($this->add)()->getCookie(NativeCart::COOKIE)->getValue();
    ($this->expireSession)($value);
    // Môi trường test bỏ qua CSRF: bật lại để request thiếu token bị từ chối như trên trình duyệt.
    app()->bind(PreventRequestForgery::class, fn (Application $app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
    $form = [
        'contact' => ['full_name' => 'Nguyễn Thị Lan', 'phone' => '0912345678', 'email' => ''],
        'shipping_address' => ['province_code' => '29', 'ward_code' => '70101065', 'street_line' => '12 Lê Lợi'],
        'shipping_method' => 'standard', 'payment_method' => 'cod', 'expected_total' => 330_000, 'idempotency_key' => 'expired-checkout-01',
    ];

    $this->post('/thanh-toan', [...$form, '_token' => 'token-cu'])->assertRedirect('/thanh-toan');
    expect(Order::query()->count())->toBe(0);
    $this->get('/thanh-toan')->assertOk()->assertSee('Trang đã mở quá lâu')->assertSee('12 Lê Lợi')->assertSee('Nguyễn Thị Lan');

    $this->post('/thanh-toan', [...$form, '_token' => session()->token()])->assertRedirectContains('/don-hang/');
    expect(Order::query()->count())->toBe(1);

    // Báo giá bằng JS vẫn nhận 419 để tự lấy token mới.
    $this->post('/thanh-toan', [...$form, 'action' => 'quote'], ['X-Vani-Checkout-View' => 'quote'])->assertStatus(419);
});
