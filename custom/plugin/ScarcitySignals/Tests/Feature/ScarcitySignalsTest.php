<?php

use Illuminate\Support\Facades\Cache;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Ordering\Contracts\OrderStatistics;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Testing\StorefrontEnricherContract;
use Plugin\ScarcitySignals\Infrastructure\CardSignalsEnricher;
use Plugin\ScarcitySignals\Infrastructure\ProductSignalsEnricher;
use Plugin\ScarcitySignals\Infrastructure\Signals;
use Plugin\ScarcitySignals\ScarcitySignalsServiceProvider;

require_once __DIR__.'/../../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    // Mỗi size còn 2 (≤ ngưỡng chung 5 của Core, đặt dưới).
    ['s' => $this->s, 'm' => $this->m] = C::store(stock: 2);
    $this->product = $this->s->product;
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(PluginManager::class)->install(ScarcitySignalsServiceProvider::ID);
        app(PluginManager::class)->enable(ScarcitySignalsServiceProvider::ID);
    });
    app()->register(ScarcitySignalsServiceProvider::class);
    Cache::flush();
    $this->sold = [];
    app()->instance(OrderStatistics::class, Mockery::mock(OrderStatistics::class, fn (mixed $mock) => $mock->shouldReceive('confirmedQuantitiesByProduct')->andReturnUsing(fn () => $this->sold)));
    $this->set = fn (array $values) => T::seed(function () use ($values) {
        foreach ($values as $key => $value) {
            app(Settings::class)->set(ScarcitySignalsServiceProvider::ID, $key, $value);
        }
        Cache::flush();
    });
    $this->setCore = fn (int $threshold) => T::seed(function () use ($threshold) {
        app(Settings::class)->set('core', 'inventory.low_stock_threshold', $threshold);
        Cache::flush();
    });
    ($this->setCore)(5);
    $this->extension = fn () => $this->getJson('/api/storefront/v1/products/'.$this->product->slug)->assertOk()->json('data.extensions')[ScarcitySignalsServiceProvider::ID] ?? null;
});

// R26: implementation của plugin chạy bộ contract test của Core.
StorefrontEnricherContract::define('vani.scarcity-signals product', fn () => app(ProductSignalsEnricher::class), items: function (): array {
    $test = test();
    $test->sold = [$test->product->id => 12];

    return [['id' => $test->product->id, 'variants' => [['id' => $test->s->id]], 'breadcrumb' => []]];
});
StorefrontEnricherContract::define('vani.scarcity-signals card', fn () => app(CardSignalsEnricher::class), items: fn (): array => [['id' => 1, 'variant_ids' => [test()->s->id, test()->m->id]]]);

it('"Chỉ còn N" theo từng size khi 0 < còn lại ≤ ngưỡng; ngưỡng riêng theo danh mục lấy nhỏ nhất; tắt được', function () {
    expect(($this->extension)())->toBe(['low_stock' => [(string) $this->s->id => 2, (string) $this->m->id => 2], 'threshold' => 5, 'sold' => null]);
    $html = $this->get('/san-pham/'.$this->product->slug)->assertOk()->getContent();
    expect($html)->toContain('data-scarcity-left')->toContain('Chỉ còn __N__ sản phẩm');

    [$parent, $child] = T::seed(function () {
        $parent = Category::factory()->create(['slug' => 'nu']);

        return [$parent, Category::factory()->childOf($parent)->create(['slug' => 'dam'])];
    });
    T::seed(fn () => $this->product->update(['primary_category_id' => $child->id]));
    ($this->set)(['threshold_overrides' => "nu = 8\n{$child->id} = 1\nrác"]);
    expect(($this->extension)())->toBeNull(); // ngưỡng = min(8, 1) = 1 < 2

    ($this->set)(['threshold_overrides' => 'nu = 8']);
    expect(($this->extension)()['threshold'])->toBe(8);

    ($this->set)(['show_low_stock' => false]);
    expect(($this->extension)())->toBeNull();
    expect($this->get('/san-pham/'.$this->product->slug)->getContent())->not->toContain('data-scarcity-left');
});

it('"Đã bán N trong X ngày": số từ đơn đã thu tiền/đã giao; dưới mức tối thiểu hoặc tắt thì giấu', function () {
    $this->sold = [$this->product->id => 12];
    ($this->set)(['show_low_stock' => false, 'sold_window_days' => 14]);

    expect(($this->extension)()['sold'])->toBe(['count' => 12, 'days' => 14]);
    $this->get('/san-pham/'.$this->product->slug)->assertSee('Đã bán 12 trong 14 ngày qua');

    $this->sold = [$this->product->id => 2];
    Cache::flush();
    expect(($this->extension)())->toBeNull(); // 2 < mức tối thiểu 3

    $this->sold = [$this->product->id => 50];
    ($this->set)(['show_sold_count' => false]);
    expect(($this->extension)())->toBeNull();
});

it('nhãn "Sắp hết" trên thẻ và trang sản phẩm theo tổng số bán được của mọi size và ngưỡng chung của Core; còn nhiều hoặc tắt thì không có', function () {
    skipOnMysqlSearch();
    $search = fn () => $this->get('/tim-kiem?q='.urlencode('Đầm'))->assertOk()->getContent();
    $detail = fn () => $this->get('/san-pham/'.$this->product->slug)->assertOk();
    expect($search())->toContain('data-scarcity-badge'); // 2 + 2 = 4 ≤ 5
    $detail()->assertSeeInOrder(['data-slot="vani.storefront.pdp.badges"', 'data-scarcity-badge'], false);

    ($this->setCore)(3);
    expect($search())->not->toContain('data-scarcity-badge');
    $detail()->assertDontSee('data-scarcity-badge', false);

    ($this->setCore)(5);
    ($this->set)(['show_list_label' => false]);
    expect($search())->not->toContain('data-scarcity-badge');
    $detail()->assertDontSee('data-scarcity-badge', false);
});

it('dòng ngưỡng riêng sai định dạng bị bỏ; ngưỡng bị kẹp trong 1–100', function () {
    expect(Signals::overrides("ao-thun = 10\n 12=3 \nkhông hợp lệ\nvay = 0\nx = 500"))->toBe(['ao-thun' => 10, '12' => 3, 'x' => 100]);
});

it('ngưỡng riêng theo danh mục đi qua Core: trạng thái low_stock của Storefront API khớp với "Chỉ còn N" của plugin', function () {
    $category = T::seed(fn () => Category::factory()->create(['slug' => 'vay-cuoi']));
    T::seed(fn () => $this->product->update(['primary_category_id' => $category->id]));
    $status = fn () => $this->getJson('/api/storefront/v1/products/'.$this->product->slug)->assertOk()->json('data.inventory.availability_status');

    ($this->setCore)(1);
    expect($status())->toBe('in_stock')->and(($this->extension)())->toBeNull(); // 2 > 1

    ($this->set)(['threshold_overrides' => 'vay-cuoi = 4']);
    expect($status())->toBe('low_stock')->and(($this->extension)()['threshold'])->toBe(4);
});
