<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Inventory\Application\StockAdjustmentService;
use Modules\Inventory\Contracts\Data\ReservationLine;
use Modules\Inventory\Contracts\Data\ReservationRequest;
use Modules\Inventory\Contracts\InventoryReservation;
use Modules\Inventory\Contracts\StockUnavailable;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Tests\Support\KeepsReferenceData;

/*
| Rule R14: giữ hàng phải atomic. Chạy thật nhiều tiến trình PHP song song trên MySQL (không dùng transaction
| của test để các tiến trình con thấy dữ liệu). Chạy: DB_CONNECTION=mysql DB_DATABASE=vanishop_testing vendor/bin/pest --group=concurrency
*/

require_once __DIR__.'/../../modules/Inventory/Tests/Feature/InventoryTestHelpers.php';

uses(DatabaseTruncation::class, KeepsReferenceData::class)->group('concurrency');

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Concurrency test cần MySQL (SQLite in-memory không chia sẻ giữa tiến trình).');
    }

    $this->brand = Brand::factory()->create();
    [$this->a, $this->b] = P::variants(T::product($this->brand->id));
    $this->location = I::location(['code' => 'WH-HN']);
});

/**
 * Tạo các tác vụ giữ hàng chạy ở tiến trình riêng. Mỗi tác vụ trả "ok" hoặc "unavailable".
 *
 * @param  list<list<array{0: int, 1: int}>>  $orders  mỗi đơn là danh sách [variant_id, qty]
 * @return list<Closure>
 */
function reservationTasks(array $orders): array
{
    $tasks = [];

    foreach ($orders as $index => $lines) {
        $tasks[] = function () use ($lines, $index): string {
            app(CurrentContext::class)->set(new ContextScope(Actor::guest()));

            $reservationLines = [];
            foreach ($lines as $line) {
                $reservationLines[] = new ReservationLine($line[0], $line[1]);
            }

            try {
                app(InventoryReservation::class)->reserve(new ReservationRequest("order:{$index}", $reservationLines));

                return 'ok';
            } catch (StockUnavailable) {
                return 'unavailable';
            }
        };
    }

    return $tasks;
}

it('không bán vượt tồn khi 12 tiến trình cùng mua SKU chỉ còn 5', function () {
    I::stock($this->location, $this->a->id, 5);

    $results = Concurrency::driver('process')->run(
        reservationTasks(array_fill(0, 12, [[$this->a->id, 1]])),
    );

    $counts = array_count_values($results);
    ksort($counts);

    expect($counts)->toBe(['ok' => 5, 'unavailable' => 7])
        ->and((int) DB::table('stock_levels')->where('variant_id', $this->a->id)->value('reserved'))->toBe(5)
        ->and((int) DB::table('stock_reservations')->where('status', 'active')->sum('quantity'))->toBe(5)
        ->and(DB::table('stock_movements')->where('type', 'reserve')->count())->toBe(5);
});

it('không deadlock khi các đơn giữ nhiều SKU theo thứ tự ngược nhau', function () {
    I::stock($this->location, $this->a->id, 50);
    I::stock($this->location, $this->b->id, 50);

    $orders = [];
    for ($i = 0; $i < 10; $i++) {
        $orders[] = $i % 2 === 0 ? [[$this->a->id, 1], [$this->b->id, 1]] : [[$this->b->id, 1], [$this->a->id, 1]];
    }

    $results = Concurrency::driver('process')->run(reservationTasks($orders));

    expect(array_count_values($results))->toBe(['ok' => 10])
        ->and((int) DB::table('stock_levels')->where('variant_id', $this->a->id)->value('reserved'))->toBe(10)
        ->and((int) DB::table('stock_levels')->where('variant_id', $this->b->id)->value('reserved'))->toBe(10);
});

it('nhiều tiến trình cùng điều chỉnh tồn một dòng đã có (nhập kho, kiểm kê, đồng bộ) → không deadlock, cộng đủ', function () {
    I::stock($this->location, $this->a->id, 10);
    $locationId = $this->location->id;
    $variantId = $this->a->id;

    $tasks = adjustmentTasks(12, $locationId, $variantId);

    expect(array_count_values(Concurrency::driver('process')->run($tasks)))->toBe(['ok' => 12])
        ->and((int) DB::table('stock_levels')->where('variant_id', $variantId)->value('on_hand'))->toBe(22)
        ->and((int) DB::table('stock_movements')->where('variant_id', $variantId)->where('type', 'adjust')->count())->toBe(12);
});

it('dòng tồn chưa có: nhiều tiến trình cùng tạo + điều chỉnh lần đầu → một dòng, cộng đủ', function () {
    $variantId = $this->b->id;
    DB::table('stock_levels')->where('variant_id', $variantId)->delete();

    expect(array_count_values(Concurrency::driver('process')->run(adjustmentTasks(12, $this->location->id, $variantId))))->toBe(['ok' => 12])
        ->and(DB::table('stock_levels')->where('variant_id', $variantId)->count())->toBe(1)
        ->and((int) DB::table('stock_levels')->where('variant_id', $variantId)->value('on_hand'))->toBe(12);
});

/**
 * Tác vụ cộng 1 vào tồn của một dòng đã có, mỗi tác vụ một tiến trình. Trả "ok" hoặc tên lỗi.
 *
 * @return list<Closure>
 */
function adjustmentTasks(int $count, int $locationId, int $variantId): array
{
    $tasks = [];
    for ($i = 0; $i < $count; $i++) {
        $tasks[] = static function () use ($locationId, $variantId): string {
            try {
                app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(StockAdjustmentService::class)->adjust(Location::query()->findOrFail($locationId), $variantId, 1, 'concurrency'));

                return 'ok';
            } catch (Throwable $exception) {
                return $exception::class;
            }
        };
    }

    return $tasks;
}

/**
 * Số deadlock InnoDB đã phát hiện (toàn server). Transaction tự thử lại (`attempts: 3`) nên deadlock không hiện thành lỗi
 * — đếm trực tiếp để thấy thứ tự khoá ngược nhau.
 */
function innodbDeadlocks(): int
{
    return (int) DB::table('information_schema.INNODB_METRICS')->where('name', 'lock_deadlocks')->value('count');
}

it('L98: nhả hàng (huỷ đơn, hết hạn, giao đi) cùng lúc đơn mới giữ cùng SKU → không deadlock, số giữ đúng', function () {
    I::stock($this->location, $this->a->id, 500);
    I::stock($this->location, $this->b->id, 500);
    $reservations = app(InventoryReservation::class);
    // Đơn cũ đang giữ hàng; khoá đơn mới lớn hơn mọi khoá hiện có (như `order:<id>` tăng dần) → chèn vào khoảng sau khoá cũ.
    for ($i = 100; $i < 130; $i++) {
        $reservations->reserve(new ReservationRequest("order:{$i}", [new ReservationLine($this->a->id, 1), new ReservationLine($this->b->id, 1)]));
    }
    $variants = [$this->a->id, $this->b->id];

    $tasks = releaseAndReserveTasks(30, $variants);

    $before = innodbDeadlocks();
    $results = Concurrency::driver('process')->run($tasks);

    expect(array_count_values($results))->toBe(['ok' => 60])
        ->and(innodbDeadlocks() - $before)->toBe(0)
        ->and((int) DB::table('stock_reservations')->where('status', 'active')->sum('quantity'))->toBe(60)
        ->and((int) DB::table('stock_levels')->where('variant_id', $this->a->id)->value('reserved'))->toBe(30)
        ->and((int) DB::table('stock_levels')->where('variant_id', $this->b->id)->value('reserved'))->toBe(30);
});

it('L41: đổi size trên đơn cũ (nhả A, giữ B trong một lần khoá) cùng lúc đơn mới giữ B, A → không deadlock, số giữ đúng', function () {
    I::stock($this->location, $this->a->id, 500);
    I::stock($this->location, $this->b->id, 500);
    for ($i = 100; $i < 130; $i++) {
        app(InventoryReservation::class)->reserve(new ReservationRequest("order:{$i}", [new ReservationLine($this->a->id, 1)]));
    }
    [$a, $b] = [$this->a->id, $this->b->id];

    $tasks = swapAndReserveTasks(30, $a, $b);

    $before = innodbDeadlocks();
    $results = Concurrency::driver('process')->run($tasks);

    expect(array_count_values($results))->toBe(['ok' => 60])
        ->and(innodbDeadlocks() - $before)->toBe(0)
        ->and((int) DB::table('stock_levels')->where('variant_id', $a)->value('reserved'))->toBe(30)
        ->and((int) DB::table('stock_levels')->where('variant_id', $b)->value('reserved'))->toBe(60)
        ->and(DB::table('stock_reservations')->where('status', 'active')->where('reservation_key', 'like', 'order:1%')->pluck('variant_id')->unique()->values()->all())->toBe([$b]);
});

it('set và món lẻ tranh nhau món cuối (ADR-059) → không vượt tồn, không deadlock, set luôn giữ trọn bộ', function () {
    [$set] = P::variants(T::product($this->brand->id), ['F']);
    I::stock($this->location, $this->a->id, 5);
    I::stock($this->location, $this->b->id, 20);
    [$setId, $a, $b] = [$set->id, $this->a->id, $this->b->id];

    $counts = array_count_values(Concurrency::driver('process')->run(setAndSingleTasks(14, $setId, $a, $b)));
    ksort($counts);

    $held = fn (int $variantId): int => (int) DB::table('stock_reservations')->where('set_variant_id', $setId)->where('variant_id', $variantId)->sum('quantity');
    expect($counts)->toBe(['ok' => 5, 'unavailable' => 9])
        ->and((int) DB::table('stock_levels')->where('variant_id', $a)->value('reserved'))->toBe(5)
        ->and($held($b))->toBe(2 * $held($a))
        ->and((int) DB::table('stock_levels')->where('variant_id', $b)->value('reserved'))->toBe($held($b));
});

/**
 * `$count` đơn xen kẽ: một set (1 A + 2 B, ADR-059) và một món A bán lẻ.
 *
 * @return list<Closure>
 */
function setAndSingleTasks(int $count, int $setId, int $a, int $b): array
{
    $tasks = [];
    for ($i = 0; $i < $count; $i++) {
        $tasks[] = static function () use ($i, $setId, $a, $b): string {
            DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            app(CurrentContext::class)->set(new ContextScope(Actor::guest()));
            $line = $i % 2 === 0 ? new ReservationLine($setId, 1, [$b => 2, $a => 1]) : new ReservationLine($a, 1);
            try {
                app(InventoryReservation::class)->reserve(new ReservationRequest("order:{$i}", [$line]));

                return 'ok';
            } catch (StockUnavailable) {
                return 'unavailable';
            }
        };
    }

    return $tasks;
}

/**
 * `$count` cặp tác vụ: đơn cũ `order:<100+i>` đổi A → B (`swapQuantities`) và đơn mới `order:<200+i>` giữ B, A — thứ tự
 * khoá ngược nhau, REPEATABLE READ như {@see releaseAndReserveTasks()}.
 *
 * @return list<Closure>
 */
function swapAndReserveTasks(int $count, int $a, int $b): array
{
    $tasks = [];
    for ($i = 0; $i < $count; $i++) {
        $tasks[] = static function () use ($i, $a, $b): string {
            DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            app(CurrentContext::class)->set(new ContextScope(Actor::guest()));
            app(InventoryReservation::class)->swapQuantities('order:'.(100 + $i), [new ReservationLine($a, 1)], [new ReservationLine($b, 1)], 'line_variant_changed');

            return 'ok';
        };
        $tasks[] = static function () use ($i, $a, $b): string {
            DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            app(CurrentContext::class)->set(new ContextScope(Actor::guest()));
            app(InventoryReservation::class)->reserve(new ReservationRequest('order:'.(200 + $i), [new ReservationLine($b, 1), new ReservationLine($a, 1)]));

            return 'ok';
        };
    }

    return $tasks;
}

/**
 * `$count` cặp tác vụ: đơn cũ `order:<100+i>` nhả hàng (huỷ / giao đi / huỷ một phần, luân phiên) và đơn mới
 * `order:<200+i>` giữ cùng hai SKU theo thứ tự ngược lại. Mỗi tác vụ một tiến trình, trả "ok". Chạy ở REPEATABLE READ
 * (khoá cả khoảng trống của chỉ mục): thứ tự khoá phải tự đúng, không dựa vào READ COMMITTED của cấu hình (ADR-016) —
 * trước L98 phép thử này gặp hàng trăm deadlock.
 *
 * @param  array{0: int, 1: int}  $variants
 * @return list<Closure>
 */
function releaseAndReserveTasks(int $count, array $variants): array
{
    $tasks = [];
    for ($i = 0; $i < $count; $i++) {
        $old = 100 + $i;
        $new = 200 + $i;
        $tasks[] = static function () use ($old, $i, $variants): string {
            DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            app(CurrentContext::class)->set(new ContextScope(Actor::guest()));
            match ($i % 3) {
                0 => app(InventoryReservation::class)->release("order:{$old}", 'cancelled'),
                1 => app(InventoryReservation::class)->commit("order:{$old}"),
                default => app(InventoryReservation::class)->releaseQuantities("order:{$old}", [new ReservationLine($variants[0], 1), new ReservationLine($variants[1], 1)], 'line_cancelled'),
            };

            return 'ok';
        };
        $tasks[] = static function () use ($new, $variants): string {
            DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            app(CurrentContext::class)->set(new ContextScope(Actor::guest()));
            app(InventoryReservation::class)->reserve(new ReservationRequest("order:{$new}", [new ReservationLine($variants[1], 1), new ReservationLine($variants[0], 1)]));

            return 'ok';
        };
    }

    return $tasks;
}
