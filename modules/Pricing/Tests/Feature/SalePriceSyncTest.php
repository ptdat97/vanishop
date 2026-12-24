<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Pricing\Contracts\Data\PriceQuotaRule;
use Modules\Pricing\Contracts\Data\QuotaLine;
use Modules\Pricing\Contracts\PriceQuotas;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Support\StoreClock;

require_once __DIR__.'/../../../Catalog/Tests/Feature/CatalogTestHelpers.php';
require_once __DIR__.'/PricingTestHelpers.php';

/*
| Giá bán thấp nhất (`product_listing_prices.sale_price_min`): giá khách vãng lai thấy lúc này — gồm sale/chiến dịch đang chạy,
| còn suất; chỉ SKU đang bán. Cập nhật khi giá đổi, tại mốc lịch bảng giá và khi suất hết/mở lại.
*/

beforeEach(function () {
    $this->product = T::product(null, ['product_code' => 'DAM01']);
    [$this->small, $this->large] = P::variants($this->product, ['S', 'L']);
    P::priceList(['code' => 'base'], [$this->small->id => [500_000], $this->large->id => [450_000]]);
    $this->salePrice = fn (): ?int => DB::table('product_listing_prices')->where('product_id', $this->product->id)->where('currency_code', 'VND')->value('sale_price_min');
});

it('lấy giá thấp nhất khách thấy, gồm bảng giá sale đang chạy, chỉ SKU đang bán', function () {
    expect(($this->salePrice)())->toBe(450_000);

    P::priceList(['code' => 'sale', 'type' => 'sale', 'priority' => 10], [$this->small->id => [300_000]]);
    expect(($this->salePrice)())->toBe(300_000)
        ->and(DB::table('product_listing')->where('product_id', $this->product->id)->value('list_price_min'))->toBe(450_000);

    T::seed(fn () => $this->small->update(['status' => 'inactive']));
    expect(($this->salePrice)())->toBe(450_000);
});

it('tính lại tại mốc lịch bảng giá: sale hết hạn thì về giá thường', function () {
    P::priceList(['code' => 'sale', 'type' => 'sale', 'priority' => 10, 'ends_at' => now()->addHour()], [$this->small->id => [300_000], $this->large->id => [300_000]]);
    $this->artisan('vani:pricing:sync-sale-prices')->assertSuccessful();
    expect(($this->salePrice)())->toBe(300_000);

    $this->travel(2)->hours();
    $this->artisan('vani:pricing:sync-sale-prices')->assertSuccessful();

    expect(($this->salePrice)())->toBe(450_000);
});

it('suất giá hết thì giá bán về giá thường; huỷ đơn mở lại suất thì giá sale trở lại', function () {
    P::priceList(['code' => 'sale', 'type' => 'sale', 'priority' => 10], [$this->large->id => [200_000]]);
    $quotas = app(PriceQuotas::class);
    T::seed(fn () => $quotas->define((int) DB::table('price_lists')->where('code', 'sale')->value('id'), [new PriceQuotaRule(PriceQuotaRule::SCOPE_LIST, 0, 2)]));
    expect(($this->salePrice)())->toBe(200_000);

    $line = new QuotaLine($this->large->id, $this->product->id, 2, 'sale');
    DB::transaction(fn () => $quotas->consume(101, null, [$line]));
    expect(($this->salePrice)())->toBe(450_000);

    $quotas->revert(101);
    expect(($this->salePrice)())->toBe(200_000);
});

it('qua mốc lịch chỉ tính lại sản phẩm có giá trong bảng giá vừa qua mốc', function () {
    $other = T::product(null, ['product_code' => 'AO01']);
    [$otherVariant] = P::variants($other, ['M']);
    P::priceList(['code' => 'base-ao'], [$otherVariant->id => [200_000]]);
    P::priceList(['code' => 'sale', 'type' => 'sale', 'priority' => 10, 'ends_at' => now()->addHour()], [$this->small->id => [300_000]]);
    $this->artisan('vani:pricing:sync-sale-prices')->assertSuccessful();
    // Lệch cố ý ở sản phẩm không thuộc bảng giá qua mốc: lệnh không được chạm tới (lệnh hằng ngày mới sửa lệch).
    DB::table('product_listing_prices')->updateOrInsert(['product_id' => $other->id, 'currency_code' => 'VND'], ['sale_price_min' => 1]);

    $this->travel(2)->hours();
    $this->artisan('vani:pricing:sync-sale-prices')->assertSuccessful()->expectsOutputToContain('1 bảng giá');

    expect(($this->salePrice)())->toBe(450_000)
        ->and(DB::table('product_listing_prices')->where('product_id', $other->id)->value('sale_price_min'))->toBe(1);
});

it('bảng giá theo lịch tuần: tính lại khi khung giờ mở và đóng', function () {
    $this->travelTo(Carbon::parse('2026-12-14 09:30', StoreClock::zone()));
    $sale = P::priceList(['code' => 'gio-vang', 'type' => 'sale', 'priority' => 10], [$this->small->id => [200_000], $this->large->id => [200_000]]);
    T::seed(fn () => $sale->update(['recurrence' => [['days' => [1, 2, 3, 4, 5, 6, 7], 'from' => '10:00', 'to' => '12:00']]]));
    $this->artisan('vani:pricing:sync-sale-prices')->assertSuccessful();
    expect(($this->salePrice)())->toBe(450_000);

    $this->travelTo(Carbon::parse('2026-12-14 10:01', StoreClock::zone()));
    $this->artisan('vani:pricing:sync-sale-prices')->assertSuccessful();
    expect(($this->salePrice)())->toBe(200_000);

    $this->travelTo(Carbon::parse('2026-12-14 12:01', StoreClock::zone()));
    $this->artisan('vani:pricing:sync-sale-prices')->assertSuccessful();
    expect(($this->salePrice)())->toBe(450_000);
});
