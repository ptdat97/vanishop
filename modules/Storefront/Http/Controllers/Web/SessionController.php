<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Web;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Http\RequestMarket;
use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Application\CustomerSessionState;

/**
 * Phần riêng của khách cho trang công khai đã cache CDN (storefront §5, chế độ tuỳ chọn): đăng nhập, giỏ mini, thông báo
 * flash và lỗi form của lần gửi trước (đọc xong là hết, như flash thường). Không bao giờ cache. Không CDN: layout render sẵn
 * cùng dữ liệu (CustomerSessionState).
 */
final class SessionController
{
    public function __invoke(Request $request, CustomerSessionState $state, CurrentContext $context, RequestMarket $market): JsonResponse
    {
        $locale = StoreLocale::isSupported((string) $request->query('locale')) ? (string) $request->query('locale') : StoreLocale::default();
        // Endpoint chỉ có ở ngôn ngữ mặc định; trang gọi truyền `?locale=` để nhãn, link tài khoản và thị trường đúng như trang.
        App::setLocale($locale);
        $context->set(new ContextScope($context->actor(), $locale, $market->resolve($request, $locale, api: false)));
        $errors = $request->session()->get('errors');
        $bag = $errors instanceof ViewErrorBag ? $errors->getBag('default') : new MessageBag;

        return response()->json([
            ...$state->for($request, $locale),
            'flash' => [
                'status' => $request->session()->get('status'),
                'errors' => array_map(fn (array $messages): string => (string) ($messages[0] ?? ''), $bag->toArray()),
            ],
            'cart_change' => $request->session()->get(CartController::CHANGE_FLASH),
            'cart_changes' => $request->session()->get(CartController::CHANGES_FLASH, []),
        ])->header('Cache-Control', 'private, no-store');
    }
}
