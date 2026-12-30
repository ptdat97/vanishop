<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Web;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Storefront\Application\CartLink;
use Modules\Storefront\Application\CartPresenter;
use Modules\Storefront\Application\NativeCart;
use Modules\Storefront\Http\Requests\CartLinkRequest;

/**
 * Link giỏ dựng sẵn nhân viên gửi khách: GET chỉ hiện món, khách bấm nút (POST) mới thêm vào giỏ.
 */
final readonly class CartLinkController
{
    public function __construct(private CartLink $link) {}

    public function show(CartLinkRequest $request): View
    {
        return view('theme::pages.cart-link', [
            'link' => $this->link->preview($request->quantities(), $request->voucher()),
            'fields' => $request->safe()->only(['items', 'voucher']),
        ]);
    }

    public function add(CartLinkRequest $request, NativeCart $cart, CartPresenter $presenter): RedirectResponse
    {
        ['cart' => $view, 'added' => $added, 'rejected' => $rejected, 'voucher_rejection' => $voucherRejection] = $this->link
            ->addTo($cart->keyOrCreate(), $request->quantities(), $request->voucher());

        $lines = collect($view->lines)->keyBy('variantId');
        $changes = [];
        foreach ($added as $variantId => $quantity) {
            if ($lines->has($variantId)) {
                $changes[] = $presenter->change('add', $lines->get($variantId), $quantity);
            }
        }
        $problems = [...array_map(fn (array $item): string => $item['name'] === null ? $item['message'] : "{$item['name']}: {$item['message']}", $rejected), ...($voucherRejection === null ? [] : [$voucherRejection])];

        return redirect()->to(LocalizedUrls::route('storefront.cart'))->with(array_filter([
            'status' => $view->lines === [] ? null : __('storefront::messages.cart_link_added'),
            'error' => implode(' ', array_unique($problems)) ?: null,
            CartController::CHANGE_FLASH => $changes[0] ?? null,
            CartController::CHANGES_FLASH => $changes,
        ]));
    }
}
