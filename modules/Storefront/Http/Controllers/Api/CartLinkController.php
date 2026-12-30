<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Modules\Cart\Contracts\Data\CartKey;
use Modules\Storefront\Application\CartLink;
use Modules\Storefront\Application\CartPresenter;
use Modules\Storefront\Http\Requests\CartLinkRequest;

/**
 * Link giỏ dựng sẵn cho storefront ngoài: đọc tham số `items`, `voucher` của link rồi gửi nguyên sang đây.
 */
final readonly class CartLinkController
{
    public function __construct(private CartLink $link) {}

    public function show(CartLinkRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->link->preview($request->quantities(), $request->voucher())]);
    }

    public function add(CartLinkRequest $request, string $cart, CartPresenter $presenter): JsonResponse
    {
        $result = $this->link->addTo(new CartKey($cart, (string) $request->headers->get(CartController::TOKEN_HEADER, '')), $request->quantities(), $request->voucher());

        return response()->json([
            'data' => $presenter->present($result['cart']),
            'meta' => ['rejected_items' => $result['rejected'], 'voucher_rejection' => $result['voucher_rejection']],
        ]);
    }
}
