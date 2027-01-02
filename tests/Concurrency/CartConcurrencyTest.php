<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Modules\Cart\Contracts\CartRejected;
use Modules\Cart\Contracts\Carts;
use Modules\Cart\Contracts\Data\CartKey;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as Cu;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Tests\Support\KeepsReferenceData;

/*
| Nhiều tab/thiết bị cùng sửa một giỏ: khoá dòng carts xếp hàng các thay đổi → không mất cập nhật,
| không lỗi trùng unique (cart_id, variant_id). Mỗi khách đăng nhập chỉ có một giỏ mở.
*/

require_once __DIR__.'/../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';
require_once __DIR__.'/../../modules/Inventory/Tests/Feature/InventoryTestHelpers.php';

uses(DatabaseTruncation::class, KeepsReferenceData::class)->group('concurrency');

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Concurrency test cần MySQL (SQLite in-memory không chia sẻ giữa tiến trình).');
    }

    $this->brand = Brand::factory()->create();
    [$this->variant] = P::variants(T::product($this->brand->id), ['S']);
    P::priceList(['code' => 'base'], [$this->variant->id => [500_000]]);
    I::stock(I::location(), $this->variant->id, 100);
});

/**
 * Tác vụ tạo ngoài test (closure không gắn scope class test của Pest → tiến trình con unserialize được).
 *
 * @return list<Closure>
 */
function cartAddTasks(int $count, string $publicId, string $token, int $variantId): array
{
    $tasks = [];
    foreach (range(1, $count) as $ignored) {
        $tasks[] = static function () use ($publicId, $token, $variantId): string {
            app(CurrentContext::class)->set(new ContextScope(Actor::guest(), 'vi'));

            try {
                app(Carts::class)->addLine(new CartKey($publicId, $token), $variantId, 1);

                return 'ok';
            } catch (CartRejected $exception) {
                return $exception->errorCode();
            }
        };
    }

    return $tasks;
}

it('8 tiến trình cùng thêm một variant vào một giỏ → cộng dồn đủ 8, một dòng', function () {
    app(CurrentContext::class)->set(new ContextScope(Actor::guest(), 'vi'));
    $key = app(Carts::class)->create('VND')->key;

    [$publicId, $token] = [$key->publicId, $key->token];
    $tasks = cartAddTasks(8, $publicId, $token, $this->variant->id);

    $results = Concurrency::driver('process')->run($tasks);

    expect(array_count_values($results))->toBe(['ok' => 8])
        ->and(DB::table('cart_lines')->count())->toBe(1)
        ->and((int) DB::table('cart_lines')->value('quantity'))->toBe(8);
});

/**
 * Khách đăng nhập thêm hàng khi chưa có giỏ; mọi tiến trình chờ cùng một mốc giờ rồi mới chạy.
 *
 * @return list<Closure(): string>
 */
function firstCartTasks(int $count, int $customerId, int $variantId): array
{
    $tasks = [];
    $startAt = microtime(true) + 3;
    foreach (range(1, $count) as $ignored) {
        $tasks[] = static function () use ($customerId, $variantId, $startAt): string {
            app(CurrentContext::class)->set(new ContextScope(new Actor(ActorType::Customer, $customerId), 'vi'));
            time_sleep_until(max($startAt, microtime(true) + 0.01));
            $carts = app(Carts::class);
            $carts->addLine($carts->customerCartKey($customerId, 'VND'), $variantId, 1);

            return 'ok';
        };
    }

    return $tasks;
}

/**
 * @param  list<array{0: string, 1: string}>  $guests  [publicId, token] giỏ vãng lai của từng thiết bị
 * @return list<Closure(): string>
 */
function attachCartTasks(array $guests, int $customerId): array
{
    $tasks = [];
    $startAt = microtime(true) + 3;
    foreach ($guests as [$publicId, $token]) {
        $tasks[] = static function () use ($publicId, $token, $customerId, $startAt): string {
            app(CurrentContext::class)->set(new ContextScope(Actor::guest(), 'vi'));
            time_sleep_until(max($startAt, microtime(true) + 0.01));
            app(Carts::class)->attachToCustomer(new CartKey($publicId, $token), $customerId);

            return 'ok';
        };
    }

    return $tasks;
}

/**
 * @return list<Closure(): string>
 */
function mixedCartTasks(string $publicId, string $token, int $changedLine, int $removedLine, int $addedVariant): array
{
    $tasks = [];
    $startAt = microtime(true) + 3;
    foreach (['set', 'add', 'remove', 'add', 'set', 'add', 'remove', 'add'] as $operation) {
        $tasks[] = static function () use ($operation, $publicId, $token, $changedLine, $removedLine, $addedVariant, $startAt): string {
            app(CurrentContext::class)->set(new ContextScope(Actor::guest(), 'vi'));
            time_sleep_until(max($startAt, microtime(true) + 0.01));
            $key = new CartKey($publicId, $token);
            try {
                match ($operation) {
                    'set' => app(Carts::class)->updateLine($key, $changedLine, 5),
                    'add' => app(Carts::class)->addLine($key, $addedVariant, 1),
                    'remove' => app(Carts::class)->removeLine($key, $removedLine),
                };

                return "{$operation}:ok";
            } catch (CartRejected $exception) {
                return "{$operation}:{$exception->errorCode()}";
            }
        };
    }

    return $tasks;
}

it('khách đăng nhập chưa có giỏ, 6 request đầu tiên cùng thêm hàng → một giỏ mở, không mất món nào', function () {
    $results = Concurrency::driver('process')->run(firstCartTasks(6, Cu::account()->id, $this->variant->id));

    expect(array_count_values($results))->toBe(['ok' => 6])
        ->and(DB::table('carts')->where('status', 'active')->count())->toBe(1)
        ->and(DB::table('cart_lines')->pluck('quantity')->all())->toBe([6]);
});

it('khách đăng nhập cùng lúc trên 4 thiết bị, mỗi thiết bị một giỏ vãng lai → gộp đủ vào một giỏ', function () {
    app(CurrentContext::class)->set(new ContextScope(Actor::guest(), 'vi'));
    $guests = [];
    foreach (range(1, 4) as $ignored) {
        $key = app(Carts::class)->create('VND')->key;
        app(Carts::class)->addLine($key, $this->variant->id, 1);
        $guests[] = [$key->publicId, $key->token];
    }

    $results = Concurrency::driver('process')->run(attachCartTasks($guests, Cu::account()->id));
    $open = DB::table('carts')->where('status', 'active')->pluck('id');

    expect(array_count_values($results))->toBe(['ok' => 4])
        ->and($open)->toHaveCount(1)
        ->and((int) DB::table('cart_lines')->where('cart_id', $open[0])->sum('quantity'))->toBe(4);
});

it('đổi số lượng, thêm và xoá dòng cùng lúc → mỗi thay đổi có hiệu lực đúng một lần, phiên bản giỏ tăng đủ', function () {
    app(CurrentContext::class)->set(new ContextScope(Actor::guest(), 'vi'));
    [$changed, $removed, $added] = P::variants(T::product($this->brand->id), ['S', 'M', 'L']);
    P::priceList(['code' => 'mixed', 'priority' => 1], array_fill_keys([$changed->id, $removed->id, $added->id], [500_000]));
    foreach ([$changed, $removed, $added] as $variant) {
        I::stock(Location::query()->sole(), $variant->id, 100);
    }
    $key = app(Carts::class)->create('VND')->key;
    app(Carts::class)->addLine($key, $changed->id, 1);
    $lines = app(Carts::class)->addLine($key, $removed->id, 1)->lines;
    $version = app(Carts::class)->revision($key);

    $results = array_count_values(Concurrency::driver('process')->run(mixedCartTasks($key->publicId, $key->token, $lines[0]->id, $lines[1]->id, $added->id)));
    ksort($results);

    expect($results)->toBe(['add:ok' => 4, 'remove:cart.line_not_found' => 1, 'remove:ok' => 1, 'set:ok' => 2])
        ->and(DB::table('cart_lines')->pluck('quantity', 'variant_id')->all())->toEqual([$changed->id => 5, $added->id => 4])
        ->and(DB::table('carts')->value('lock_version'))->toEqual($version + 7);
});
