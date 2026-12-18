<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Products\VariantComponentEditor;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Inventory\Application\StockAdjustmentService;
use Modules\Inventory\Contracts\AvailabilityReader;
use Modules\Inventory\Contracts\Data\ReservationLine;
use Modules\Inventory\Contracts\Data\ReservationRequest;
use Modules\Inventory\Contracts\Data\ReservedLine;
use Modules\Inventory\Contracts\InventoryReservation;
use Modules\Inventory\Contracts\StockUnavailable;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

require_once __DIR__.'/InventoryTestHelpers.php';

/*
| Set bán một SKU (ADR-059): tồn bán được và hàng giữ tính theo SKU thành phần; mỗi bộ trọn ở một kho.
*/
beforeEach(function () {
    $brand = Brand::factory()->create();
    [$this->top] = P::variants(T::product($brand->id), ['M']);
    [$this->skirt] = P::variants(T::product($brand->id), ['M']);
    [$this->bag] = P::variants(T::product($brand->id), ['F']);
    [$this->set, $this->setL] = P::variants(T::product($brand->id), ['M', 'L']);
    $this->recipe = [$this->top->id => 1, $this->skirt->id => 2];
    T::seed(fn () => app(VariantComponentEditor::class)->replace($this->set->id, $this->recipe));
    $this->hn = I::location(['code' => 'WH-HN', 'priority' => 10]);
    $this->hcm = I::location(['code' => 'WH-HCM', 'priority' => 5]);
    app(CurrentContext::class)->set(new ContextScope(Actor::guest()));

    $this->reservations = app(InventoryReservation::class);
    $this->reserve = fn (string $key, ReservationLine ...$lines): array => $this->reservations->reserve(new ReservationRequest($key, array_values($lines)));
    $this->line = fn (int $quantity): ReservationLine => new ReservationLine($this->set->id, $quantity, $this->recipe);
    $this->ats = fn (Variant $variant): int => app(AvailabilityReader::class)->forVariants([$variant->id])[$variant->id];
    $this->reserved = fn (): array => DB::table('stock_levels')->where('reserved', '>', 0)->orderBy('location_id')->orderBy('variant_id')->get()
        ->map(fn (object $row): array => [(int) $row->location_id, (int) $row->variant_id, (int) $row->reserved])->all();
});

it('ATS của set = số bộ đóng được trọn ở từng kho, không cộng món nằm khác kho', function () {
    I::stock($this->hn, $this->top->id, 5);
    I::stock($this->hn, $this->skirt->id, 5);  // 2 bộ, dư 1 váy
    I::stock($this->hcm, $this->top->id, 1);
    I::stock($this->hcm, $this->skirt->id, 3); // 1 bộ, dư 1 váy
    expect(($this->ats)($this->set))->toBe(3);

    // Áo chỉ ở Hà Nội, váy chỉ ở HCM: không kho nào đóng được bộ nào.
    DB::table('stock_levels')->where('location_id', $this->hn->id)->where('variant_id', $this->skirt->id)->update(['on_hand' => 0]);
    DB::table('stock_levels')->where('location_id', $this->hcm->id)->where('variant_id', $this->top->id)->update(['on_hand' => 0]);
    expect(($this->ats)($this->set))->toBe(0);
});

it('ATS của set: món ngừng bán → 0; món không theo dõi tồn không giới hạn số bộ', function () {
    I::stock($this->hn, $this->top->id, 4);
    expect(($this->ats)($this->set))->toBe(0);

    Product::query()->whereKey($this->skirt->product_id)->update(['track_inventory' => false]);
    expect(($this->ats)($this->set))->toBe(4);
    Product::query()->whereKey($this->top->product_id)->update(['track_inventory' => false]);
    expect(($this->ats)($this->set))->toBe(AvailabilityReader::UNLIMITED);

    Variant::query()->whereKey($this->skirt->id)->update(['status' => 'inactive']);
    expect(($this->ats)($this->set))->toBe(0);
});

it('giữ từng món theo trọn bộ ở một kho, ghi SKU set trên dòng giữ, gọi lại không giữ thêm', function () {
    foreach ([$this->hn, $this->hcm] as $location) {
        I::stock($location, $this->top->id, 5);
        I::stock($location, $this->skirt->id, 3); // mỗi kho 1 bộ
    }

    $lines = ($this->reserve)('order:1', ($this->line)(2));
    expect(array_map(fn (ReservedLine $line): array => [$line->locationId, $line->variantId, $line->quantity, $line->setVariantId], $lines))->toEqualCanonicalizing([
        [$this->hn->id, $this->top->id, 1, $this->set->id], [$this->hn->id, $this->skirt->id, 2, $this->set->id],
        [$this->hcm->id, $this->top->id, 1, $this->set->id], [$this->hcm->id, $this->skirt->id, 2, $this->set->id],
    ]);

    ($this->reserve)('order:1', ($this->line)(2));
    expect(DB::table('stock_reservations')->count())->toBe(4)
        ->and(DB::table('stock_movements')->where('variant_id', $this->set->id)->count())->toBe(0);
});

it('mua set kèm món lẻ: set giữ trước ở kho đủ bộ, món lẻ lấy kho khác; thiếu thì báo đúng SKU và không giữ gì', function () {
    I::stock($this->hn, $this->top->id, 1);
    I::stock($this->hn, $this->skirt->id, 2);
    I::stock($this->hcm, $this->top->id, 1);

    ($this->reserve)('order:1', new ReservationLine($this->top->id, 1), ($this->line)(1));
    expect(($this->reserved)())->toBe([[$this->hn->id, $this->top->id, 1], [$this->hn->id, $this->skirt->id, 2], [$this->hcm->id, $this->top->id, 1]]);

    $this->reservations->release('order:1', 'test');
    try {
        ($this->reserve)('order:2', new ReservationLine($this->top->id, 1), ($this->line)(2));
        $this->fail('phải thiếu hàng');
    } catch (StockUnavailable $exception) {
        expect([$exception->variantId, $exception->requested, $exception->available])->toBe([$this->set->id, 2, 1]);
    }
    expect(($this->reserved)())->toBe([]);
});

it('nhả một phần chỉ động tới hàng của set, trọn bộ theo kho; xuất kho trừ tồn từng món', function () {
    foreach ([$this->hn, $this->hcm] as $location) {
        I::stock($location, $this->top->id, 5);
        I::stock($location, $this->skirt->id, 2);
    }
    ($this->reserve)('order:1', ($this->line)(2), new ReservationLine($this->top->id, 1));

    $this->reservations->releaseQuantities('order:1', [($this->line)(1)], 'bớt 1 set');
    $held = $this->reservations->reservedLines('order:1');
    expect(collect($held)->where('setVariantId', $this->set->id)->groupBy('locationId')->map(fn ($rows) => $rows->pluck('quantity', 'variantId')->all())->values()->all())->toBe([$this->recipe])
        ->and(collect($held)->whereNull('setVariantId')->pluck('quantity', 'variantId')->all())->toBe([$this->top->id => 1]);

    $this->reservations->commit('order:1');
    expect((int) DB::table('stock_levels')->where('variant_id', $this->top->id)->sum('on_hand'))->toBe(8)
        ->and((int) DB::table('stock_levels')->where('variant_id', $this->skirt->id)->sum('on_hand'))->toBe(2)
        ->and(($this->reserved)())->toBe([]);
});

it('đổi set này sang set khác dùng chung một món đã hết: vẫn đổi được; thiếu món khác thì giữ nguyên', function () {
    $m = [$this->top->id => 1, $this->bag->id => 1];
    $l = [$this->skirt->id => 1, $this->bag->id => 1];
    I::stock($this->hn, $this->top->id, 1);
    I::stock($this->hn, $this->bag->id, 1); // cái túi cuối cùng
    ($this->reserve)('order:1', new ReservationLine($this->set->id, 1, $m));
    $swap = fn () => $this->reservations->swapQuantities('order:1', [new ReservationLine($this->set->id, 1, $m)], [new ReservationLine($this->setL->id, 1, $l)], 'đổi size');

    expect($swap)->toThrow(StockUnavailable::class)
        ->and(($this->reserved)())->toBe([[$this->hn->id, $this->top->id, 1], [$this->hn->id, $this->bag->id, 1]]);

    I::stock($this->hn, $this->skirt->id, 1);
    $swap();
    expect(($this->reserved)())->toBe([[$this->hn->id, $this->skirt->id, 1], [$this->hn->id, $this->bag->id, 1]]);
});

it('món không theo dõi tồn trong set được bù tồn', function () {
    Product::query()->whereKey($this->skirt->product_id)->update(['track_inventory' => false]);
    I::stock($this->hn, $this->top->id, 1);

    ($this->reserve)('order:1', ($this->line)(1));

    expect(($this->reserved)())->toBe([[$this->hn->id, $this->top->id, 1], [$this->hn->id, $this->skirt->id, 2]])
        ->and((int) DB::table('stock_levels')->where('variant_id', $this->skirt->id)->sum('on_hand'))->toBe(2);
});

it('tồn của món đổi → cờ còn hàng của sản phẩm set đổi theo', function () {
    $inStock = fn (): bool => (bool) DB::table('product_listing')->where('product_id', $this->set->product_id)->value('in_stock');
    I::stock($this->hn, $this->top->id, 1);
    expect($inStock())->toBeFalse();

    T::seed(fn () => app(StockAdjustmentService::class)->adjust($this->hn, $this->skirt->id, 2, 'nhập hàng'));
    expect($inStock())->toBeTrue();
});
