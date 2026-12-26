<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Persistence\Models\CustomerAddress;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Application\Addresses;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Contracts\ShippingAddresses;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;

require_once __DIR__.'/CustomerTestHelpers.php';

beforeEach(function () {
    ['brand' => $this->brand, 's' => $this->s] = C::store();
    $this->token = H::login($this);
    $this->address = fn (array $overrides = []): array => [
        'full_name' => 'Nguyễn Thị Lan', 'phone' => '0912345678', 'region_code' => '29', 'region' => 'Thành phố Hồ Chí Minh',
        'city_code' => '70101065', 'city' => 'Phường Bến Thành', 'street_line' => '12 Lê Lợi', ...$overrides,
    ];
});

it('cập nhật hồ sơ; email đã thuộc khách khác → 409', function () {
    $this->patchJson(H::API.'/me', ['full_name' => 'Lan Nguyễn', 'email' => 'Lan@Example.com', 'gender' => 'female', 'birth_date' => '1995-03-08'], H::auth($this->token))
        ->assertOk()->assertJsonPath('data.email', 'lan@example.com')->assertJsonPath('data.birth_date', '1995-03-08');

    $other = H::login($this, '0987654321');
    $this->patchJson(H::API.'/me', ['email' => 'LAN@example.com'], H::auth($other))->assertStatus(409)->assertJsonPath('error.code', 'customer.email_taken');
});

it('sổ địa chỉ: địa chỉ đầu là mặc định, đổi mặc định, xoá mặc định thì địa chỉ khác lên thay, không đụng được địa chỉ của khách khác', function () {
    $first = $this->postJson(H::API.'/me/addresses', ($this->address)(), H::auth($this->token))->assertCreated()->assertJsonPath('data.is_default', true)->json('data.id');
    $second = $this->postJson(H::API.'/me/addresses', ($this->address)(['label' => 'Công ty', 'phone' => '+84 28 3822 1234']), H::auth($this->token))
        ->assertCreated()->assertJsonPath('data.is_default', false)->json('data.id');
    $this->patchJson(H::API."/me/addresses/{$second}", ['is_default' => true, 'street_line' => '1 Nguyễn Huệ'], H::auth($this->token))->assertOk()
        ->assertJsonPath('data.is_default', true)->assertJsonPath('data.street_line', '1 Nguyễn Huệ');

    $list = $this->getJson(H::API.'/me/addresses', H::auth($this->token))->json('data');
    expect(array_column($list, 'id'))->toBe([$second, $first]);

    $this->deleteJson(H::API."/me/addresses/{$second}", [], H::auth($this->token))->assertNoContent();
    expect($this->getJson(H::API.'/me/addresses', H::auth($this->token))->json('data.0.is_default'))->toBeTrue();

    $other = H::login($this, '0987654321');
    $this->deleteJson(H::API."/me/addresses/{$first}", [], H::auth($other))->assertStatus(404);
    $this->postJson(H::API.'/me/addresses', ($this->address)(['phone' => 'abc']), H::auth($this->token))->assertStatus(422);
});

it('consent: cấp/rút, ghi ledger, trạng thái không đổi thì không ghi thêm', function () {
    $body = ['channel' => 'email', 'purpose' => 'marketing', 'granted' => true];
    $this->putJson(H::API.'/me/consents', $body, H::auth($this->token))->assertOk()->assertJsonPath('data.0.granted', true);
    $this->putJson(H::API.'/me/consents', $body, H::auth($this->token))->assertOk();
    $this->putJson(H::API.'/me/consents', [...$body, 'granted' => false], H::auth($this->token))->assertOk()->assertJsonPath('data.0.granted', false);

    expect(DB::table('customer_consent_events')->pluck('action')->all())->toBe(['granted', 'revoked']);

    // Kênh của plugin mới (vd. web push) dùng được consent mà không sửa Core; mã sai định dạng bị chặn.
    $this->putJson(H::API.'/me/consents', [...$body, 'channel' => 'webpush'], H::auth($this->token))->assertOk();
    $this->putJson(H::API.'/me/consents', [...$body, 'channel' => 'Web Push!'], H::auth($this->token))->assertStatus(422);
});

it('xuất dữ liệu cá nhân gồm hồ sơ, địa chỉ, consent, đơn hàng', function () {
    H::guestOrder($this, $this->s->id, 'export-order-1');
    $this->postJson(H::API.'/me/addresses', ($this->address)(), H::auth($this->token))->assertCreated();

    $export = $this->getJson(H::API.'/me/export', H::auth($this->token))->assertOk()->json('data');
    expect($export['profile']['phone'])->toBe('+84912345678')
        ->and($export['addresses'])->toHaveCount(1)
        ->and($export['orders'])->toHaveCount(1)
        ->and($export['orders'][0]['total'])->toBe(330_000);
});

it('xoá tài khoản = ẩn danh hoá (nhập lại mật khẩu): xoá PII, thu hồi phiên, giữ đơn; email/SĐT dùng lại được cho tài khoản mới', function () {
    H::guestOrder($this, $this->s->id, 'delete-order-1');
    $customer = Customer::query()->sole();
    DB::table('orders')->update(['order_status' => 'completed']);

    $this->postJson(H::API.'/me/delete', [], H::auth($this->token))->assertStatus(422)->assertJsonPath('error.code', 'validation.failed');
    $this->postJson(H::API.'/me/delete', ['password' => 'sai-mat-khau'], H::auth($this->token))->assertStatus(422)->assertJsonPath('error.code', 'customer.password_mismatch');
    $this->postJson(H::API.'/me/delete', ['password' => H::PASSWORD], H::auth($this->token))->assertNoContent();

    $customer->refresh();
    expect($customer->status->value)->toBe('anonymized')
        ->and($customer->phone)->toBeNull()
        ->and($customer->email)->toBeNull()
        ->and($customer->full_name)->toBeNull()
        ->and(Order::query()->withoutGlobalScopes()->where('customer_id', $customer->id)->count())->toBe(1);
    $this->getJson(H::API.'/me', H::auth($this->token))->assertStatus(401);

    H::login($this, '0912345678');
    expect(Customer::query()->count())->toBe(2);
});

it('xoá tài khoản bằng mã một lần gửi qua email (thư riêng cho việc xoá tài khoản), không cần mật khẩu (L40)', function () {
    $customer = Customer::query()->sole();
    $customer->forceFill(['password' => null, 'email' => 'lan@example.com'])->save();

    $this->postJson(H::API.'/me/delete/code', [], H::auth($this->token))->assertOk()->assertJsonPath('data.channel', 'email');
    $messages = iterator_to_array(Mail::mailer('array')->getSymfonyTransport()->messages());
    $mail = end($messages)->getOriginalMessage();
    expect($mail->getSubject())->toBe('Mã xác nhận xoá tài khoản VaniShop');
    preg_match('/\b(\d{6})\b/', (string) $mail->getTextBody(), $match);

    $this->postJson(H::API.'/me/delete', ['code' => '12'], H::auth($this->token))->assertStatus(422)->assertJsonPath('error.code', 'customer.otp_invalid');
    $this->postJson(H::API.'/me/delete', ['code' => $match[1]], H::auth($this->token))->assertNoContent();
    expect($customer->fresh()->status->value)->toBe('anonymized');
});

it('xoá tài khoản bị từ chối khi còn đơn chưa hoàn tất hoặc đổi trả đang mở (trước khi kiểm mật khẩu)', function () {
    H::guestOrder($this, $this->s->id, 'delete-blocked-1');
    $number = (string) DB::table('orders')->value('number');

    $this->getJson(H::API.'/me/delete', H::auth($this->token))->assertOk()
        ->assertJsonPath('data.deletable', false)
        ->assertJsonPath('data.blockers.0.type', 'order')
        ->assertJsonPath('data.blockers.0.reference', $number);
    $this->postJson(H::API.'/me/delete', ['password' => H::PASSWORD], H::auth($this->token))
        ->assertStatus(409)->assertJsonPath('error.code', 'customer.deletion_blocked')->assertJsonPath('error.details.blockers.0.reference', $number);

    DB::table('orders')->update(['order_status' => 'completed', 'return_status' => 'requested']);
    $this->getJson(H::API.'/me/delete', H::auth($this->token))->assertJsonPath('data.blockers.0.type', 'return');

    DB::table('orders')->update(['return_status' => 'returned']);
    $this->getJson(H::API.'/me/delete', H::auth($this->token))->assertJsonPath('data.deletable', true);
    $this->postJson(H::API.'/me/delete', ['password' => H::PASSWORD], H::auth($this->token))->assertNoContent();
    expect(Customer::query()->sole()->status->value)->toBe('anonymized');
});

it('xoá tài khoản chưa có mật khẩu (đăng nhập OTP/mạng xã hội) → customer.password_required, đặt mật khẩu rồi xoá được', function () {
    Customer::query()->sole()->forceFill(['password' => null])->save();
    $this->postJson(H::API.'/me/delete', ['password' => 'bat-ky-123'], H::auth($this->token))->assertStatus(422)->assertJsonPath('error.code', 'customer.password_required');

    $this->putJson(H::API.'/me/password', ['password' => 'mat-khau-moi-1', 'password_confirmation' => 'mat-khau-moi-1'], H::auth($this->token))->assertNoContent();
    $this->postJson(H::API.'/me/delete', ['password' => 'mat-khau-moi-1'], H::auth($this->token))->assertNoContent();
});

it('sổ địa chỉ theo danh mục địa giới: mã sai/không khớp → 422, tên lấy theo danh mục; địa chỉ cũ vẫn đổi mặc định được', function () {
    $this->postJson(H::API.'/me/addresses', ($this->address)(['city_code' => '10101003']), H::auth($this->token))
        ->assertStatus(422)->assertJsonPath('error.code', 'customer.address_invalid');

    $id = $this->postJson(H::API.'/me/addresses', ($this->address)(['region' => null, 'city' => 'sai tên']), H::auth($this->token))->assertCreated()
        ->assertJsonPath('data.region', 'Thành phố Hồ Chí Minh')->assertJsonPath('data.city', 'Phường Bến Thành')->json('data.id');

    // Địa chỉ lưu trước sắp xếp 07/2025 (mã cũ): đổi nhãn/mặc định không bị chặn; đổi tỉnh/phường thì phải hợp lệ.
    CustomerAddress::query()->whereKey($id)->update(['region_code' => '79', 'city_code' => '26734']);
    $this->patchJson(H::API."/me/addresses/{$id}", ['label' => 'Nhà cũ', 'is_default' => true], H::auth($this->token))->assertOk()->assertJsonPath('data.label', 'Nhà cũ');
    $this->patchJson(H::API."/me/addresses/{$id}", ['city_code' => '26735'], H::auth($this->token))->assertStatus(422);
});

it('cửa hàng không có danh mục địa giới: API lưu địa chỉ bằng tên tỉnh/phường (cùng luật với form Blade, ADR-044)', function () {
    app()->instance(ShippingAddresses::class, new Addresses(fn (): array => []));
    $free = ['full_name' => 'Nguyễn Thị Lan', 'phone' => '0912345678', 'region' => 'Hà Nội', 'city' => 'Phường Tràng Tiền', 'street_line' => '1 Tràng Tiền'];

    $this->postJson(H::API.'/me/addresses', $free, H::auth($this->token))->assertCreated()
        ->assertJsonPath('data.region', 'Hà Nội')->assertJsonPath('data.city', 'Phường Tràng Tiền');
    // Không danh mục thì tên là bắt buộc.
    $this->postJson(H::API.'/me/addresses', [...$free, 'region' => ''], H::auth($this->token))
        ->assertStatus(422)->assertJsonPath('error.details.0.field', 'region');
});

it('sổ địa chỉ nhận nước đang giao tới, trường bắt buộc và số điện thoại theo nước (ADR-061 §6)', function () {
    $us = ['full_name' => 'Lan Nguyen', 'phone' => '+14155550123', 'country_code' => 'us', 'street_line' => '1 Market St', 'city' => 'San Francisco', 'region' => 'CA', 'postal_code' => '94105'];
    // Thị trường chưa bật thì chưa giao tới Mỹ.
    app(MarketSetup::class)->save('intl', ['US'], false);
    $this->postJson(H::API.'/me/addresses', $us, H::auth($this->token))->assertStatus(422)->assertJsonPath('error.code', 'customer.country_unavailable');

    app(MarketSetup::class)->addRate(ExchangeRate::perUnit('USD', Money::vnd(25_000)));
    app(MarketSetup::class)->save('intl', ['US'], true);
    $this->postJson(H::API.'/me/addresses', [...$us, 'region' => ''], H::auth($this->token))->assertStatus(422)->assertJsonPath('error.details.0.field', 'region');
    $this->postJson(H::API.'/me/addresses', [...$us, 'phone' => '0912345678'], H::auth($this->token))->assertStatus(422)->assertJsonPath('error.details.0.field', 'phone');

    $id = $this->postJson(H::API.'/me/addresses', $us, H::auth($this->token))->assertCreated()
        ->assertJsonPath('data.country_code', 'US')->assertJsonPath('data.region_code', null)
        ->assertJsonPath('data.formatted', '1 Market St, San Francisco, CA 94105, Hoa Kỳ')->json('data.id');
    // Sửa một phần không gửi nước: giữ nước đã lưu.
    $this->patchJson(H::API."/me/addresses/{$id}", ['phone' => '+14155550199', 'city' => 'Oakland'], H::auth($this->token))->assertOk()
        ->assertJsonPath('data.country_code', 'US')->assertJsonPath('data.city', 'Oakland')->assertJsonPath('data.phone', '+14155550199');
    // Đổi nước: vùng của nước cũ không theo sang.
    app(MarketSetup::class)->save('intl', ['US', 'FR'], true);
    $this->patchJson(H::API."/me/addresses/{$id}", ['country_code' => 'FR', 'phone' => '+33612345678', 'city' => 'Paris', 'postal_code' => '75001'], H::auth($this->token))->assertOk()
        ->assertJsonPath('data.formatted', '1 Market St, Paris, 75001, Pháp')->assertJsonPath('data.region', null);
    $this->patchJson(H::API."/me/addresses/{$id}", ['country_code' => 'US', 'phone' => '+14155550199', 'city' => 'Oakland', 'region' => 'CA', 'postal_code' => '94601'], H::auth($this->token))->assertOk();
    $this->patchJson(H::API."/me/addresses/{$id}", ['phone' => '0912345678'], H::auth($this->token))->assertStatus(422);
});

it('địa chỉ không gửi nước thuộc nước của cửa hàng', function () {
    $this->postJson(H::API.'/me/addresses', ($this->address)(), H::auth($this->token))->assertCreated()
        ->assertJsonPath('data.country_code', 'VN')->assertJsonPath('data.city', 'Phường Bến Thành');
});
