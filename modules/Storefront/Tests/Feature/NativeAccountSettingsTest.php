<?php

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Persistence\Models\CustomerAddress;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Customer\Tests\Feature\Fixtures\FakeOtpSender;
use Modules\Shared\Support\Phones;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Customer/Tests/Feature/CustomerTestHelpers.php';

beforeEach(function () {
    H::fakeOtp();
    $this->store = C::store();
    $this->signIn = function (string $phone = '0912345678'): Customer {
        $this->post('/tai-khoan/dang-nhap', ['email' => H::account($phone)->email, 'password' => H::PASSWORD])->assertRedirect('/tai-khoan');

        return Customer::query()->where('phone', Phones::fromString($phone)->e164)->sole();
    };
    $this->address = fn (array $overrides = []): array => [
        'label' => 'Nhà', 'full_name' => 'Nguyễn Thị Lan', 'phone' => '0912345678', 'province_code' => '01', 'ward_code' => '10101003',
        'street_line' => '1 Hoàng Diệu', ...$overrides,
    ];
});

it('cần đăng nhập', function () {
    $this->get('/tai-khoan/ho-so')->assertRedirect('/tai-khoan/dang-nhap');
    $this->get('/tai-khoan/dia-chi/them')->assertRedirect('/tai-khoan/dang-nhap');
    $this->put('/tai-khoan/ho-so', ['full_name' => 'X'])->assertRedirect('/tai-khoan/dang-nhap');
});

it('sửa hồ sơ; email của khách khác → lỗi, không đổi', function () {
    $customer = ($this->signIn)();
    Customer::query()->create(['public_id' => (string) Str::ulid(), 'phone' => '+84911111111', 'email' => 'taken@example.com', 'status' => 'active']);

    $this->get('/tai-khoan/ho-so')->assertOk()->assertSee('Hồ sơ')->assertSee('Đổi mật khẩu');
    $this->put('/tai-khoan/ho-so', ['full_name' => 'Trần Lan', 'email' => 'LAN@Example.com', 'birth_date' => '1995-05-20', 'gender' => 'female'])
        ->assertRedirect('/tai-khoan/ho-so')->assertSessionHas('status', 'Đã lưu hồ sơ. Đã gửi link xác minh tới lan@example.com. Vui lòng kiểm tra hộp thư.');
    // Email mới chưa chứng minh sở hữu: bỏ dấu đã xác minh (không dùng để gộp đơn vãng lai) — gửi link xác minh (L40).
    expect($customer->fresh())->full_name->toBe('Trần Lan')->email->toBe('lan@example.com')->gender->toBe('female')->email_verified_at->toBeNull();

    $this->from('/tai-khoan/ho-so')->put('/tai-khoan/ho-so', ['full_name' => 'Trần Lan', 'email' => 'taken@example.com'])->assertSessionHasErrors('business');
    $this->put('/tai-khoan/ho-so', ['full_name' => '', 'gender' => 'robot'])->assertSessionHasErrors(['full_name', 'gender']);
    expect($customer->fresh()->email)->toBe('lan@example.com');
});

it('đặt mật khẩu lần đầu (tài khoản OTP/mạng xã hội), đổi mật khẩu phải đúng mật khẩu hiện tại', function () {
    $customer = ($this->signIn)();
    $customer->forceFill(['password' => null])->save();
    $this->get('/tai-khoan/ho-so')->assertSee('Đặt mật khẩu')->assertDontSee('Mật khẩu hiện tại');

    $this->put('/tai-khoan/mat-khau', ['password' => 'matkhau-moi-1', 'password_confirmation' => 'khac'])->assertSessionHasErrors('password');
    $this->put('/tai-khoan/mat-khau', ['password' => 'matkhau-moi-1', 'password_confirmation' => 'matkhau-moi-1'])->assertRedirect('/tai-khoan/ho-so');
    expect(Hash::check('matkhau-moi-1', $customer->fresh()->password))->toBeTrue();

    $this->get('/tai-khoan/ho-so')->assertSee('Đổi mật khẩu')->assertSee('Mật khẩu hiện tại');
    $this->put('/tai-khoan/mat-khau', ['password' => 'matkhau-moi-2', 'password_confirmation' => 'matkhau-moi-2'])->assertSessionHasErrors('current_password');
    $this->from('/tai-khoan/ho-so')->put('/tai-khoan/mat-khau', ['current_password' => 'sai-roi-nhe', 'password' => 'matkhau-moi-2', 'password_confirmation' => 'matkhau-moi-2'])->assertSessionHasErrors('business');
    $this->put('/tai-khoan/mat-khau', ['current_password' => 'matkhau-moi-1', 'password' => 'matkhau-moi-2', 'password_confirmation' => 'matkhau-moi-2'])->assertRedirect('/tai-khoan/ho-so');
    expect(Hash::check('matkhau-moi-2', $customer->fresh()->password))->toBeTrue();
});

it('đổi mật khẩu trên web: phiên trên thiết bị khác bị đăng xuất, phiên hiện tại vẫn đăng nhập', function () {
    $customer = ($this->signIn)();
    $other = $this->postJson(H::API.'/auth/login', ['email' => $customer->email, 'password' => H::PASSWORD], H::CHANNEL)->assertOk()->json('meta.token');

    $this->put('/tai-khoan/mat-khau', ['current_password' => H::PASSWORD, 'password' => 'matkhau-moi-1', 'password_confirmation' => 'matkhau-moi-1'])->assertRedirect('/tai-khoan/ho-so');

    $this->getJson(H::API.'/me', H::auth($other))->assertStatus(401);
    $this->get('/tai-khoan/ho-so')->assertOk();
});

it('sổ địa chỉ: thêm theo danh mục (tên chuẩn), mã sai bị từ chối, sửa, đặt mặc định, xoá', function () {
    $customer = ($this->signIn)();

    $this->get('/tai-khoan/dia-chi/them')->assertOk()->assertSee('Thành phố Hà Nội')->assertSee('data-province-select', false);
    // Lỗi validate: quay lại form, giữ tỉnh đã chọn và danh sách phường của tỉnh đó.
    $this->from('/tai-khoan/dia-chi/them')->post('/tai-khoan/dia-chi', ['province_code' => '01'])->assertSessionHasErrors('full_name');
    $this->get('/tai-khoan/dia-chi/them')->assertSee('Phường Ba Đình');
    expect(CustomerAddress::query()->count())->toBe(0);

    $this->from('/tai-khoan/dia-chi/them')->post('/tai-khoan/dia-chi', ($this->address)(['ward_code' => '70101065']))->assertSessionHasErrors('business');
    // SĐT sai: lỗi ở đúng trường, như Storefront API (một AddressRequest cho hai kênh, ADR-044).
    $this->from('/tai-khoan/dia-chi/them')->post('/tai-khoan/dia-chi', ($this->address)(['phone' => '123']))->assertSessionHasErrors('phone');
    $this->post('/tai-khoan/dia-chi', ($this->address)())->assertRedirect('/tai-khoan/dia-chi');
    $this->post('/tai-khoan/dia-chi', ($this->address)(['label' => 'Công ty', 'province_code' => '29', 'ward_code' => '70101065', 'street_line' => '12 Lê Lợi']))->assertRedirect('/tai-khoan/dia-chi');

    [$home, $office] = CustomerAddress::query()->where('customer_id', $customer->id)->orderBy('id')->get()->all();
    expect($home)->province_name->toBe('Thành phố Hà Nội')->ward_name->toBe('Phường Ba Đình')->is_default->toBeTrue()
        ->and($office->is_default)->toBeFalse();

    $this->get('/tai-khoan/dia-chi')->assertOk()->assertSee('Phường Bến Thành')->assertSee('Đặt mặc định');
    $this->get("/tai-khoan/dia-chi/{$office->id}/sua")->assertOk()->assertSee('12 Lê Lợi');
    $this->put("/tai-khoan/dia-chi/{$office->id}", ($this->address)(['label' => 'Công ty', 'province_code' => '29', 'ward_code' => '70101065', 'street_line' => '99 Lê Lợi']))->assertRedirect('/tai-khoan/dia-chi');
    expect($office->fresh()->street_line)->toBe('99 Lê Lợi');

    $this->post("/tai-khoan/dia-chi/{$office->id}/mac-dinh")->assertRedirect('/tai-khoan/dia-chi');
    expect($office->fresh()->is_default)->toBeTrue()->and($home->fresh()->is_default)->toBeFalse();

    $this->delete("/tai-khoan/dia-chi/{$office->id}")->assertRedirect('/tai-khoan/dia-chi');
    expect(CustomerAddress::query()->whereKey($office->id)->exists())->toBeFalse()->and($home->fresh()->is_default)->toBeTrue();
});

it('số điện thoại hiện dạng trong nước (0912345678) ở hồ sơ, sổ địa chỉ và form sửa địa chỉ; lưu lại vẫn là cùng số', function () {
    $customer = ($this->signIn)();
    $this->post('/tai-khoan/dia-chi', ($this->address)(['phone' => '0987 654 321']))->assertRedirect('/tai-khoan/dia-chi');
    $address = $customer->addresses()->sole();
    expect($address->phone)->toBe('+84987654321');

    $this->get('/tai-khoan/ho-so')->assertOk()->assertSee('0912345678')->assertDontSee('+84912345678');
    $this->get('/tai-khoan/dia-chi')->assertOk()->assertSee('Nguyễn Thị Lan · 0987654321')->assertDontSee('+84987654321');
    $this->get("/tai-khoan/dia-chi/{$address->id}/sua")->assertOk()->assertSee('value="0987654321"', false);

    $this->put("/tai-khoan/dia-chi/{$address->id}", ($this->address)(['phone' => '0987654321']))->assertRedirect('/tai-khoan/dia-chi');
    expect($address->refresh()->phone)->toBe('+84987654321');
});

it('không sửa/xoá được địa chỉ của khách khác', function () {
    $other = Customer::query()->create(['public_id' => (string) Str::ulid(), 'phone' => '+84987654321', 'status' => 'active']);
    $foreign = CustomerAddress::query()->create([
        'customer_id' => $other->id, 'full_name' => 'Khác', 'phone' => '+84987654321', 'province_code' => '01', 'province_name' => 'Thành phố Hà Nội',
        'ward_code' => '10101003', 'ward_name' => 'Phường Ba Đình', 'street_line' => 'x', 'is_default' => true,
    ]);
    ($this->signIn)();

    $this->get("/tai-khoan/dia-chi/{$foreign->id}/sua")->assertNotFound();
    $this->from('/tai-khoan/dia-chi')->delete("/tai-khoan/dia-chi/{$foreign->id}")->assertSessionHasErrors('business');
    $this->from('/tai-khoan/dia-chi')->post("/tai-khoan/dia-chi/{$foreign->id}/mac-dinh")->assertSessionHasErrors('business');
    expect($foreign->fresh())->not->toBeNull();
});

it('xoá tài khoản: nhập lại mật khẩu, đúng thì ẩn danh hoá và đăng xuất', function () {
    $customer = ($this->signIn)();

    $this->get('/tai-khoan/xoa')->assertOk()->assertSee('Nhập mật khẩu để xác nhận')->assertDontSee('Chưa xoá được tài khoản');

    $this->from('/tai-khoan/xoa')->post('/tai-khoan/xoa', ['password' => 'sai-mat-khau'])->assertRedirect('/tai-khoan/xoa')->assertSessionHasErrors('business');
    expect($customer->fresh()->status->value)->toBe('active');

    $this->post('/tai-khoan/xoa', ['password' => H::PASSWORD])
        ->assertRedirect('/')->assertSessionHas('status', 'Tài khoản đã được xoá. Thông tin cá nhân của bạn đã được gỡ khỏi cửa hàng.');
    expect($customer->fresh())->status->value->toBe('anonymized')->phone->toBeNull()->email->toBeNull();
    $this->get('/tai-khoan')->assertRedirect('/tai-khoan/dang-nhap');
});

it('xoá tài khoản: chưa có mật khẩu (đăng nhập OTP/mạng xã hội) thì xác nhận bằng mã một lần, không phải đặt mật khẩu trước', function () {
    $customer = ($this->signIn)();
    $customer->forceFill(['password' => null])->save();

    $this->get('/tai-khoan/xoa')->assertOk()->assertSee('Gửi mã xác nhận')->assertDontSee('Xoá vĩnh viễn tài khoản');
    $this->from('/tai-khoan/xoa')->post('/tai-khoan/xoa', ['password' => 'bat-ky'])->assertSessionHasErrors('business');

    $this->from('/tai-khoan/xoa')->post('/tai-khoan/xoa/gui-ma')->assertRedirect('/tai-khoan/xoa')
        ->assertSessionHas('status', 'Đã gửi mã xác nhận tới số điện thoại của bạn (hiệu lực 5 phút).');
    $code = FakeOtpSender::$codes[$customer->phone.'|delete_account'];
    $this->get('/tai-khoan/xoa')->assertSee('Nhập mã xác nhận đã gửi cho bạn')->assertSee('Gửi lại mã');

    $this->from('/tai-khoan/xoa')->post('/tai-khoan/xoa', ['code' => $code === '000000' ? '111111' : '000000'])->assertSessionHasErrors('business');
    expect($customer->fresh()->status->value)->toBe('active');

    $this->post('/tai-khoan/xoa', ['code' => $code])->assertRedirect('/');
    expect($customer->fresh()->status->value)->toBe('anonymized');
});

it('xoá tài khoản: không có kênh gửi mã thì báo dùng cách khác, không xoá', function () {
    $customer = ($this->signIn)();
    $customer->forceFill(['password' => null, 'email' => null])->save();
    FakeOtpSender::$available = false;

    $this->from('/tai-khoan/xoa')->post('/tai-khoan/xoa/gui-ma')->assertRedirect('/tai-khoan/xoa')->assertSessionHasErrors('business');
    expect($customer->fresh()->status->value)->toBe('active');
});

it('xoá tài khoản: còn đơn chưa hoàn tất thì liệt kê đơn, không xoá', function () {
    $customer = ($this->signIn)();
    $number = H::guestOrder($this, $this->store['s']->id, 'native-delete-blocked');

    $this->get('/tai-khoan/xoa')->assertOk()->assertSee('Chưa xoá được tài khoản')->assertSee($number)->assertDontSee('Nhập mật khẩu để xác nhận');
    $this->from('/tai-khoan/xoa')->post('/tai-khoan/xoa', ['password' => H::PASSWORD])->assertSessionHasErrors('business');
    expect($customer->fresh()->status->value)->toBe('active');
});

it('L40: đổi email → email mới chưa xác minh, tự gửi link; hồ sơ có nút gửi lại; bấm link → đã xác minh; link sai báo lỗi', function () {
    $customer = ($this->signIn)();
    $this->get('/tai-khoan/ho-so')->assertOk()->assertDontSee('data-email-unverified', false);

    $this->put('/tai-khoan/ho-so', ['full_name' => 'Lan', 'email' => 'lan.moi@example.com'])
        ->assertRedirect('/tai-khoan/ho-so')->assertSessionHas('status', fn (string $status) => str_contains($status, 'lan.moi@example.com'));
    expect($customer->fresh()->email_verified_at)->toBeNull();
    $this->get('/tai-khoan/ho-so')->assertSee('data-email-unverified', false)->assertSee('Gửi lại link xác minh');

    $this->post('/tai-khoan/xac-minh-email')->assertRedirect('/tai-khoan/ho-so')->assertSessionHasNoErrors();
    $link = H::mailedLink('lan.moi@example.com');
    expect($link)->toContain('/tai-khoan/xac-minh-email/')->toContain('email=lan.moi%40example.com');

    $this->get('/tai-khoan/xac-minh-email/'.str_repeat('x', 64).'?email=lan.moi%40example.com')->assertRedirect('/tai-khoan/ho-so')->assertSessionHasErrors('business');
    $this->get(parse_url($link, PHP_URL_PATH))->assertSessionHasErrors('business');
    $this->get($link)->assertRedirect('/tai-khoan/ho-so')->assertSessionHas('status', 'Đã xác minh email.');
    expect($customer->fresh()->email_verified_at)->not->toBeNull();
    $this->get('/tai-khoan/ho-so')->assertDontSee('data-email-unverified', false);
    // Link dùng một lần.
    $this->get($link)->assertSessionHasErrors('business');
});
