<?php

use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Persistence\Models\CustomerAddress;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Ordering\Persistence\Models\Order;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Form checkout (stabilization S2): điền sẵn từ tài khoản, sổ địa chỉ, tóm tắt lỗi đầu form (render ở server).
*/

beforeEach(function () {
    ['s' => $this->s] = C::store();
    $this->signIn = function (): Customer {
        $customer = H::account('0912345678');
        $customer->update(['full_name' => 'Nguyễn Thị Lan']);
        $this->post('/tai-khoan/dang-nhap', ['email' => $customer->email, 'password' => H::PASSWORD]);

        return $customer;
    };
    $this->address = fn (Customer $customer, array $attributes): CustomerAddress => CustomerAddress::query()->create([
        'customer_id' => $customer->id, 'label' => 'Nhà', 'full_name' => 'Trần Văn Bình', 'phone' => '+84987654321',
        'region_code' => '01', 'region' => 'Thành phố Hà Nội', 'city_code' => '10101003', 'city' => 'Phường Ba Đình',
        'street_line' => '1 Hoàng Diệu', 'is_default' => false, ...$attributes,
    ]);
    $this->form = fn (array $overrides = []): array => array_replace_recursive([
        'contact' => ['full_name' => 'Nguyễn Thị Lan', 'phone' => '0912345678', 'email' => ''],
        'shipping_address' => ['region_code' => '29', 'city_code' => '70101065', 'street_line' => '12 Lê Lợi'],
        'shipping_method' => 'standard', 'payment_method' => 'cod',
        'expected_total' => 330_000, 'idempotency_key' => 'checkout-form-0001',
    ], $overrides);
});

it('khách đăng nhập: điền sẵn người nhận + địa chỉ mặc định, chọn sẵn tỉnh/phường; sổ địa chỉ có mọi địa chỉ', function () {
    $customer = ($this->signIn)();
    ($this->address)($customer, ['is_default' => true]);
    ($this->address)($customer, ['label' => 'Công ty', 'street_line' => '9 Lê Duẩn']);
    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);

    $html = $this->get('/thanh-toan')->assertOk()->getContent();

    expect($html)->toContain('value="Trần Văn Bình"')
        ->toContain('value="0987654321"')
        ->toContain('value="'.$customer->email.'"')
        ->toContain('value="1 Hoàng Diệu"')
        ->toMatch('/<option value="01"\s+selected/')
        ->toMatch('/<option value="10101003"\s+selected/')
        ->toContain('data-checkout-saved-address')
        ->toContain('Công ty · Trần Văn Bình · 9 Lê Duẩn');
});

it('khách chưa có địa chỉ: điền họ tên, SĐT, email từ hồ sơ; một địa chỉ thì không hiện ô chọn sổ địa chỉ', function () {
    $customer = ($this->signIn)();
    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);

    $this->get('/thanh-toan')->assertOk()
        ->assertSee('value="Nguyễn Thị Lan"', false)
        ->assertSee('value="0912345678"', false)
        ->assertDontSee('data-checkout-saved-address', false);
});

it('khách vãng lai: form trống', function () {
    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);

    $this->get('/thanh-toan')->assertOk()->assertDontSee('value="Nguyễn Thị Lan"', false)->assertDontSee('data-checkout-errors', false);
});

it('gửi lỗi: giá trị khách vừa gõ thắng giá trị điền sẵn; lỗi theo ô có tóm tắt đầu form với link tới ô', function () {
    $customer = ($this->signIn)();
    ($this->address)($customer, ['is_default' => true]);
    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);

    $this->post('/thanh-toan', ($this->form)(['contact' => ['full_name' => 'Lê Hoa', 'phone' => '123']]))->assertRedirect('/thanh-toan');
    $html = $this->get('/thanh-toan')->assertOk()->getContent();

    expect($html)->toContain('value="Lê Hoa"')->toContain('value="123"')->not->toContain('value="Trần Văn Bình"')
        ->toContain('data-checkout-errors')
        ->toContain('href="#contact.phone"')
        ->toContain('aria-invalid="true" aria-describedby="contact.phone-error"');
    expect(Order::query()->count())->toBe(0);
});

it('lỗi chung (tổng đã đổi) hiện trong tóm tắt lỗi ngay trong HTML — không cần JS', function () {
    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);

    $this->post('/thanh-toan', ($this->form)(['expected_total' => 1]))->assertRedirect('/thanh-toan');

    $this->get('/thanh-toan')->assertOk()
        ->assertSeeInOrder(['id="checkout-errors" role="alert"', 'Tổng tiền đơn hàng đã thay đổi'], false)
        ->assertDontSee('hidden data-checkout-errors', false);
    expect(Order::query()->count())->toBe(0);
});

it('đầu/chân trang tối giản: tên cửa hàng, giỏ, link chính sách theo menu "checkout", liên hệ; không menu, chân trang cửa hàng', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'storefront.manage'])->create(), 'staff');
    $this->put('/admin/storefront/theme-settings', ['settings' => ['footer' => ['contact_phone' => '0901 234 567', 'copyright' => ['vi' => '© Cửa hàng Lan']]]])->assertSessionHasNoErrors();
    $this->put('/admin/storefront/menus/checkout', ['items' => [
        ['link' => ['type' => 'url', 'value' => '/chinh-sach-doi-tra'], 'label' => ['vi' => 'Chính sách đổi trả'], 'badge' => null, 'enabled' => true, 'children' => []],
    ]])->assertSessionHasNoErrors();
    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);

    // Chưa xuất bản: không có link chính sách, phần còn lại vẫn đủ.
    $this->get('/thanh-toan')->assertOk()
        ->assertSee('data-checkout-footer', false)
        ->assertSee('href="tel:0901234567"', false)
        ->assertSee('© Cửa hàng Lan')
        ->assertDontSee('Chính sách đổi trả');

    $this->post('/admin/storefront/menus/checkout/publish')->assertSessionHasNoErrors();
    // Phiên Admin và phiên cửa hàng tách nhau; test không gửi cookie nên request cửa hàng sau request Admin là khách mới.
    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);
    $this->get('/thanh-toan')->assertOk()
        ->assertSee('data-checkout-header', false)
        ->assertSee('Chính sách đổi trả')
        ->assertSee('/chinh-sach-doi-tra"', false)
        ->assertDontSee('vani-site-header', false)
        ->assertDontSee('vani-site-footer', false)
        ->assertDontSee('data-vani-bottom-nav', false);

    $this->get('/gio-hang')->assertOk()
        ->assertSee('vani-site-footer', false)
        ->assertDontSee('data-checkout-footer', false)
        ->assertDontSee('Chính sách đổi trả');
});
