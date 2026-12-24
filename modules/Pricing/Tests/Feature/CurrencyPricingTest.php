<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Contracts\Extensions;
use Modules\Pricing\Contracts\Data\PricingContext;
use Modules\Pricing\Contracts\Data\ResolvedPrice;
use Modules\Pricing\Contracts\PriceResolver;
use Modules\Pricing\Contracts\PricingStrategy;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\Money;

require_once __DIR__.'/PricingTestHelpers.php';

/*
| ADR-061 §3, bất biến 1: báo giá chỉ dùng bảng giá đúng tiền tệ, kể cả khi bảng giá khác có ưu tiên cao hơn.
*/
beforeEach(function () {
    [$this->s, $this->m] = P::variants(T::product());
    P::priceList(['code' => 'base'], [$this->s->id => [300_000], $this->m->id => [200_000]]);
    $this->price = function (int $variantId, ?string $currency = null): ?array {
        $price = app(PriceResolver::class)->forVariants([$variantId], new PricingContext(now()->getTimestamp(), currencyCode: $currency))[$variantId] ?? null;

        return $price === null ? null : [$price->amount->amount, $price->amount->currency->code, $price->compareAt?->amount];
    };
});

it('bảng giá USD không ảnh hưởng giá VND dù ưu tiên cao hơn; mỗi tiền tệ có giá riêng', function () {
    P::priceList(['code' => 'base-usd', 'currency_code' => 'USD'], [$this->s->id => [2_500]]);
    P::priceList(['code' => 'sale-usd', 'currency_code' => 'USD', 'type' => 'sale', 'priority' => 100], [$this->s->id => [1_900]]);

    expect(($this->price)($this->s->id))->toBe([300_000, 'VND', null])
        ->and(($this->price)($this->s->id, 'VND'))->toBe([300_000, 'VND', null])
        ->and(($this->price)($this->s->id, 'USD'))->toBe([1_900, 'USD', 2_500]);
});

it('SKU chưa có giá ở tiền tệ được hỏi thì không có giá, không lấy giá tiền tệ khác thay thế', function () {
    P::priceList(['code' => 'base-usd', 'currency_code' => 'USD'], [$this->s->id => [2_500]]);

    expect(($this->price)($this->m->id, 'USD'))->toBeNull()
        ->and(($this->price)($this->m->id))->toBe([200_000, 'VND', null]);
});

it('strategy của plugin trả giá sai tiền tệ thì bị loại', function () {
    $strategy = new class implements PricingStrategy
    {
        public function code(): string
        {
            return 'wrong_currency';
        }

        public function resolve(array $variantIds, PricingContext $context): array
        {
            return [
                $variantIds[0] => new ResolvedPrice($variantIds[0], Money::of(100, 'USD'), null, null, 'x'),
                $variantIds[1] => new ResolvedPrice($variantIds[1], Money::of(150_000, (string) $context->currencyCode), null, null, 'x'),
            ];
        }
    };
    app()->instance($strategy::class, $strategy);
    app(Extensions::class)->tag([$strategy::class], PricingStrategy::TAG);
    app(Settings::class)->set('core', 'pricing.strategy', 'wrong_currency');

    $prices = app(PriceResolver::class)->forVariants([$this->s->id, $this->m->id], new PricingContext(now()->getTimestamp()));

    expect(array_keys($prices))->toBe([$this->m->id])->and($prices[$this->m->id]->amount->currency->code)->toBe('VND');
});

it('lọc theo tiền tệ không thêm truy vấn', function () {
    DB::enableQueryLog();
    ($this->price)($this->s->id);
    $before = count(DB::getQueryLog());
    P::priceList(['code' => 'base-usd', 'currency_code' => 'USD'], [$this->s->id => [2_500]]);
    DB::flushQueryLog();
    ($this->price)($this->s->id);

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual($before);
});
