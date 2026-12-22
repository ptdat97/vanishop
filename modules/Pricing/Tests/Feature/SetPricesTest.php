<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Application\Products\VariantComponentEditor;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Pricing\Application\BulkBasePrice;
use Modules\Pricing\Application\PriceListService;
use Modules\Pricing\Application\VariantPriceFields;
use Modules\Pricing\Events\PriceChanged;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/PricingTestHelpers.php';

/*
| Giá tự tính của set (ADR-059, đợt 3): tổng giá niêm yết các món trừ phần trăm giảm.
*/
beforeEach(function () {
    $brand = Brand::factory()->create();
    [$this->top] = P::variants(T::product($brand->id), ['M']);
    [$this->skirt] = P::variants(T::product($brand->id), ['M']);
    $this->setProduct = T::product($brand->id);
    [$this->set] = P::variants($this->setProduct, ['M']);
    $this->base = P::priceList(['code' => 'base'], [$this->top->id => [299_000], $this->skirt->id => [250_000]]);

    $this->compose = fn (?int $discount) => T::seed(fn () => app(VariantComponentEditor::class)->replace($this->set->id, [$this->top->id => 1, $this->skirt->id => 2], $discount));
    $this->setPrice = fn (Variant $variant, ?int $amount, ?int $compare = null) => T::seed(fn () => app(PriceListService::class)
        ->setPrices($this->base, [['variant_id' => $variant->id, 'amount' => $amount, 'compare_at_amount' => $compare]]));
    $this->price = function (): ?array {
        $row = DB::table('prices')->where('price_list_id', $this->base->id)->where('variant_id', $this->set->id)->first();

        return $row === null ? null : [(int) $row->amount, $row->compare_at_amount === null ? null : (int) $row->compare_at_amount];
    };
});

it('tính giá khi lưu món, làm tròn nghìn, giá gạch là tổng giá mua lẻ; tự cập nhật khi giá món đổi', function () {
    ($this->compose)(15); // 799.000 × 85% = 679.150
    expect(($this->price)())->toBe([679_000, 799_000]);

    ($this->setPrice)($this->top, 399_000); // 899.000 × 85% = 764.150
    expect(($this->price)())->toBe([764_000, 899_000]);

    ($this->compose)(0);
    expect(($this->price)())->toBe([899_000, null]);

    // Ba lần đổi giá set, không ghi thừa lần nào dù sự kiện giá phát lại cho chính set.
    expect(DB::table('price_history')->where('variant_id', $this->set->id)->count())->toBe(3);
});

it('set nhập giá tay không bị đổi; bỏ tự tính thì giữ giá đang có', function () {
    ($this->compose)(10);
    ($this->compose)(null);
    ($this->setPrice)($this->set, 500_000);
    ($this->setPrice)($this->top, 100_000);

    expect(($this->price)())->toBe([500_000, null]);
});

it('món chưa có giá: giữ giá đang có, có giá lại thì tính tiếp', function () {
    ($this->compose)(10);
    $before = ($this->price)();
    ($this->setPrice)($this->top, null);
    expect(($this->price)())->toBe($before);

    ($this->setPrice)($this->top, 500_000);
    expect(($this->price)())->toBe([900_000, 1_000_000]);
});

it('giá của bảng giá khác đổi thì giá set không đổi', function () {
    ($this->compose)(10);
    $before = ($this->price)();
    $sale = P::priceList(['type' => 'sale', 'priority' => 5], []);
    T::seed(fn () => app(PriceListService::class)->setPrices($sale, [['variant_id' => $this->top->id, 'amount' => 1_000, 'compare_at_amount' => null]]));

    expect(($this->price)())->toBe($before);
});

it('sửa tay giá set đang tự tính: báo lỗi ở ô, gửi lại giá cũ thì không; đổi giá hàng loạt bỏ qua set', function () {
    ($this->compose)(10);
    [$amount, $compare] = ($this->price)();
    $fields = app(VariantPriceFields::class);

    T::seed(function () use ($fields, $amount, $compare): void {
        expect($fields->save($this->setProduct->id, [$this->set->id => ['price' => $amount, 'compare_at' => $compare]]))->toBe([])
            ->and($fields->save($this->setProduct->id, [$this->set->id => ['price' => 1_000]]))->toBe([$this->set->id => __('pricing::messages.set_price_automatic')])
            ->and(app(BulkBasePrice::class)->apply([$this->setProduct->id], 'percent_down', 50, true))->toBe(['products' => 1, 'variants' => 0, 'skipped' => 1]);
    });
    expect(($this->price)())->toBe([$amount, $compare]);
});

it('mất sự kiện đổi giá món: lệnh đồng bộ hằng đêm tính lại giá set; chạy lại không ghi thêm', function () {
    ($this->compose)(10);
    Event::forget(PriceChanged::class);
    ($this->setPrice)($this->top, 500_000);
    expect(($this->price)())->toBe([719_000, 799_000]);

    $this->artisan('vani:pricing:sync-list-prices')->expectsOutputToContain('sửa giá 1 set')->assertSuccessful();
    expect(($this->price)())->toBe([900_000, 1_000_000]);
    $this->artisan('vani:pricing:sync-list-prices')->expectsOutputToContain('sửa giá 0 set')->assertSuccessful();
});
