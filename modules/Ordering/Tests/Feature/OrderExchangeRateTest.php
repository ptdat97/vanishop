<?php

use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Ordering\Contracts\Data\OrderDraft;
use Modules\Ordering\Contracts\Data\OrderLineDraft;
use Modules\Ordering\Contracts\OrderWriter;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;

/*
| ADR-061 §5, §11: đơn chụp tỷ giá lúc đặt, đổi tỷ giá không làm đổi đơn cũ.
*/

it('đơn ngoại tệ giữ tỷ giá lúc đặt khi tỷ giá đổi; đơn tiền tệ cửa hàng không ghi tỷ giá', function () {
    Queue::fake();
    app(CurrentContext::class)->set(new ContextScope(Actor::guest(), 'vi'));
    $place = fn (string $currency): int => app(OrderWriter::class)->create(new OrderDraft(
        publicId: (string) Str::ulid(), source: 'web', customerId: null, currencyCode: $currency, paymentMethod: 'card', paymentStatus: 'unpaid',
        lines: [new OrderLineDraft(1, 'SKU-1', 'Áo', [], null, 1, 4_900, null, 4_900, 0, 4_900, 0, 0)],
        adjustments: [], subtotalAmount: 4_900, discountAmount: 0, shippingAmount: 0, taxAmount: 0, totalAmount: 4_900,
        customer: ['full_name' => 'Hoa', 'phone' => '+84987654321', 'email' => null], shippingAddress: [], shippingMethod: [],
        note: null, reservationKey: 'order:'.Str::ulid(), sourceCartId: null,
    ))->id;
    $rate = fn (int $amount) => app(MarketSetup::class)->addRate(ExchangeRate::perUnit('USD', Money::vnd($amount)));

    $rate(25_000);
    $first = $place('USD');
    $this->travel(1)->minutes();
    $rate(26_000);

    expect(Order::query()->find($first)?->fx_rate_micros)->toBe(25_000_000_000)
        ->and(Order::query()->find($place('USD'))?->fx_rate_micros)->toBe(26_000_000_000)
        ->and(Order::query()->find($place('VND'))?->fx_rate_micros)->toBeNull();
});
