<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Inventory\Contracts\IncomingStock;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Tests\Support\KeepsReferenceData;

/*
| Nhập kho cùng SKU ở nhiều kho cùng lúc → mỗi lần trừ số đang về một lượng. `IncomingStock::reduce` trừ nguyên tử: không
| lần trừ nào bị ghi đè (đọc rồi `set` lại thì mất lần trừ, hạn mức đặt trước cao hơn thực tế).
*/

uses(DatabaseTruncation::class, KeepsReferenceData::class)->group('concurrency');

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Concurrency test cần MySQL (SQLite in-memory không chia sẻ giữa tiến trình).');
    }
});

/**
 * Tác vụ tạo ngoài test (closure không gắn scope class test của Pest → tiến trình con unserialize được).
 *
 * @return list<Closure>
 */
function incomingStockReduceTasks(int $variantId, int $count, int $quantity): array
{
    $task = static function () use ($variantId, $quantity): string {
        try {
            app(IncomingStock::class)->reduce($variantId, $quantity);

            return 'ok';
        } catch (Throwable $error) {
            return 'error: '.$error::class;
        }
    };

    return array_fill(0, $count, $task);
}

it('nhiều lần trừ hàng đang về đồng thời: tổng đã trừ đúng bằng tổng hàng về, không mất lần nào', function () {
    [$variant] = P::variants(T::product(Brand::factory()->create()->id));
    app(IncomingStock::class)->set($variant->id, 100, '2026-12-31', 'staff');

    $results = Concurrency::driver('process')->run(incomingStockReduceTasks($variant->id, 8, 5));

    expect(array_unique($results))->toBe(['ok'])
        ->and((int) DB::table('incoming_stock')->where('variant_id', $variant->id)->value('quantity'))->toBe(60);
});

it('trừ quá số đang về khi đồng thời → dòng bị xoá, không còn số âm', function () {
    [$variant] = P::variants(T::product(Brand::factory()->create()->id));
    app(IncomingStock::class)->set($variant->id, 10, null, 'staff');

    $results = Concurrency::driver('process')->run(incomingStockReduceTasks($variant->id, 4, 6));

    expect(array_unique($results))->toBe(['ok'])
        ->and(DB::table('incoming_stock')->where('variant_id', $variant->id)->exists())->toBeFalse();
});
