<?php

use Illuminate\Testing\TestResponse;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Contracts\CustomerSessions;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Ô "Ghi nhớ đăng nhập" (storefront native): tích → cookie mã hoá 30 ngày mở lại phiên đã hết hạn; không tích → như cũ, hết phiên là
| phải đăng nhập lại (máy dùng chung).
*/

beforeEach(function () {
    ['s' => $this->s] = C::store();
    $this->customer = H::account('0912345678');
    $this->signIn = fn (array $extra = []): TestResponse => $this->post('/tai-khoan/dang-nhap', ['email' => $this->customer->email, 'password' => H::PASSWORD, ...$extra])->assertRedirect('/tai-khoan');
    // Phiên hết hạn: trình duyệt chỉ còn cookie ghi nhớ.
    $this->expireSession = function (?string $cookie): void {
        $this->flushSession();
        app('cookie')->flushQueuedCookies();
        $this->defaultCookies = $cookie === null ? [] : [CustomerSessions::REMEMBER_COOKIE => $cookie];
    };
    $this->remembered = fn (): string => ($this->signIn)(['remember' => '1'])->getCookie(CustomerSessions::REMEMBER_COOKIE)->getValue();
});

it('tích ô: cookie HttpOnly, mã hoá, 30 ngày; phiên hết hạn vẫn còn đăng nhập ở trang, đầu trang và Storefront API', function () {
    $response = ($this->signIn)(['remember' => '1']);
    $cookie = $response->getCookie(CustomerSessions::REMEMBER_COOKIE);

    expect($cookie->isHttpOnly())->toBeTrue()->and($cookie->getSameSite())->toBe('lax')
        ->and($cookie->getExpiresTime())->toEqualWithDelta(now()->addDays(30)->getTimestamp(), 5)
        ->and($cookie->getValue())->toBe(session('vani.customer_token'))
        ->and($response->getCookie(CustomerSessions::REMEMBER_COOKIE, decrypt: false)->getValue())->not->toContain($cookie->getValue());

    ($this->expireSession)($cookie->getValue());
    $before = session()->getId();
    $this->get('/tai-khoan')->assertOk()->assertSee('0912345678');
    expect(session()->getId())->not->toBe($before);

    ($this->expireSession)($cookie->getValue());
    $this->get('/_vani/phien')->assertOk()->assertJsonPath('signed_in', true);

    ($this->expireSession)($cookie->getValue());
    $this->get('/api/storefront/v1/me', ['Accept' => 'application/json', 'Sec-Fetch-Site' => 'same-origin'])->assertOk();
});

it('không tích: không có cookie, phiên hết hạn thì phải đăng nhập lại', function () {
    ($this->signIn)()->assertCookieMissing(CustomerSessions::REMEMBER_COOKIE);

    ($this->expireSession)(null);
    $this->get('/tai-khoan')->assertRedirect('/tai-khoan/dang-nhap');
});

it('đăng xuất: cookie bị xoá và bản sao của nó không mở lại được phiên', function () {
    $value = ($this->remembered)();
    $this->defaultCookies = [CustomerSessions::REMEMBER_COOKIE => $value];
    $this->post('/tai-khoan/dang-xuat')->assertCookieExpired(CustomerSessions::REMEMBER_COOKIE);

    ($this->expireSession)($value);
    $this->get('/tai-khoan')->assertRedirect('/tai-khoan/dang-nhap')->assertCookieExpired(CustomerSessions::REMEMBER_COOKIE);
});

it('mọi token bị thu hồi (đặt lại mật khẩu) hoặc cookie rác: không đăng nhập, cookie bị xoá', function (bool $revoked) {
    $value = $revoked ? ($this->remembered)() : 'rac';
    $this->customer->tokens()->delete();

    ($this->expireSession)($value);
    $this->get('/_vani/phien')->assertOk()->assertJsonPath('signed_in', false)->assertCookieExpired(CustomerSessions::REMEMBER_COOKIE);
})->with(['thu hồi' => true, 'rác' => false]);

it('đăng nhập lại không tích: cookie ghi nhớ của lần trước bị xoá', function () {
    $this->defaultCookies = [CustomerSessions::REMEMBER_COOKIE => ($this->remembered)()];
    ($this->signIn)()->assertCookieExpired(CustomerSessions::REMEMBER_COOKIE);
});
