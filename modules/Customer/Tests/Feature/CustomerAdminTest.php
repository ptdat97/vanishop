<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Events\CustomerMerged;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Ordering\Persistence\Models\Order;

require_once __DIR__.'/CustomerTestHelpers.php';

beforeEach(function () {
    H::fakeOtp();
    ['s' => $this->s] = C::store();
    H::guestOrder($this, $this->s->id, 'admin-order-1');
    H::guestOrder($this, $this->s->id, 'admin-order-2', ['phone' => '0987654321', 'full_name' => 'Lan (số phụ)', 'email' => '']);
    $this->main = Customer::query()->where('phone', '+84912345678')->sole();
    $this->dupe = Customer::query()->where('phone', '+84987654321')->sole();
});

it('Owner tìm, xem, hợp nhất khách trùng (chuyển đơn, phát CustomerMerged) và ẩn danh hoá', function () {
    Event::fake([CustomerMerged::class]);
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'customers.view', 'customers.merge', 'customers.anonymize'])->create(), 'staff');

    $this->get('/admin/customers?q=0987654321&per_page=50')->assertInertia(fn (Assert $page) => $page->component('Customer::Customers/Index')
        ->has('customers', 1)->where('customers.0.id', $this->dupe->public_id)->where('pagination.per_page', 50));
    $this->get("/admin/customers/{$this->main->public_id}?q=0987654321&status=active&group=4&tag=vip&page=2&per_page=50&return_to=https%3A%2F%2Fevil.test")
        ->assertInertia(fn (Assert $page) => $page->component('Customer::Customers/Show')
            ->where('listUrl', route('admin.customers.index', ['q' => '0987654321', 'status' => 'active', 'group' => 4, 'tag' => 'vip', 'page' => 2, 'per_page' => 50]))
            ->has('orders', 1)->where('can.merge', true)->missing('insights')
            ->loadDeferredProps(fn (Assert $reload) => $reload->where('insights.1.label', 'Số đơn')->where('insights.1.value', 1)
                ->where('insights.3.kind', 'series')->has('insights.3.values', 12)));
    $this->get("/admin/customers/{$this->main->public_id}")->assertInertia(fn (Assert $page) => $page->where('listUrl', route('admin.customers.index')));
    $this->get('/admin/customers?per_page=500')->assertOk()->assertInertia(fn (Assert $page) => $page->where('pagination.per_page', 30));

    $this->post("/admin/customers/{$this->dupe->public_id}/merge", ['target' => $this->main->public_id])
        ->assertRedirect("/admin/customers/{$this->main->public_id}");

    expect(Order::query()->withoutGlobalScopes()->where('customer_id', $this->main->id)->count())->toBe(2)
        ->and($this->dupe->fresh()->status->value)->toBe('merged')
        ->and($this->dupe->fresh()->merged_into_id)->toBe($this->main->id)
        ->and((int) T::seed(fn () => Order::query()->where('customer_id', $this->main->id)->count()))->toBe(2)
        ->and(AuditLog::query()->where('action', 'customer.merged')->count())->toBe(1);
    Event::assertDispatched(CustomerMerged::class, fn (CustomerMerged $event): bool => $event->movedOrders === 1);

    // Khách đã merge không merge lại được; SĐT cũ được giải phóng cho hồ sơ mới.
    $this->post("/admin/customers/{$this->dupe->public_id}/merge", ['target' => $this->main->public_id])->assertSessionHasErrors();
    H::login($this, '0987654321');
    expect(Customer::query()->where('phone', '+84987654321')->where('status', 'active')->count())->toBe(1);

    $this->post("/admin/customers/{$this->main->public_id}/anonymize")->assertSessionHasNoErrors();
    expect($this->main->fresh()->status->value)->toBe('anonymized');
});

it('không có quyền merge/ẩn danh → 403', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'customers.view'])->create(), 'staff');
    $this->get('/admin/customers')->assertOk();
    $this->post("/admin/customers/{$this->dupe->public_id}/merge", ['target' => $this->main->public_id])->assertForbidden();
    $this->post("/admin/customers/{$this->main->public_id}/anonymize")->assertForbidden();
});

it('L33: danh sách khách sắp theo tên / ngày tạo ở server, giữ bộ lọc', function () {
    foreach (['Minh', 'An', 'Bình'] as $i => $name) {
        Customer::query()->create(['public_id' => (string) Str::ulid(), 'phone' => '+8490000000'.$i, 'full_name' => $name, 'status' => 'active']);
    }
    $this->actingAs(T::staff(['admin.access', 'customers.view']), 'staff');

    $names = fn (string $query) => array_values(array_intersect(array_column($this->get("/admin/customers{$query}")->assertOk()->viewData('page')['props']['customers'], 'full_name'), ['Minh', 'An', 'Bình']));
    expect($names('?sort=full_name&direction=asc&status=active'))->toBe(['An', 'Bình', 'Minh'])
        ->and($names('?sort=full_name&direction=desc'))->toBe(['Minh', 'Bình', 'An'])
        ->and($this->get('/admin/customers?sort=full_name&direction=asc')->viewData('page')['props']['sort'])->toBe(['key' => 'full_name', 'direction' => 'asc']);
});
