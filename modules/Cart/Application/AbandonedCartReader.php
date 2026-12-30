<?php

declare(strict_types=1);

namespace Modules\Cart\Application;

use Carbon\CarbonImmutable;
use Modules\Cart\Contracts\AbandonedCarts;
use Modules\Cart\Persistence\Models\Cart;

final class AbandonedCartReader implements AbandonedCarts
{
    public function isStillAbandoned(string $cartPublicId, string $lastActivityAt): bool
    {
        $cart = Cart::query()->remindable()->where('public_id', $cartPublicId)->first(['id', 'last_activity_at']);

        // Event mang mốc tới giây.
        return $cart !== null && $cart->last_activity_at->getTimestamp() === CarbonImmutable::parse($lastActivityAt)->getTimestamp();
    }
}
