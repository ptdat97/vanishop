<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Application\AuthService;
use Modules\Customer\Events\CustomerRegistered;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Customer\Tests\Feature\Fixtures\FakeOtpSender;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/CustomerTestHelpers.php';

/*
| Khách đăng nhập bằng mã gửi tới số điện thoại (cài đặt `customer.phone_login`) và xác minh số trong hồ sơ.
*/

beforeEach(function () {
    H::fakeOtp();
    app(Settings::class)->set('core', AuthService::PHONE_LOGIN_SETTING, true);
    $this->ask = fn (string $phone = '0912345678') => $this->postJson(H::API.'/auth/phone/code', ['phone' => $phone]);
    $this->enter = fn (string $challenge, string $code, array $extra = []) => $this->postJson(H::API.'/auth/phone/login', ['challenge_id' => $challenge, 'code' => $code, ...$extra]);
    $this->codeOf = fn (string $e164 = '+84912345678', string $purpose = 'login'): string => FakeOtpSender::$codes["{$e164}|{$purpose}"];
});

it('mặc định tắt; bật mà không có kênh tới số điện thoại thì cũng không hiện', function () {
    $this->getJson(H::API.'/store')->assertJsonPath('data.phone_login', true);
    FakeOtpSender::$available = false;
    $this->getJson(H::API.'/store')->assertJsonPath('data.phone_login', false);

    FakeOtpSender::$available = true;
    app(Settings::class)->forget('core', AuthService::PHONE_LOGIN_SETTING);
    $this->getJson(H::API.'/store')->assertJsonPath('data.phone_login', false);
    ($this->ask)()->assertStatus(422)->assertJsonPath('error.code', 'customer.phone_login_disabled');
    $this->get('/tai-khoan/dang-nhap')->assertOk()->assertDontSee('data-vani-phone-login', false);
    $this->get('/tai-khoan/dang-nhap/so-dien-thoai')->assertRedirect('/tai-khoan/dang-nhap');
});

it('xin mã không tạo tài khoản và trả lời như nhau dù số có tài khoản hay chưa', function () {
    H::account('0912345678');
    $known = ($this->ask)()->assertStatus(202);
    $unknown = ($this->ask)('0987654321')->assertStatus(202);

    expect(array_diff_key($known->json('data'), ['challenge_id' => 1]))->toBe(array_diff_key($unknown->json('data'), ['challenge_id' => 1]))
        ->and($known->getContent())->not->toContain(($this->codeOf)())
        ->and(Customer::query()->count())->toBe(1);
});

it('số chưa có tài khoản: đúng mã mới tạo, đăng nhập lại vào đúng tài khoản đó', function () {
    $this->useArrayCache(); // travel() vượt TTL: Redis tính TTL theo đồng hồ thật
    Event::fake([CustomerRegistered::class]);
    $challenge = ($this->ask)()->json('data.challenge_id');
    ($this->enter)($challenge, ($this->codeOf)() === '000000' ? '111111' : '000000')->assertStatus(422)->assertJsonPath('error.code', 'customer.otp_invalid');
    expect(Customer::query()->count())->toBe(0);

    $first = ($this->enter)($challenge, ($this->codeOf)(), ['accept_terms' => true])->assertOk()->assertJsonPath('data.phone_verified', true);
    ($this->enter)($challenge, ($this->codeOf)())->assertStatus(422);
    $this->travel(61)->seconds();
    $second = ($this->enter)(($this->ask)()->json('data.challenge_id'), ($this->codeOf)())->assertOk();

    expect($second->json('data.id'))->toBe($first->json('data.id'))->and(Customer::query()->count())->toBe(1);
    Event::assertDispatchedTimes(CustomerRegistered::class, 1);
    $this->getJson(H::API.'/me', H::auth($second->json('meta.token')))->assertOk();
});

it('số chưa có tài khoản mà chưa đồng ý điều khoản: không tạo gì; đồng ý rồi gửi lại cùng mã thì vào, mã khác thì không', function () {
    H::requireTerms();
    $challenge = ($this->ask)()->json('data.challenge_id');
    $code = ($this->codeOf)();
    ($this->enter)($challenge, $code)->assertStatus(422)->assertJsonPath('error.code', 'customer.terms_required');
    expect(Customer::query()->count())->toBe(0);

    ($this->enter)($challenge, $code === '000000' ? '111111' : '000000', ['accept_terms' => true])->assertStatus(422)->assertJsonPath('error.code', 'customer.otp_invalid');
    ($this->enter)($challenge, $code, ['accept_terms' => true])->assertOk();
    expect(DB::table('customer_consent_events')->sole())->channel->toBe('account')->purpose->toBe('terms')->action->toBe('granted')
        ->source->toBe('storefront:phone_login')->ip->toBe('127.0.0.1');
    ($this->enter)($challenge, $code, ['accept_terms' => true])->assertStatus(422)->assertJsonPath('error.code', 'customer.otp_invalid');
});

it('mã của số này không đăng nhập được vào số khác', function () {
    H::account('0987654321')->update(['phone_verified_at' => now()]);
    ($this->ask)();
    $code = ($this->codeOf)();
    $other = ($this->ask)('0987654321')->json('data.challenge_id');
    if ($code !== ($this->codeOf)('+84987654321')) {
        ($this->enter)($other, $code)->assertStatus(422);
    }
});

it('số từng đặt hàng: nhận lịch sử đơn, bỏ email chưa ai chứng minh để không ai lấy lại mật khẩu qua email đó', function () {
    ['s' => $variant] = C::store();
    H::guestOrder($this, $variant->id, 'phone-login-guest', ['phone' => '0912345678', 'email' => 'nguoi-khac@example.com']);

    ($this->enter)(($this->ask)()->json('data.challenge_id'), ($this->codeOf)(), ['accept_terms' => true])->assertOk()->assertJsonPath('data.email', null);

    $customer = Customer::query()->sole();
    expect($customer->isRegistered())->toBeTrue()
        ->and(Order::query()->withoutGlobalScopes()->sole()->customer_id)->toBe($customer->id);
});

it('số thuộc tài khoản chưa xác minh số: từ chối; đăng nhập email, xác minh ở hồ sơ rồi dùng mã được', function () {
    $this->useArrayCache(); // travel() vượt TTL: Redis tính TTL theo đồng hồ thật
    $token = H::login($this);
    ($this->enter)(($this->ask)()->json('data.challenge_id'), ($this->codeOf)())->assertStatus(409)->assertJsonPath('error.code', 'customer.phone_not_verified');

    FakeOtpSender::$available = false;
    $this->getJson(H::API.'/me', H::auth($token))->assertOk()->assertJsonPath('data.can_verify_phone', false);
    FakeOtpSender::$available = true;
    $this->getJson(H::API.'/me', H::auth($token))->assertOk()->assertJsonPath('data.can_verify_phone', true);
    $this->postJson(H::API.'/me/phone/code', [], H::auth($token))->assertStatus(202)->assertJsonPath('data.channel', 'sms');
    // Mã đăng nhập không dùng thay mã xác minh số.
    if (($this->codeOf)() !== ($this->codeOf)(purpose: 'verify_phone')) {
        $this->postJson(H::API.'/me/phone/verify', ['code' => ($this->codeOf)()], H::auth($token))->assertStatus(422);
    }
    $this->postJson(H::API.'/me/phone/verify', ['code' => ($this->codeOf)(purpose: 'verify_phone')], H::auth($token))->assertOk()->assertJsonPath('data.phone_verified', true)->assertJsonPath('data.can_verify_phone', false);
    $this->postJson(H::API.'/me/phone/code', [], H::auth($token))->assertStatus(409)->assertJsonPath('error.code', 'customer.phone_already_verified');

    $this->travel(61)->seconds();
    ($this->enter)(($this->ask)()->json('data.challenge_id'), ($this->codeOf)())->assertOk();
});

it('trang web: nhập số, nhập mã, vào tài khoản với phiên mới; xin lại quá sớm thì báo số giây', function () {
    $this->freezeSecond(); // số giây chờ đếm theo đồng hồ: máy chậm một giây thì còn 59
    H::requireTerms();
    $this->get('/tai-khoan/dang-nhap')->assertOk()->assertSee('data-vani-phone-login', false);
    $page = '/tai-khoan/dang-nhap/so-dien-thoai';
    $this->get($page)->assertOk()->assertSee('name="phone"', false);
    $this->post($page, ['phone' => 'abc'])->assertRedirect($page)->assertSessionHasErrors('phone');

    $this->post($page, ['phone' => '0912345678'])->assertRedirect($page);
    $this->get($page)->assertOk()->assertSee('name="code"', false)->assertSee('data-vani-resend="60"', false)->assertDontSee(($this->codeOf)());
    $this->post($page, ['phone' => '0912345678'])->assertSessionHasErrors('phone');
    $this->post("{$page}/xac-nhan", ['code' => 'sai'])->assertRedirect($page)->assertSessionHasErrors('code');

    // Số chưa có tài khoản: hỏi đồng ý điều khoản, giữ mã vừa nhập.
    $this->get($page)->assertDontSee('name="accept_terms"', false);
    $this->post("{$page}/xac-nhan", ['code' => ($this->codeOf)()])->assertRedirect($page)->assertSessionHasErrors('accept_terms');
    $this->get($page)->assertSee('name="accept_terms"', false)->assertSee('value="'.($this->codeOf)().'"', false);
    expect(Customer::query()->count())->toBe(0);

    $before = session()->getId();
    $this->post("{$page}/xac-nhan", ['code' => ($this->codeOf)(), 'accept_terms' => '1'])->assertRedirect('/tai-khoan');
    expect(session()->getId())->not->toBe($before);
    $this->get('/tai-khoan')->assertOk();
    $this->get($page)->assertRedirect('/tai-khoan');
});

it('trang web: xác minh số trong hồ sơ', function () {
    H::webLogin($this);
    $this->get('/tai-khoan/ho-so')->assertOk()->assertSee('data-phone-unverified', false);
    $this->post('/tai-khoan/xac-minh-so-dien-thoai/gui-ma')->assertRedirect('/tai-khoan/ho-so');
    $this->get('/tai-khoan/ho-so')->assertSee('data-phone-code-form', false);
    $this->post('/tai-khoan/xac-minh-so-dien-thoai', ['code' => 'sai'])->assertSessionHasErrors('code');
    $this->get('/tai-khoan/ho-so')->assertSee('data-phone-code-form', false);
    $this->post('/tai-khoan/xac-minh-so-dien-thoai', ['code' => ($this->codeOf)(purpose: 'verify_phone')])->assertRedirect('/tai-khoan/ho-so')->assertSessionHas('status');
    $this->get('/tai-khoan/ho-so')->assertDontSee('data-phone-unverified', false)->assertDontSee('data-phone-code-form', false);
});
