<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Inventory\Events\StockRanLow;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/InventoryTestHelpers.php';

/*
| Quét SKU sắp hết để báo nhân viên. Ngưỡng mặc định 3.
*/
beforeEach(function () {
    [$this->s, $this->m] = array_map(fn (mixed $variant): int => (int) $variant->id, P::variants(T::product()));
    $this->location = I::location();
    $this->stock = fn (int $variantId, int $quantity) => I::stock($this->location, $variantId, $quantity);
    ($this->stock)($this->s, 10);
    ($this->stock)($this->m, 10);
    $this->batches = [];
    Event::listen(StockRanLow::class, function (StockRanLow $event): void {
        $this->batches[] = $event->sellable;
    });
    /** @return list<array<int, int>> các lần báo của lượt quét này */
    $this->scan = function (): array {
        $this->batches = [];
        $this->artisan('vani:inventory:notice-low-stock')->assertSuccessful();

        return $this->batches;
    };
});

it('mỗi SKU báo một lần cho mỗi mức: sắp hết rồi hết hàng', function () {
    expect(($this->scan)())->toBe([]);

    ($this->stock)($this->s, 3);
    expect(($this->scan)())->toBe([[$this->s => 3]])->and(($this->scan)())->toBe([]);

    ($this->stock)($this->s, 0);
    ($this->stock)($this->m, 1);
    expect(($this->scan)())->toBe([[$this->s => 0, $this->m => 1]])->and(($this->scan)())->toBe([]);

    ($this->stock)($this->s, 2); // nhập thêm chưa đủ: vẫn là SKU đã báo
    expect(($this->scan)())->toBe([]);
});

it('có hàng lại rồi lại sắp hết: trong 24 giờ không báo lặp, sau đó báo lại', function () {
    ($this->stock)($this->s, 2);
    ($this->scan)();
    ($this->stock)($this->s, 10);
    ($this->scan)();
    ($this->stock)($this->s, 2);
    expect(($this->scan)())->toBe([]);

    ($this->stock)($this->s, 10);
    $this->travel(25)->hours();
    ($this->scan)();
    ($this->stock)($this->s, 2);
    expect(($this->scan)())->toBe([[$this->s => 2]]);
});

it('sản phẩm ngừng bán không báo', function () {
    ($this->stock)($this->s, 0);
    DB::table('stock_grid_index')->where('variant_id', $this->s)->update(['status' => 'archived']);
    expect(($this->scan)())->toBe([]);
});
