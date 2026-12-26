<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Application\CustomerNotesPersonalData;
use Modules\Customer\Contracts\CustomerNotes;
use Modules\Customer\Contracts\Data\PersonalDataEntry;
use Modules\Customer\Contracts\PersonalDataProvider;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Testing\PersonalDataProviderContract;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Extension\Contracts\Extensions;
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

$noted = function (): int {
    H::guestOrder($this, $this->s->id, 'export-1');
    $customerId = Customer::query()->sole()->id;
    app(CustomerNotes::class)->add($customerId, 'Khách hẹn nhận sau 18h', 'staff');

    return $customerId;
};
PersonalDataProviderContract::define('service notes', fn () => app(CustomerNotesPersonalData::class), customer: $noted);

it('L161: file và API có phần do module, plugin đang bật góp; phần rỗng và plugin tắt thì không có', function () use ($noted) {
    $customerId = $noted->call($this);
    app(Extensions::class)->tag([FakePersonalData::class], PersonalDataProvider::TAG);
    app(Extensions::class)->contribute(PersonalDataProvider::TAG, BrokenPersonalData::class, 'shop.disabled');

    $this->actingAs(T::staff(['admin.access', 'customers.view', 'customers.export', 'customers.pii']), 'staff');
    $publicId = Customer::query()->whereKey($customerId)->value('public_id');
    $groups = ($this->file)($this->get("/admin/customers/{$publicId}/export")->assertOk()->baseResponse);
    expect($groups['Ghi chú chăm sóc khách hàng'][0])->toStartWith('Ghi chú: Khách hẹn nhận sau 18h · ')
        ->and($groups['Phần mẫu'])->toBe(['Mục: Nội dung'])
        ->and($groups)->not->toHaveKey('Yêu cầu đổi trả');
});

it('L161: một phần bị lỗi thì cả lần xuất lỗi, không trả file thiếu và không ghi nhật ký', function () use ($noted) {
    $customerId = $noted->call($this);
    app(Extensions::class)->tag([BrokenPersonalData::class], PersonalDataProvider::TAG);
    $this->actingAs(T::staff(['admin.access', 'customers.view', 'customers.export', 'customers.pii']), 'staff');

    $this->get('/admin/customers/'.Customer::query()->whereKey($customerId)->value('public_id').'/export')->assertInternalServerError();
    expect(AuditLog::query()->where('action', 'customer.data_exported')->exists())->toBeFalse();
});

final class FakePersonalData implements PersonalDataProvider
{
    public function code(): string
    {
        return 'sample';
    }

    public function label(): string
    {
        return 'Phần mẫu';
    }

    public function entries(int $customerId): array
    {
        return [new PersonalDataEntry('Mục', 'Nội dung')];
    }
}

final class BrokenPersonalData implements PersonalDataProvider
{
    public function code(): string
    {
        return 'broken';
    }

    public function label(): string
    {
        return 'Phần lỗi';
    }

    public function entries(int $customerId): array
    {
        throw new RuntimeException('Không đọc được dữ liệu.');
    }
}
