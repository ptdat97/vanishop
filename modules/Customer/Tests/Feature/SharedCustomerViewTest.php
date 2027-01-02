<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Customer\Application\SharedCustomerViewAuthorizer;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Contracts\Settings;

/*
| Cài đặt "Mọi nhân viên xem được khách hàng": mặc định tắt; bật chỉ thêm customers.view cho người vào được Admin; bật là
| cấp quyền nên cần staff.manage.
*/

beforeEach(function () {
    $this->as = fn (array $permissions) => $this->actingAs(StaffUser::factory()->withPermissions($permissions)->create(), 'staff');
    $this->save = fn (string $value) => $this->put('/admin/settings', ['namespace' => 'core', 'values' => [SharedCustomerViewAuthorizer::SETTING => $value]]);
});

it('mặc định tắt: nhân viên không có customers.view không mở được Khách hàng', function () {
    ($this->as)(['admin.access', 'storefront.cart_links']);

    $this->get('/admin/customers')->assertForbidden();
});

it('bật: nhân viên thấy mục Khách hàng với đủ tab, không có thêm quyền nào khác', function () {
    app(Settings::class)->set('core', SharedCustomerViewAuthorizer::SETTING, true);
    $staff = StaffUser::factory()->withPermissions(['admin.access', 'storefront.cart_links'])->create();
    $this->actingAs($staff, 'staff');

    $this->get('/admin/customers')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('navigation', fn (mixed $items) => collect($items)->pluck('key')->contains('customers'))
        ->where('navigationTabs.tabs', fn (mixed $tabs) => collect($tabs)->pluck('key')->all() === ['customers', 'groups', 'cart-links']));
    foreach (['customers.pii', 'customers.merge', 'customers.export', 'orders.view'] as $permission) {
        expect($staff->can($permission))->toBeFalse($permission);
    }
    expect(StaffUser::factory()->withPermissions(['orders.view'])->create()->can('customers.view'))->toBeFalse();
});

it('chỉ người có staff.manage đổi được; người khác thấy ô khoá kèm tên quyền còn thiếu', function (array $permissions) {
    ($this->as)(['admin.access', ...$permissions]);

    $this->get('/admin/settings/sales')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('fields', function (mixed $fields): bool {
            $field = collect($fields)->firstWhere('key', SharedCustomerViewAuthorizer::SETTING);

            return $field['editable'] === false && $field['missing_permission'] === __('identity::texts.identity_service_provider.manage_staff_roles');
        }));
    ($this->save)('1')->assertForbidden();
    expect(app(Settings::class)->explicit('core'))->not->toHaveKey(SharedCustomerViewAuthorizer::SETTING);
})->with(['quyền nhóm' => [['settings.sales']], 'toàn quyền cài đặt' => [['settings.manage']]]);

it('người quản lý nhân viên bật rồi tắt được', function () {
    ($this->as)(['admin.access', 'settings.sales', 'staff.manage']);

    ($this->save)('1')->assertSessionHasNoErrors();
    $this->get('/admin/customers')->assertOk();
    ($this->save)('0')->assertSessionHasNoErrors();
    $this->get('/admin/customers')->assertForbidden();
});
