<?php

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Plugin\SizeChart\Infrastructure\SizeCharts;
use Plugin\SizeChart\SizeChartServiceProvider;

require_once __DIR__.'/../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| CSP chỉ báo cáo với JS của plugin tuỳ chọn; phần của Core: tests/Browser/ContentSecurityPolicyTest.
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
        ->select('#region_code', '29')
        ->type('[data-city-filter]', 'ben thanh')
        ->assertValue('#city_code', '70101065')
        ->fill('#shipping_address\\.street_line', '45 Nguyễn Huệ')
        ->wait(0.5)
        ->click('[data-checkout-submit]:visible')
        ->assertPathBeginsWith('/don-hang/')
        ->assertNoJavaScriptErrors()
        ->wait(1);

    expect(Order::query()->count())->toBe(1)->and($this->violations)->toBe([]);
});
