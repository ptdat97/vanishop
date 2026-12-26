<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Contracts\Data\ReportPeriod;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Facades\Hook;
use Modules\Inventory\Application\StockAdjustmentService;
use Modules\Inventory\Contracts\BackorderPolicy;
use Modules\Inventory\Contracts\Data\BackorderAllowance;
use Modules\Inventory\Contracts\Data\ReservationLine;
use Modules\Inventory\Contracts\Data\ReservationRequest;
use Modules\Inventory\Contracts\IncomingStock;
use Modules\Inventory\Contracts\InventoryReservation;
use Modules\Inventory\Domain\ReductionCause;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Plugin\Reports\Infrastructure\Reports\ReorderSuggestionsReport;
use Plugin\Reports\Infrastructure\Reports\SlowMoversReport;
use Plugin\Reports\Infrastructure\Reports\StockLossReport;
use Plugin\Reports\Infrastructure\Reports\StockUnitSalesReport;
use Plugin\Reports\ReportsServiceProvider;

require_once __DIR__.'/../../../../../modules/Inventory/Tests/Feature/InventoryTestHelpers.php';
require_once __DIR__.'/../../../../../modules/Pricing/Tests/Feature/PricingTestHelpers.php';

final class ReorderBackorderPolicy implements BackorderPolicy
{
    /** @var array<int, int> */
    public static array $limits = [];

    public function allowances(array $variantIds): array
    {
        return array_map(fn (int $limit): BackorderAllowance => new BackorderAllowance($limit), self::$limits);
    }
}

/*
| Gợi ý nhập lại và hàng bán chậm (reference-parity L41): tốc độ bán = số bán trong kỳ / số ngày của kỳ.
*/

beforeEach(function () {
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function (): void {
        app(PluginManager::class)->install(ReportsServiceProvider::ID);
        app(PluginManager::class)->enable(ReportsServiceProvider::ID);
    });
    app()->register(ReportsServiceProvider::class);
    $location = I::location(['code' => 'K1']);
    [$this->a, $this->b, $this->c, $this->d] = array_map(fn (string $code) => P::variants(T::product(null, ['product_code' => $code]), ['M'])[0], ['SP-A', 'SP-B', 'SP-C', 'SP-D']);
    foreach ([[$this->a, 3], [$this->b, 50], [$this->c, 7], [$this->d, 30]] as [$variant, $stock]) {
        I::stock($location, $variant->id, $stock);
    }
    app(IncomingStock::class)->set($this->a->id, 2, null, 'test');
    foreach ([[$this->a, 10], [$this->b, 2], [$this->d, 10]] as [$variant, $quantity]) {
        $orderId = DB::table('orders')->insertGetId(['public_id' => strtoupper(Str::ulid()), 'number' => 'SR'.$variant->id, 'source' => 'web', 'currency_code' => 'VND',
            'order_status' => 'completed', 'payment_status' => 'cod_collected', 'fulfillment_status' => 'delivered', 'payment_method' => 'cod',
            'subtotal_amount' => 0, 'discount_amount' => 0, 'shipping_amount' => 0, 'tax_amount' => 0, 'total_amount' => 0,
            'customer_snapshot' => '{}', 'shipping_address' => '{}', 'shipping_method' => '{}', 'reservation_key' => 'sr'.$variant->id,
            'placed_at' => '2026-10-05 03:00:00', 'created_at' => '2026-10-05 03:00:00', 'updated_at' => '2026-10-05 03:00:00']);
        DB::table('order_lines')->insert(['order_id' => $orderId, 'variant_id' => $variant->id, 'sku' => $variant->sku, 'product_name' => 'Áo', 'quantity' => $quantity,
            'unit_amount' => 100, 'subtotal_amount' => 100, 'discount_amount' => 0, 'total_amount' => 100, 'tax_rate_bp' => 0, 'tax_amount' => 0,
            'created_at' => '2026-10-05 03:00:00', 'updated_at' => '2026-10-05 03:00:00']);
    }
    $zone = new DateTimeZone('Asia/Ho_Chi_Minh');
    $this->period = new ReportPeriod(new DateTimeImmutable('2026-10-01', $zone), new DateTimeImmutable('2026-10-11', $zone), 'Asia/Ho_Chi_Minh'); // 10 ngày
});

it('gợi ý nhập lại: đủ bán thêm một kỳ — trừ tồn bán được và hàng đang về', function () {
    $result = app(ReorderSuggestionsReport::class)->run($this->period);

    expect($result->table->rows)->toHaveCount(1)
        ->and($result->table->rows[0])->toMatchArray(['sku' => $this->a->sku, 'sold' => 10, 'per_day' => 1.0, 'sellable' => 3, 'incoming' => 2, 'suggested' => 5])
        ->and($result->summary[1]->value)->toBe(5);
});

it('gợi ý nhập lại khi mở đặt trước hàng đang về: hàng đang về chỉ trừ một lần; đơn chờ hàng được tính', function () {
    app(Extensions::class)->tag([ReorderBackorderPolicy::class], BackorderPolicy::TAG);
    $row = function (int $limit): array {
        ReorderBackorderPolicy::$limits = [$this->a->id => $limit];

        return app(ReorderSuggestionsReport::class)->run($this->period)->table->rows[0];
    };
    // Bán 10, tồn 3, đang về 2: vẫn thiếu 5 dù mở bán trước cả 2.
    expect($row(2))->toMatchArray(['sku' => $this->a->sku, 'sellable' => 3, 'incoming' => 2, 'suggested' => 5]);

    // Đã nhận 4 đơn (3 lấy hàng có sẵn, 1 chờ hàng về): thiếu 9.
    app(InventoryReservation::class)->reserve(new ReservationRequest('order:cho-hang', [new ReservationLine($this->a->id, 4)]));
    expect($row(2))->toMatchArray(['sellable' => -1, 'incoming' => 2, 'suggested' => 9]);
});

it('hàng bán chậm: không bán được xếp đầu, rồi số ngày đủ bán; SKU bán đủ nhanh không có mặt', function () {
    $rows = app(SlowMoversReport::class)->run($this->period)->table->rows;

    expect(array_column($rows, 'sku'))->toBe([$this->c->sku, $this->b->sku])
        ->and($rows[0]['cover'])->toBe('Không bán được')
        ->and($rows[1])->toMatchArray(['sellable' => 50, 'sold' => 2, 'cover' => '250']);
});

it('hàng bán trong set tính cho món: báo cáo bán theo món, gợi ý nhập lại và hàng bán chậm', function () {
    // Đơn của B thành 2 set, mỗi set 20 C; SKU B là SKU set.
    $line = DB::table('order_lines')->where('variant_id', $this->b->id)->value('id');
    DB::table('order_line_components')->insert(['order_line_id' => $line, 'variant_id' => $this->c->id, 'product_id' => $this->c->product_id, 'sku' => $this->c->sku, 'product_name' => 'Váy', 'quantity' => 20, 'list_amount' => 100]);

    $sales = app(StockUnitSalesReport::class)->run($this->period);
    $reorder = app(ReorderSuggestionsReport::class)->run($this->period)->table->rows;

    expect($sales->table->rows[0])->toMatchArray(['sku' => $this->c->sku, 'single' => 0, 'in_sets' => 40, 'total' => 40, 'revenue' => 100])
        ->and(array_column($sales->table->rows, 'sku'))->not->toContain($this->b->sku)
        ->and(array_map(fn (mixed $metric) => $metric->value, $sales->summary))->toBe([60, 40, 3])
        ->and($reorder[0])->toMatchArray(['sku' => $this->c->sku, 'sold' => 40, 'sellable' => 7, 'suggested' => 33])
        ->and(array_column(app(SlowMoversReport::class)->run($this->period)->table->rows, 'sku'))->not->toContain($this->c->sku);
});

it('hao hụt: theo SKU và loại lý do trong kỳ, có giá trị khi có giá vốn; bán hàng và nhập kho không tính', function () {
    $this->travelTo('2026-10-05 03:00:00');
    $location = Location::query()->sole();
    $stock = app(StockAdjustmentService::class);
    T::seed(function () use ($stock, $location): void {
        $stock->adjust($location, $this->b->id, -4, '', ReductionCause::Lost);
        $stock->adjust($location, $this->b->id, -1, '', ReductionCause::Damaged);
        $stock->adjust($location, $this->b->id, 9, 'Nhập thêm');
        $stock->adjust($location, $this->d->id, -2, '', ReductionCause::Sample);
        $stock->count($location, $this->c->id, 6, 'Đếm lại');
    });

    $result = app(StockLossReport::class)->run($this->period);
    expect($result->table->rows)->toHaveCount(3)
        ->and($result->table->rows[0])->toMatchArray(['sku' => $this->b->sku, 'damaged' => 1, 'lost' => 4, 'sample' => 0, 'count' => 0, 'total' => 5])->not->toHaveKey('value')
        ->and($result->summary[0]->value)->toBe(8);

    Hook::onFilter('vani.pricing.unit_costs', fn (array $costs): array => $costs + [$this->d->id => 90_000, $this->b->id => 10_000]);
    $result = app(StockLossReport::class)->run($this->period);
    expect(array_column($result->table->rows, 'value', 'sku'))->toBe([$this->d->sku => 180_000, $this->b->sku => 50_000, $this->c->sku => null])
        ->and($result->summary[1]->value)->toBe(230_000)->and($result->summary[1]->hint)->toContain('1 SKU');
});
