<?php

use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Domain\Plugin\PluginStatus;
use Modules\Extension\Persistence\Models\PluginRecord;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Identity\Persistence\Models\Role;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Ordering\Persistence\Models\Order;

/*
| Cửa hàng đang chạy đủ plugin rồi tắt hết, chỉ giữ `vani.shipping-flat-rate` và `vani.cod`: dữ liệu plugin để lại (khối trang chủ, menu,
| khuyến mãi, bảng giá, đơn cũ) không được chặn khách mua hàng và nhân viên nhập đơn.
*/

beforeEach(function () {
    Storage::fake('public');
    Cache::flush();
    $this->seed(DemoSeeder::class);
    PluginRecord::query()->whereNotIn('id', ['vani.shipping-flat-rate', 'vani.cod'])->update(['status' => PluginStatus::Disabled]);
    PluginActivation::forgetCache();
    app(PluginActivation::class)->flush();
    Cache::flush();
});

it('mở các trang bán hàng rồi mua COD với số trong nước, địa chỉ tự nhập và tra cứu được đơn', function (int $width, int $height) {
    $slug = DB::table('products')->where('product_code', 'VS-A02')->value('slug');
    $page = visit('/')->resize($width, $height)->assertNoJavaScriptErrors();
    foreach (['/danh-muc/phu-kien', '/tim-kiem?q=dam', '/tai-khoan/dang-nhap', "/san-pham/{$slug}"] as $url) {
        $page->navigate($url)->assertNoJavaScriptErrors()->assertScript("performance.getEntriesByType('navigation')[0].responseStatus", 200);
    }

    foreach ($page->script('() => [...document.querySelectorAll("fieldset[data-option-axis]")].map((axis) => axis.dataset.optionAxis)') as $axis) {
        $page->click("fieldset[data-option-axis=\"{$axis}\"] label:has(input:not(:disabled)) >> nth=0");
    }
    $page->click('[data-pdp-purchase]')
        ->assertVisible('[data-vani-offcanvas-cart][open]')
        ->navigate('/gio-hang')
        ->click('[data-cart-bottom] a[href$="/thanh-toan"]')
        ->assertPathIs('/thanh-toan')
        ->fill('#contact\\.full_name', 'Trần Minh Anh')
        ->fill('#contact\\.phone', '0987654321')
        ->fill('[name="shipping_address[province_name]"]', 'Thành phố Hồ Chí Minh')
        ->fill('[name="shipping_address[ward_name]"]', 'Phường Bến Thành')
        ->fill('#shipping_address\\.street_line', '45 Nguyễn Huệ')
        ->wait(0.8);
    $before = Order::query()->count();
    $page->click('[data-checkout-submit]:visible')->assertPathBeginsWith('/don-hang/');

    $order = Order::query()->where('public_id', basename($page->script('() => location.pathname')))->sole();
    expect(Order::query()->count())->toBe($before + 1)
        ->and($order)->payment_method->toBe('cod')->customer_phone->toBe('+84987654321')
        ->and($order->shipping_address['ward_name'])->toBe('Phường Bến Thành');
    $page->navigate('/tra-cuu-don')
        ->fill('#number', $order->number)->fill('#track-phone', '0987654321')->press('Tra cứu')
        ->assertSee($order->number)
        ->assertNoJavaScriptErrors();
})->with(['điện thoại' => [390, 844], 'máy tính' => [1440, 900]]);

it('Admin: các màn vận hành mở được, nhập đơn và đổi địa chỉ bằng tên tỉnh/phường tự nhập', function () {
    $owner = StaffUser::factory()->create();
    $role = Role::query()->firstOrCreate(['code' => 'owner_admin'], ['name' => 'Owner Admin', 'is_system' => true]);
    $role->syncPermissions([PermissionRegistry::WILDCARD]);
    $owner->roleAssignments()->create(['role_id' => $role->id]);
    $this->actingAs($owner, 'staff');

    // Bỏ Horizon: màn của thư viện, API của nó đọc thẳng Redis nên trả 500 ở máy không có Redis; quyền vào có OperationsDashboardsTest.
    // Mọi màn Admin của Core không cần tham số (lịch sử tồn cần chọn SKU), và trang của từng đơn demo (đơn trả bằng cổng đã tắt, đơn có phí/khuyến mãi của plugin).
    $urls = collect(Route::getRoutes()->getRoutesByMethod()['GET'])
        ->map(fn ($route): string => '/'.$route->uri())
        ->filter(fn (string $uri): bool => (str_starts_with($uri, '/admin/') || $uri === '/admin') && ! str_contains($uri, '{') && ! str_starts_with($uri, '/admin/plugins/') && ! str_starts_with($uri, '/admin/system/horizon') && $uri !== '/admin/inventory/movements')
        ->merge(Order::query()->pluck('id')->map(fn (int $id): string => "/admin/orders/orders/{$id}"));
    expect($urls->count())->toBeGreaterThan(60)
        ->and($urls->mapWithKeys(fn (string $url): array => [$url => $this->get($url)->baseResponse->getStatusCode()])->filter(fn (int $status): bool => $status >= 400)->all())->toBe([]);

    $sku = DB::table('variants')->join('stock_levels', 'stock_levels.variant_id', '=', 'variants.id')->join('products', 'products.id', '=', 'variants.product_id')
        ->where('product_code', 'VS-A02')->where('variants.status', 'active')->whereRaw('on_hand - reserved > 3')->value('sku');

    $page = visit('/admin/orders/new')
        ->type('[data-add-variant] input', $sku)
        ->click('[role="option"]')
        ->type('input[maxlength="120"] >> nth=0', 'Chị Hoa')
        ->type('input[type="tel"]', '0987654321')
        ->type('[data-province-name]', 'Thành phố Hồ Chí Minh')
        ->type('[data-ward-name]', 'Phường Bến Thành')
        ->type('input[maxlength="255"]', '12 Lê Lợi')
        ->click('[data-quote]')
        ->click('[data-place]')
        ->assertSee('Đã tạo đơn');
    $order = Order::query()->latest('id')->first();
    expect($order)->source->toBe('admin')->customer_phone->toBe('+84987654321');

    $page->click('#order-edit-address')
        ->fill('[data-ward-name]', 'Phường Sài Gòn')
        ->fill('form:has([data-ward-name]) input[maxlength="255"]', 'Khách gọi đổi')
        ->click('form:has([data-ward-name]) button[type="submit"]')
        ->assertSee('Phường Sài Gòn')
        ->assertNoJavaScriptErrors();
    expect($order->fresh()->shipping_address)->toMatchArray(['ward_name' => 'Phường Sài Gòn', 'ward_code' => '']);
});
