<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Contracts\Extensions;
use Modules\Inventory\Contracts\AvailabilityReader;
use Modules\Inventory\Contracts\Data\ReservationLine;
use Modules\Inventory\Contracts\Data\ReservationRequest;
use Modules\Inventory\Contracts\InventoryReservation;
use Modules\Inventory\Contracts\InventoryStrategy;
use Modules\Inventory\Contracts\StockUnavailable;
use Modules\Inventory\Events\AvailabilityChanged;
use Modules\Inventory\Persistence\Models\StockMovement;
use Modules\Inventory\Persistence\Models\StockReservation;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Tests\Support\QueryLog;

require_once __DIR__.'/InventoryTestHelpers.php';

beforeEach(function () {
    $this->brand = Brand::factory()->create();
    [$this->s, $this->m] = P::variants(T::product($this->brand->id));
    $this->hn = I::location(['code' => 'WH-HN', 'priority' => 10]);
    $this->hcm = I::location(['code' => 'WH-HCM', 'priority' => 5]);
    app(CurrentContext::class)->set(new ContextScope(Actor::guest()));

    $this->reservations = app(InventoryReservation::class);
    $this->request = fn (string $key, array $lines, ?int $ttl = null) => new ReservationRequest($key,
        array_map(fn (array $line) => new ReservationLine($line[0], $line[1]), $lines), $ttl);
    $this->level = fn (mixed $location, mixed $variant) => DB::table('stock_levels')->where('location_id', $location->id)->where('variant_id', $variant->id)->first();
});

it('giữ hàng ở location ưu tiên cao nhất, ghi sổ biến động', function () {
    I::stock($this->hn, $this->s->id, 5);
    I::stock($this->hcm, $this->s->id, 5);

    $lines = $this->reservations->reserve(($this->request)('order:1', [[$this->s->id, 2]]));

    expect($lines)->toHaveCount(1)
        ->and($lines[0]->locationId)->toBe($this->hn->id)
        ->and(($this->level)($this->hn, $this->s)->reserved)->toBe(2)
        ->and(StockMovement::query()->where('reference', 'order:1')->where('type', 'reserve')->value('reserved_after'))->toBe(2);
});

it('tách sang location kế tiếp khi location đầu không đủ', function () {
    I::stock($this->hn, $this->s->id, 2);
    I::stock($this->hcm, $this->s->id, 5);

    $lines = $this->reservations->reserve(($this->request)('order:1', [[$this->s->id, 4]]));

    expect(collect($lines)->pluck('quantity', 'locationId')->all())->toBe([$this->hn->id => 2, $this->hcm->id => 2]);
});

it('tồn an toàn không được bán; thiếu hàng thì không giữ dòng nào (rollback toàn bộ)', function () {
    I::stock($this->hn, $this->s->id, 10);
    I::stock($this->hn, $this->m->id, 3, safetyStock: 2);

    expect(fn () => $this->reservations->reserve(($this->request)('order:1', [[$this->s->id, 1], [$this->m->id, 2]])))
        ->toThrow(StockUnavailable::class);

    expect(DB::table('stock_levels')->sum('reserved'))->toBe(0)
        ->and(StockReservation::query()->count())->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('không dùng location đã tắt hoặc không giao online', function () {
    $disabled = I::location(['code' => 'WH-DIS', 'status' => 'inactive']);
    $noOnline = I::location(['code' => 'ST-01', 'ships_online_orders' => false]);
    foreach ([$disabled, $noOnline] as $location) {
        I::stock($location, $this->s->id, 50);
    }

    expect(fn () => $this->reservations->reserve(($this->request)('order:1', [[$this->s->id, 1]])))->toThrow(StockUnavailable::class);
    expect(app(AvailabilityReader::class)->forVariants([$this->s->id]))->toBe([$this->s->id => 0]);
});

it('biến thể ngừng bán không giữ được', function () {
    I::stock($this->hn, $this->s->id, 5);
    T::seed(fn () => $this->s->update(['status' => 'inactive']));

    $this->reservations->reserve(($this->request)('order:1', [[$this->s->id, 1]]));
})->throws(StockUnavailable::class);

it('idempotent theo key: gọi lại không giữ thêm', function () {
    I::stock($this->hn, $this->s->id, 5);

    $this->reservations->reserve(($this->request)('order:1', [[$this->s->id, 2]]));
    $again = $this->reservations->reserve(($this->request)('order:1', [[$this->s->id, 2]]));

    expect($again)->toHaveCount(1)->and(($this->level)($this->hn, $this->s)->reserved)->toBe(2);
});

it('release trả hàng về; release/commit lần hai không có tác dụng', function () {
    I::stock($this->hn, $this->s->id, 5);
    $this->reservations->reserve(($this->request)('order:1', [[$this->s->id, 2]]));

    $this->reservations->release('order:1', 'cancelled');
    $this->reservations->release('order:1', 'cancelled');
    $this->reservations->commit('order:1');

    expect(($this->level)($this->hn, $this->s))->reserved->toBe(0)->on_hand->toBe(5)
        ->and(StockReservation::query()->value('status')->value)->toBe('released');
});

it('commit trừ on_hand nếu VaniShop quản lý tồn; nguồn ngoài thì chỉ bỏ giữ', function () {
    $erp = I::location(['code' => 'WH-ERP', 'priority' => 99, 'stock_authority' => 'erp-main']);
    I::stock($erp, $this->s->id, 1);
    I::stock($this->hn, $this->s->id, 5);

    $this->reservations->reserve(($this->request)('order:1', [[$this->s->id, 3]]));
    $this->reservations->commit('order:1');

    expect(($this->level)($erp, $this->s))->on_hand->toBe(1)->reserved->toBe(0)
        ->and(($this->level)($this->hn, $this->s))->on_hand->toBe(3)->reserved->toBe(0);
});

it('lệnh release-expired giải phóng reservation quá hạn', function () {
    I::stock($this->hn, $this->s->id, 5);
    $this->reservations->reserve(($this->request)('checkout:a', [[$this->s->id, 2]], ttl: 60));
    $this->reservations->reserve(($this->request)('checkout:b', [[$this->s->id, 1]], ttl: 3600));

    $this->travel(5)->minutes();
    $this->artisan('vani:inventory:release-expired')->assertSuccessful();

    expect(StockReservation::query()->pluck('status', 'reservation_key')->map->value->all())->toBe(['checkout:a' => 'released', 'checkout:b' => 'active'])
        ->and(($this->level)($this->hn, $this->s)->reserved)->toBe(1);
});

it('không nhả reservation đã được giữ lại sau khi hết hạn', function () {
    I::stock($this->hn, $this->s->id, 5);
    $this->reservations->reserve(($this->request)('order:retained', [[$this->s->id, 2]], ttl: 60));
    $this->travel(5)->minutes();
    $this->reservations->retain('order:retained');

    $this->reservations->releaseExpired('order:retained');

    expect(StockReservation::query()->where('reservation_key', 'order:retained')->value('status')->value)->toBe('active')
        ->and(StockReservation::query()->where('reservation_key', 'order:retained')->value('expires_at'))->toBeNull()
        ->and(($this->level)($this->hn, $this->s)->reserved)->toBe(2);
});

it('ATS cộng các location giao online, trừ giữ hàng và tồn an toàn; strategy chỉ được giảm', function () {
    I::stock($this->hn, $this->s->id, 5, safetyStock: 1);
    I::stock($this->hcm, $this->s->id, 3);
    $this->reservations->reserve(($this->request)('order:1', [[$this->s->id, 2]]));

    expect(app(AvailabilityReader::class)->forVariants([$this->s->id, $this->m->id]))
        ->toBe([$this->s->id => 5, $this->m->id => 0]);

    $greedy = new class implements InventoryStrategy
    {
        public function code(): string
        {
            return 'greedy';
        }

        public function adjust(array $standardAts): array
        {
            return array_map(fn () => 999, $standardAts);
        }
    };
    $this->app->instance('greedy-strategy', $greedy);
    $this->app->make(Extensions::class)->tag(['greedy-strategy'], InventoryStrategy::TAG);
    app(Settings::class)->set('core', 'inventory.strategy', 'greedy');

    expect(app(AvailabilityReader::class)->forVariants([$this->s->id]))->toBe([$this->s->id => 5]);
});

it('phát AvailabilityChanged sau commit transaction', function () {
    Event::fake([AvailabilityChanged::class]);
    I::stock($this->hn, $this->s->id, 5);

    $this->reservations->reserve(($this->request)('order:1', [[$this->s->id, 1]]));

    Event::assertDispatched(AvailabilityChanged::class, fn (mixed $event) => $event->variantIds === [$this->s->id]);
});

it('nhả một phần hàng giữ cũng phát AvailabilityChanged; không có gì để nhả thì không phát (L119)', function () {
    I::stock($this->hn, $this->s->id, 5);
    $this->reservations->reserve(($this->request)('order:1', [[$this->s->id, 3]]));
    Event::fake([AvailabilityChanged::class]);

    $this->reservations->releaseQuantities('order:1', [new ReservationLine($this->s->id, 1)], 'line_cancelled');
    Event::assertDispatchedTimes(AvailabilityChanged::class, 1);
    Event::assertDispatched(AvailabilityChanged::class, fn (mixed $event) => $event->variantIds === [$this->s->id]);

    $this->reservations->releaseQuantities('order:khac', [new ReservationLine($this->s->id, 1)], 'line_cancelled');
    Event::assertDispatchedTimes(AvailabilityChanged::class, 1);
});

it('phạm vi chỉ đọc: mỗi SKU tra tồn một lần; ngoài phạm vi luôn đọc mới', function () {
    I::stock($this->hn, $this->s->id, 5);
    I::stock($this->hn, $this->m->id, 3);
    $reader = app(AvailabilityReader::class);
    $stockReads = function (Closure $run): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $run();

        return count(array_filter(QueryLog::queries(), fn (string $sql): bool => str_contains($sql, 'from "stock_levels"')));
    };

    expect($stockReads(fn () => $reader->readOnly(function () use ($reader): void {
        expect($reader->forVariants([$this->s->id]))->toBe([$this->s->id => 5])
            ->and($reader->forVariants([$this->m->id, $this->s->id]))->toBe([$this->s->id => 5, $this->m->id => 3])
            ->and($reader->forVariants([$this->s->id]))->toBe([$this->s->id => 5]);
    })))->toBe(2); // lần 2 chỉ tra SKU m, lần 3 không tra

    I::stock($this->hn, $this->s->id, 1);
    expect($reader->forVariants([$this->s->id]))->toBe([$this->s->id => 1]); // phạm vi đã đóng → đọc mới
});

it('xuất kho một phần theo kho: trừ đúng số của kiện, phần còn lại vẫn giữ và chỉ nhả phần đó', function () {
    I::stock($this->hn, $this->s->id, 5);
    $this->reservations->reserve(($this->request)('order:1', [[$this->s->id, 3]]));

    $this->reservations->commitQuantities('order:1', $this->hcm->id, [new ReservationLine($this->s->id, 1)]); // kho khác: không làm gì
    $this->reservations->commitQuantities('order:1', $this->hn->id, [new ReservationLine($this->s->id, 2)]);
    expect(($this->level)($this->hn, $this->s))->on_hand->toBe(3)->reserved->toBe(1)
        ->and(StockReservation::query()->orderBy('status')->pluck('quantity', 'status')->all())->toBe(['active' => 1, 'committed' => 2]);

    $this->reservations->release('order:1', 'huỷ');
    expect(($this->level)($this->hn, $this->s))->on_hand->toBe(3)->reserved->toBe(0);
});
