<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;

require_once __DIR__.'/CustomerTestHelpers.php';

/*
| Lọc khách theo hành vi mua: số đơn, tổng chi tiêu, lần mua gần nhất (tính lùi từ hôm nay để bộ lọc đã lưu tự cập nhật).
*/

beforeEach(function () {
    foreach ([['Chưa mua', 0, 0, null], ['Mua một lần', 1, 300_000, 10], ['Khách quen', 5, 4_000_000, 40], ['Đã lâu', 3, 9_000_000, 200]] as $i => [$name, $orders, $spent, $daysAgo]) {
        H::account('091234567'.$i)->update([
            'full_name' => $name, 'orders_count' => $orders, 'total_spent' => $spent, 'last_order_at' => $daysAgo === null ? null : now()->subDays($daysAgo),
        ]);
    }
    $this->actingAs(T::staff(['admin.access', 'customers.view', 'customers.pii']), 'staff');
    $this->names = fn (string $query): array => array_column($this->get("/admin/customers?{$query}")->assertOk()->viewData('page')['props']['customers'], 'full_name');
});

it('lọc theo hành vi mua', function (string $query, array $expected) {
    expect(($this->names)("{$query}&sort=orders_count&direction=asc"))->toBe($expected);
})->with([
    'số đơn từ' => ['orders_min=3', ['Đã lâu', 'Khách quen']],
    'chưa mua lần nào' => ['orders_max=0', ['Chưa mua']],
    'khoảng chi tiêu' => ['spent_min=300000&spent_max=4000000', ['Mua một lần', 'Khách quen']],
    'mới mua' => ['last_order=within_30', ['Mua một lần']],
    'lâu chưa mua lại, không gồm khách chưa từng mua' => ['last_order=over_180', ['Đã lâu']],
    'kết hợp' => ['orders_min=2&spent_min=1000000&last_order=within_90', ['Khách quen']],
    'giá trị lạ bị bỏ qua' => ['orders_min=abc&spent_min=-5&last_order=tuan_nay&orders_max[]=1', ['Chưa mua', 'Mua một lần', 'Đã lâu', 'Khách quen']],
]);

it('bộ lọc đã lưu tự cập nhật: khách quá hạn mua lại vào danh sách khi thời gian trôi', function () {
    expect(($this->names)('last_order=over_60'))->toBe(['Đã lâu']);
    $this->travel(30)->days();
    expect(($this->names)('last_order=over_60'))->toBe(['Đã lâu', 'Khách quen']);
});

it('trang trả số liệu mua, giá trị đang lọc và giữ bộ lọc ở link quay lại', function () {
    $this->get('/admin/customers?spent_min=5000000&sort=total_spent&direction=desc')->assertInertia(fn (Assert $page) => $page
        ->has('customers', 1)->where('customers.0.orders_count', 3)->where('customers.0.total_spent', 9_000_000)
        ->where('filters.spent_min', 5_000_000)->where('filters.last_order', null)->where('sort.key', 'total_spent'));

    $id = Customer::query()->where('full_name', 'Đã lâu')->value('public_id');
    $this->get("/admin/customers/{$id}?spent_min=5000000&last_order=over_180")->assertInertia(fn (Assert $page) => $page
        ->where('listUrl', route('admin.customers.index', ['spent_min' => 5_000_000, 'last_order' => 'over_180'])));
});

it('đơn thật đưa khách vào bộ lọc; huỷ đơn thì khách ra khỏi bộ lọc', function () {
    ['s' => $s] = C::store();
    H::guestOrder($this, $s->id, 'purchase-filter', ['phone' => '0987654321', 'full_name' => 'Khách mới']);
    $staff = T::staff(['admin.access', 'customers.view', 'customers.pii', 'orders.cancel']);
    $this->actingAs($staff, 'staff');
    expect(($this->names)('orders_min=1&orders_max=1&last_order=within_30'))->toContain('Khách mới');

    $order = DB::table('orders')->latest('id')->value('id');
    $this->post("/admin/orders/orders/{$order}/cancel", ['reason' => 'Khách đổi ý'])->assertRedirect()->assertSessionHasNoErrors();
    expect(($this->names)('orders_min=1'))->not->toContain('Khách mới');
});
