<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalog\Application\Products\ProductAdminSearch;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Application\CustomerAdminSearch;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Extension\Contracts\AdminSearchProvider;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Testing\AdminSearchProviderContract;
use Modules\Ordering\Application\OrderAdminSearch;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Bảng lệnh Ctrl+K (ADR-039, 2026-12-18): trang Admin (menu + tab) và kết quả của AdminSearchProvider theo quyền; liên hệ của
| khách bị che khi thiếu quyền `customers.pii`; nhóm lỗi bị bỏ.
*/

beforeEach(function () {
    C::store();
    H::account('0912345678', 'lan@example.com')->update(['full_name' => 'Nguyễn Thị Lan']);
    DB::table('orders')->insert([
        'public_id' => strtoupper((string) Str::ulid()), 'number' => 'VS1001', 'source' => 'web', 'currency_code' => 'VND',
        'order_status' => 'confirmed', 'payment_status' => 'pending', 'fulfillment_status' => 'unfulfilled', 'payment_method' => 'cod',
        'subtotal_amount' => 300_000, 'discount_amount' => 0, 'shipping_amount' => 0, 'tax_amount' => 0, 'total_amount' => 300_000,
        'customer_phone' => '+84912345678', 'customer_snapshot' => json_encode(['full_name' => 'Nguyễn Thị Lan']), 'shipping_address' => '{}',
        'shipping_method' => '{}', 'reservation_key' => 'rk-search', 'placed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
});

it('tìm trang Admin theo tên trang hoặc mục menu, không dấu; chỉ trang nhân viên được xem', function () {
    $this->actingAs(T::staff(['admin.access', 'catalog.view']), 'staff');

    $pages = $this->getJson('/admin/search?q=danh muc')->assertOk()->json('pages');
    expect(collect($pages)->pluck('label'))->toContain('Danh mục')
        ->and(collect($pages)->firstWhere('label', 'Danh mục')['context'])->toBe('Sản phẩm');

    expect($this->getJson('/admin/search?q=khach hang')->json('pages'))->toBe([]);
});

it('đơn, sản phẩm, khách theo quyền; thiếu quyền liên hệ thì che tên/SĐT/email', function () {
    skipOnMysqlSearch();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'catalog.view', 'customers.view']), 'staff');

    $groups = collect($this->getJson('/admin/search?q=0912345678')->assertOk()->json('groups'));
    expect($groups->pluck('key')->all())->toBe(['orders', 'customers'])
        ->and($groups[0]['results'][0]['title'])->toBe('VS1001')
        ->and($groups[0]['results'][0]['subtitle'])->toContain('Đã xác nhận')->not->toContain('Nguyễn Thị Lan')
        ->and($groups[1]['results'][0]['title'])->not->toBe('Nguyễn Thị Lan')
        ->and($groups[1]['results'][0]['subtitle'])->not->toContain('lan@example.com');

    expect($this->getJson('/admin/search?q=dam lua')->json('groups.0'))->toMatchArray(['key' => 'products', 'label' => 'Sản phẩm'])
        ->and($this->getJson('/admin/search?q=vs1001')->json('groups.0.results.0.url'))->toEndWith('/admin/orders/orders/'.DB::table('orders')->value('id'));

    $this->actingAs(T::staff(['admin.access', 'orders.view', 'customers.view', 'customers.pii']), 'staff');
    $groups = $this->getJson('/admin/search?q=0912345678')->json('groups');
    expect($groups[0]['results'][0]['subtitle'])->toContain('Nguyễn Thị Lan')
        ->and($groups[1]['results'][0]['title'])->toBe('Nguyễn Thị Lan')
        ->and($groups[1]['results'][0]['subtitle'])->toContain('lan@example.com');

    $this->actingAs(T::staff(['admin.access']), 'staff');
    expect($this->getJson('/admin/search?q=0912345678')->json('groups'))->toBe([]);
});

it('từ khoá dưới 2 ký tự chỉ tìm trang; nhóm lỗi bị bỏ, nhóm khác vẫn trả; phải vào được Admin', function () {
    app()->instance('test.search.broken', new class implements AdminSearchProvider
    {
        public function key(): string
        {
            return 'broken';
        }

        public function label(): string
        {
            return 'Hỏng';
        }

        public function permission(): ?string
        {
            return null;
        }

        public function order(): int
        {
            return 0;
        }

        public function search(string $term, int $limit): array
        {
            throw new RuntimeException('hỏng');
        }
    });
    app(Extensions::class)->tag(['test.search.broken'], AdminSearchProvider::TAG);
    $this->actingAs(T::staff(['admin.access', 'orders.view']), 'staff');

    expect($this->getJson('/admin/search?q=v')->json('groups'))->toBe([])
        ->and(collect($this->getJson('/admin/search?q=VS1001')->json('groups'))->pluck('key')->all())->toBe(['orders']);

    $this->actingAs(T::staff([]), 'staff')->getJson('/admin/search?q=VS1001')->assertForbidden();
});

$staff = fn (string $term): Closure => function () use ($term): string {
    test()->actingAs(T::staff(['admin.access', 'orders.view', 'catalog.view', 'customers.view']), 'staff');

    return $term;
};
AdminSearchProviderContract::define('orders', fn () => app(OrderAdminSearch::class), $staff('VS1001'));
AdminSearchProviderContract::define('products', fn () => app(ProductAdminSearch::class), $staff('dam lua'));
AdminSearchProviderContract::define('customers', fn () => app(CustomerAdminSearch::class), $staff('0912345678'));
