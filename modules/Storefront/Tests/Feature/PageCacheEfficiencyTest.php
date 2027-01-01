<?php

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Facades\Hook;
use Modules\Inventory\Application\LowStockThreshold;
use Modules\Inventory\Contracts\Data\ReservationLine;
use Modules\Inventory\Contracts\Data\ReservationRequest;
use Modules\Inventory\Contracts\InventoryReservation;
use Modules\Shared\Application\PageCache\BatchedPageCacheInvalidator;
use Modules\Shared\Application\PageCache\PageCacheTagVersions;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Storefront\Application\Headless\DeliverCacheInvalidation;
use Modules\Storefront\Application\PageCache\PageCacheStore;
use Modules\Storefront\Contracts\SharedPageData;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Chỉ xoá đúng phần khách thấy đổi (ADR-051): đơn hàng không đổi nhãn còn hàng, thay đổi ở nơi khác thì
| trang và dữ liệu dùng chung đã cache vẫn dùng tiếp, cho cả trang Blade lẫn Storefront API.
*/

beforeEach(function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    ['s' => $this->s, 'location' => $this->location] = C::store();
    $this->pages = ['/san-pham/'.$this->s->product->slug, '/api/storefront/v1/products/'.$this->s->product->slug];
    Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->getTimestamp(), 3600);
    $this->runBatch = fn () => $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    ($this->runBatch)();
    $this->states = function (): array {
        return array_map(function (string $url): ?string {
            app()->forgetScopedInstances();

            return $this->get($url)->assertOk()->headers->get('X-Vani-Cache');
        }, $this->pages);
    };
    $this->warm = function (): void {
        ($this->states)();
        expect(($this->states)())->toBe(['HIT', 'HIT']);
    };
    $this->reserve = fn (string $key, int $quantity) => app(InventoryReservation::class)->reserve(new ReservationRequest($key, [new ReservationLine($this->s->id, $quantity)], 600));
});

it('đơn hàng không làm đổi nhãn còn hàng: trang và API vẫn HIT qua cả giữ, xuất, trả hàng; headless không nhận webhook', function () {
    config(['vanishop.storefront.revalidate_url' => 'https://shop.example.test/api/internal/revalidate', 'vanishop.storefront.revalidate_secret' => str_repeat('k', 32)]);
    Bus::fake([DeliverCacheInvalidation::class]);
    ($this->warm)();

    ($this->reserve)('don-1', 2);
    expect(($this->states)())->toBe(['HIT', 'HIT']);
    app(InventoryReservation::class)->commit('don-1');
    ($this->reserve)('don-2', 1);
    app(InventoryReservation::class)->release('don-2', 'huỷ');
    ($this->runBatch)();

    expect(($this->states)())->toBe(['HIT', 'HIT']);
    Bus::assertNotDispatched(DeliverCacheInvalidation::class);
});

it('tồn chạm hoặc rời mức sắp hết, hết hàng: trang và API dựng lại ngay', function (int $held, int $quantity) {
    if ($held > 0) {
        ($this->reserve)('truoc', $held);
    }
    ($this->warm)();

    ($this->reserve)('don-1', $quantity);
    expect(($this->states)())->toBe(['MISS', 'MISS']);

    ($this->warm)();
    app(InventoryReservation::class)->release('don-1', 'huỷ');
    expect(($this->states)())->toBe(['MISS', 'MISS']);
})->with([
    'vừa chạm ngưỡng (10 → 3)' => [0, 7],
    'trong vùng sắp hết (3 → 2)' => [7, 1],
    'hết hàng (10 → 0)' => [0, 10],
]);

it('ngưỡng sắp hết riêng của sản phẩm cao hơn ngưỡng cửa hàng: trang theo đúng ngưỡng riêng', function () {
    Hook::onFilter(LowStockThreshold::HOOK, fn (int $threshold): int => 9);
    ($this->warm)();

    ($this->reserve)('don-1', 1);

    expect(($this->states)())->toBe(['MISS', 'MISS']);
    $this->getJson($this->pages[1])->assertJsonPath('data.inventory.availability_status', 'in_stock'); // SKU còn lại vẫn 10
});

it('dữ liệu dùng chung có tag chỉ tính lại khi tag của nó đổi; không khai tag thì tính lại sau mọi lượt xoá như trước', function () {
    $computed = ['menu' => 0, 'khong-tag' => 0];
    $read = function () use (&$computed): void {
        app()->forgetScopedInstances();
        app(SharedPageData::class)->remember('menu', function () use (&$computed): int {
            app(PageCacheTags::class)->add('menu:test');

            return ++$computed['menu'];
        });
        app(SharedPageData::class)->remember('khong-tag', function () use (&$computed): int {
            return ++$computed['khong-tag'];
        });
    };
    $read();
    $read();
    expect($computed)->toBe(['menu' => 1, 'khong-tag' => 1]);

    app(PageCacheTagVersions::class)->rotate(['product:1']);
    $read();
    expect($computed)->toBe(['menu' => 1, 'khong-tag' => 2]);

    app(PageCacheTagVersions::class)->rotate(['menu:test']);
    $read();
    app(PageCacheTagVersions::class)->rotate([PageCacheTags::EVERYTHING]);
    $read();
    expect($computed)->toBe(['menu' => 3, 'khong-tag' => 4]);
});

it('dữ liệu dùng chung tính xong sau lượt xoá tag của nó thì không được lưu', function () {
    app(SharedPageData::class)->remember('menu', function (): string {
        app(PageCacheTags::class)->add('menu:test');
        app(PageCacheTagVersions::class)->rotate(['menu:test']);

        return 'cũ';
    });
    app()->forgetScopedInstances();

    expect(app(SharedPageData::class)->remember('menu', fn (): string => 'mới'))->toBe('mới');
});

it('trang đang dựng chỉ bị bỏ khi dữ liệu của chính nó bị xoá, hoặc cả store bị xoá', function (Closure $during, bool $stored) {
    app(PageCacheTagVersions::class)->rotate([PageCacheTags::EVERYTHING]);
    $this->travel(1)->minutes();
    $store = app(PageCacheStore::class);
    $start = $store->generation();

    $during();

    expect($store->put('vani:page:test', 'x', 200, [], ['product:1'], now()->addHour()->getTimestamp(), $start))->toBe($stored);
})->with([
    'xoá sản phẩm khác' => [fn () => app(PageCacheTagVersions::class)->rotate(['product:2']), true],
    'xoá sản phẩm này' => [fn () => app(PageCacheTagVersions::class)->rotate(['product:1']), false],
    'xoá toàn bộ' => [fn () => app(PageCacheTagVersions::class)->rotate([PageCacheTags::EVERYTHING]), false],
    'cache:clear' => [fn () => Cache::flush(), false],
]);

it('sản phẩm không theo dõi tồn: đơn hàng không xoá cache', function () {
    Product::query()->whereKey($this->s->product_id)->update(['track_inventory' => false]);
    ($this->warm)();

    ($this->reserve)('don-1', 50);
    app(InventoryReservation::class)->commit('don-1');

    expect(($this->states)())->toBe(['HIT', 'HIT']);
});
