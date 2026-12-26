<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Shared\Support\SimpleXlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

require_once __DIR__.'/CustomerTestHelpers.php';

/*
| Khách yêu cầu bản sao dữ liệu cá nhân: khách tự tải ở trang hồ sơ, nhân viên xuất ở trang khách (kể cả khách vãng lai).
*/

beforeEach(function () {
    H::fakeOtp();
    ['s' => $this->s] = C::store();
    /** @return array<string, list<string>> nội dung file theo nhóm */
    $this->file = function (BinaryFileResponse $response): array {
        $groups = [];
        foreach (array_slice(SimpleXlsx::read($response->getFile()->getPathname()), 1) as [$group, $item, $content]) {
            $groups[$group][] = "{$item}: {$content}";
        }

        return $groups;
    };
});

it('nhân viên xuất file cho khách vãng lai: đủ liên hệ và đơn, có ghi nhật ký', function () {
    H::guestOrder($this, $this->s->id, 'export-1');
    H::guestOrder($this, $this->s->id, 'export-2', ['phone' => '0987654321', 'full_name' => 'Người Khác', 'email' => '']);
    $customer = Customer::query()->where('phone', '+84912345678')->sole();
    $this->actingAs(T::staff(['admin.access', 'customers.view', 'customers.export', 'customers.pii']), 'staff');

    expect($this->get("/admin/customers/{$customer->public_id}")->inertiaProps('can.export'))->toBeTrue();
    $response = $this->get("/admin/customers/{$customer->public_id}/export")->assertOk()->baseResponse;
    $groups = ($this->file)($response);

    expect($groups['Hồ sơ'])->toContain('Số điện thoại: 0912345678')
        ->and(implode("\n", $groups['Đơn hàng']))->toContain('330.000', ': người nhận: ', '0912345678', ': sản phẩm: ', '× 1')->not->toContain('Người Khác')
        ->and(AuditLog::query()->where('action', 'customer.data_exported')->where('subject_id', $customer->id)->count())->toBe(1);
});

it('thiếu quyền xuất hoặc quyền xem liên hệ → 403, không ghi nhật ký', function (array $permissions) {
    H::guestOrder($this, $this->s->id, 'export-1');
    $customer = Customer::query()->sole();
    $this->actingAs(T::staff(['admin.access', 'customers.view', ...$permissions]), 'staff');

    expect($this->get("/admin/customers/{$customer->public_id}")->inertiaProps('can.export'))->toBeFalse();
    $this->get("/admin/customers/{$customer->public_id}/export")->assertForbidden();
    expect(AuditLog::query()->where('action', 'customer.data_exported')->exists())->toBeFalse();
})->with([[['customers.export']], [['customers.pii']]]);

it('khách đã ẩn danh → 404', function () {
    H::guestOrder($this, $this->s->id, 'export-1');
    $customer = Customer::query()->sole();
    $customer->update(['status' => 'anonymized']);
    $this->actingAs(T::staff(['admin.access', 'customers.view', 'customers.export', 'customers.pii']), 'staff');

    $this->get("/admin/customers/{$customer->public_id}/export")->assertNotFound();
});

it('khách tải dữ liệu của mình từ trang hồ sơ; chưa đăng nhập thì về trang đăng nhập', function () {
    $this->get('/tai-khoan/tai-du-lieu')->assertRedirect('/tai-khoan/dang-nhap');

    $customer = H::webLogin($this);
    H::guestOrder($this, $this->s->id, 'export-2', ['phone' => '0987654321', 'full_name' => 'Người Khác', 'email' => '']);
    $this->get('/tai-khoan/ho-so')->assertOk()->assertSee('/tai-khoan/tai-du-lieu')->assertSee('Tải dữ liệu của tôi');

    $response = $this->get('/tai-khoan/tai-du-lieu')->assertOk()->baseResponse;
    expect($response->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $groups = ($this->file)($response);
    expect($groups['Hồ sơ'])->toContain("Email: {$customer->email}", 'Số điện thoại: 0912345678')
        ->and($groups)->not->toHaveKey('Đơn hàng');
});
