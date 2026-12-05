<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Illuminate\Http\Request;
use Modules\Cart\Contracts\CartRejected;
use Modules\Cart\Contracts\Carts;
use Modules\Cart\Contracts\Data\CartKey;
use Modules\Customer\Contracts\CustomerApiSignIn;
use Modules\Customer\Contracts\Data\CustomerData;

final class CustomerApiSignInService implements CustomerApiSignIn
{
    public function __construct(private readonly Carts $carts) {}

    public function assertCart(Request $request, ?string $cartId): void
    {
        if ($cartId !== null && $this->carts->revision($this->key($request, $cartId)) === null) {
            throw CartRejected::notFound();
        }
    }

    public function signIn(Request $request, CustomerData $customer, string $token, ?string $cartId = null): array
    {
        $meta = ['token' => $token, 'token_type' => 'Bearer'];
        if ($cartId !== null) {
            $meta['cart_id'] = $this->carts->attachToCustomer($this->key($request, $cartId), $customer->id)->id;
        }

        return ['data' => $customer->toArray(), 'meta' => $meta];
    }

    private function key(Request $request, string $cartId): CartKey
    {
        return new CartKey($cartId, (string) $request->header('X-Vani-Cart-Token', ''));
    }
}
