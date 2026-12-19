<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Testing\DemoContentContract;
use Modules\Extension\Testing\FakeDemoStore;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Plugin\ProductViews\Console\FlushViewsCommand;
use Plugin\ProductViews\Database\ProductViewsDemoContent;
use Plugin\ProductViews\Infrastructure\ViewCounter;
use Plugin\ProductViews\ProductViewsServiceProvider;

require_once __DIR__.'/../../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    ['s' => $this->s, 'brand' => $this->brand] = C::store();
    $this->product = $this->s->product;
    $this->plugin = fn (string $action) => app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(PluginManager::class)->{$action}(ProductViewsServiceProvider::ID));
    ($this->plugin)('install');
    ($this->plugin)('enable');
    app()->register(ProductViewsServiceProvider::class);
    app(Kernel::class)->registerCommand(app(FlushViewsCommand::class));
    $this->view = fn (string $viewer) => $this->post('/api/storefront/v1/products/views', ['product_id' => $this->product->id, 'viewer_id' => $viewer], ['Sec-Fetch-Site' => 'same-origin'])->assertNoContent();
    $this->counts = fn (int $days = 30): array => app(ViewCounter::class)->counts([$this->product->id], $days);
});

it('đếm lượt xem Core đã tính (đã lọc trùng): cộng trong cache, ghi dồn khi flush', function () {
    ($this->view)(str_repeat('a', 32));
    ($this->view)(str_repeat('a', 32)); // trùng người xem: Core không phát event
    ($this->view)(str_repeat('b', 32));
    expect(DB::table(ViewCounter::TABLE)->count())->toBe(0);

    $this->artisan('vani:product-views:flush')->assertSuccessful();
    expect(($this->counts)())->toBe([$this->product->id => 2]);

    $this->artisan('vani:product-views:flush')->assertSuccessful(); // chạy lại không cộng trùng
    expect(($this->counts)())->toBe([$this->product->id => 2]);
});

it('plugin tắt: beacon vẫn 204, không đếm', function () {
    ($this->plugin)('disable');
    ($this->view)(str_repeat('c', 32));
    $this->artisan('vani:product-views:flush')->assertSuccessful();

    expect(($this->counts)())->toBe([]);
});

it('thống kê: tổng theo khoảng ngày, xem nhiều nhất', function () {
    $other = T::product($this->brand->id, ['name' => 'Áo khác']);
    DB::table(ViewCounter::TABLE)->insert([
        ['product_id' => $this->product->id, 'hour' => now()->utc()->subDays(2)->startOfHour(), 'views' => 3],
        ['product_id' => $this->product->id, 'hour' => now()->utc()->subDays(40)->startOfHour(), 'views' => 100],
        ['product_id' => $other->id, 'hour' => now()->utc()->subHour()->startOfHour(), 'views' => 5],
    ]);

    expect(app(ViewCounter::class)->top(30, 5))->toBe([$other->id => 5, $this->product->id => 3])
        ->and(($this->counts)(60))->toBe([$this->product->id => 103]);
});

it('gộp lượt xem theo giờ cũ hơn 30 ngày thành theo ngày, giữ tổng', function () {
    $day = now()->utc()->subDays(40)->startOfDay();
    DB::table(ViewCounter::TABLE)->insert([
        ['product_id' => $this->product->id, 'hour' => $day->copy()->addHours(9)->toDateTimeString(), 'views' => 3],
        ['product_id' => $this->product->id, 'hour' => $day->copy()->addHours(20)->toDateTimeString(), 'views' => 4],
        ['product_id' => $this->product->id, 'hour' => now()->utc()->subDays(2)->startOfHour()->toDateTimeString(), 'views' => 5],
    ]);

    $this->artisan('vani:product-views:flush --compact')->assertSuccessful();

    expect(DB::table(ViewCounter::TABLE)->orderBy('hour')->pluck('views', 'hour')->all())->toBe([$day->toDateTimeString() => 7, now()->utc()->subDays(2)->startOfHour()->toDateTimeString() => 5])
        ->and(($this->counts)(60))->toBe([$this->product->id => 12]);
});

it('đếm được cả khi cache store là database (increment không tự tạo khoá)', function () {
    config(['cache.default' => 'database']);
    $this->app->forgetInstance('cache.store');

    ($this->view)(str_repeat('e', 32));
    $this->artisan('vani:product-views:flush')->assertSuccessful();

    expect(($this->counts)())->toBe([$this->product->id => 1]);
});

it('Admin: cột "Lượt xem 30 ngày" ở danh sách sản phẩm', function () {
    DB::table(ViewCounter::TABLE)->insert(['product_id' => $this->product->id, 'hour' => now()->utc()->startOfHour(), 'views' => 7]);

    $this->actingAs(T::staff(['admin.access', 'catalog.view']), 'staff')
        ->get('/admin/catalog/products')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->missing('products.0.views')
            ->where('extensions.columns', fn (mixed $columns): bool => collect($columns)->contains('key', 'vani.product-views:views'))
            ->where("extensions.values.{$this->product->id}", fn (mixed $values): bool => collect($values)->get('vani.product-views:views') === 7));
});

DemoContentContract::define('vani.product-views', fn () => app(ProductViewsDemoContent::class), fn () => new FakeDemoStore(products: ['VS-D01' => test()->product->id]));
