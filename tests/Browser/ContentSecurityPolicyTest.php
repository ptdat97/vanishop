<?php

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Plugin\SizeChart\Infrastructure\SizeCharts;
use Plugin\SizeChart\SizeChartServiceProvider;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| CSP chỉ báo cáo (P1-4): trình duyệt thật đi một vòng mua hàng và các trang Admin chính mà không báo vi phạm nào. Vi phạm
| đọc từ log `csp.violation` do chính trình duyệt gửi về.
*/

beforeEach(function () {
    ['s' => $this->s] = C::store();
    $this->violations = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event): void {
        if ($event->message === 'csp.violation') {
            $this->violations[] = $event->context;
        }
    });
});

it('script inline trong trang: trình duyệt gửi báo cáo về cửa hàng', function () {
    $page = visit('/');
    $page->script('() => { const s = document.createElement("script"); s.textContent = "window.injected = 1"; document.head.append(s); }');
    $page->wait(1);

    expect($this->violations)->toHaveCount(1)
        ->and($this->violations[0])->toMatchArray(['blocked' => 'inline', 'route' => 'storefront.home']);
});

it('một vòng mua hàng có bảng size không có vi phạm', function () {
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(PluginManager::class)->install(SizeChartServiceProvider::ID);
        app(PluginManager::class)->enable(SizeChartServiceProvider::ID);
    });
    app()->register(SizeChartServiceProvider::class);
    T::seed(fn () => app(SizeCharts::class)->save(['names' => ['vi' => 'Bảng size đầm'], 'base_unit' => 'cm', 'display_unit' => null,
        'blocks' => [['type' => 'table', 'rows' => [['Size', 'Ngực'], ['S', '80']]]], 'advisor_enabled' => true,
        'advisor_rules' => [['size' => 'S', 'height_min' => 150, 'height_max' => 160, 'weight_min' => 40, 'weight_max' => 50, 'note' => '']], 'is_default' => true, 'active' => true]));

    $page = visit('/')->on()->desktop();
    $page->navigate('/tim-kiem?q='.urlencode('Đầm lụa'))
        ->navigate('/san-pham/'.$this->s->product->slug.'?sku='.$this->s->sku)
        ->click('[data-size-chart-open]')
        ->assertSee('Bảng size đầm')
        ->fill('[data-advisor-height]', '155')
        ->fill('[data-advisor-weight]', '45')
        ->click('[data-advisor-run]')
        ->assertSeeIn('[data-advisor-result]', 'S')
        ->click('[data-size-chart-dialog] [data-vani-modal-close]')
        ->click('[data-pdp-purchase]')
        ->assertVisible('[data-vani-offcanvas-cart][open]')
        ->navigate('/gio-hang')
        ->navigate('/thanh-toan')
        ->fill('#contact\\.full_name', 'Trần Minh Anh')
        ->fill('#contact\\.phone', '0987654321')
        ->select('#province_code', '29')
        ->type('[data-ward-filter]', 'ben thanh')
        ->assertValue('#ward_code', '70101065')
        ->fill('#shipping_address\\.street_line', '45 Nguyễn Huệ')
        ->wait(0.5)
        ->click('[data-checkout-submit]:visible')
        ->assertPathBeginsWith('/don-hang/')
        ->assertNoJavaScriptErrors()
        ->wait(1);

    expect(Order::query()->count())->toBe(1)->and($this->violations)->toBe([]);
});

it('các trang Admin chính và phiếu giao không có vi phạm', function () {
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("/api/storefront/v1/checkout/{$created->json('data.id')}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'k-csp-admin-pages'])->assertCreated();
    $order = Order::query()->withoutGlobalScopes()->sole();
    $this->actingAs(StaffUser::factory()->withPermissions(['*'])->create(), 'staff');

    $page = visit('/admin');
    foreach ([
        '/admin/orders/orders', "/admin/orders/orders/{$order->id}", '/admin/orders/new', '/admin/catalog/products', "/admin/catalog/products/{$this->s->product_id}/edit",
        '/admin/inventory/stock', '/admin/payment/payments', '/admin/customers', '/admin/settings', '/admin/storefront/menus',
    ] as $path) {
        $page->navigate($path)->assertPresent('[data-admin-topbar]')->assertNoJavaScriptErrors()->wait(0.5);
    }
    // Hộp in làm trình duyệt dừng: thay bằng bộ đếm, rồi bấm nút "In".
    $page->navigate("/admin/orders/orders/print?ids[]={$order->id}");
    $page->script('() => { window.printed = 0; window.print = () => { window.printed++; }; }');
    $page->click('[data-print]')->wait(1);

    expect($page->script('() => window.printed'))->toBe(1)->and($this->violations)->toBe([]);
});
