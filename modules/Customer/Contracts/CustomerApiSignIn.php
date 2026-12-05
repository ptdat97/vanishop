<?php

declare(strict_types=1);

namespace Modules\Customer\Contracts;

use Illuminate\Http\Request;
use Modules\Customer\Contracts\Data\CustomerData;
use Modules\Shared\Contracts\PluginApi;

/**
 * Phản hồi đăng nhập của Storefront API sau khi một phương thức đăng nhập đã cấp token (email của Core, OTP của plugin,
 * mạng xã hội…) — bản API của `Modules\Storefront\Contracts\CustomerSignIn` (0.5.161, G30). Có `$cartId` thì gộp giỏ
 * vãng lai (token giỏ đọc từ header `X-Vani-Cart-Token` của request) vào giỏ của khách; giỏ sai/thiếu token ném lỗi
 * của module Cart như `/auth/login`. Trả thân theo `docs/api/schemas/storefront/responses/customer-session.json`:
 * `data` = khách, `meta` = `{token, token_type, cart_id?}`.
 *
 * Plugin nhận `cart_id` (`nullable|string|size:26`) trong body của route đăng nhập và trả kết quả này qua `response()->json()`.
 */
#[PluginApi(PluginApi::EXPERIMENTAL)]
interface CustomerApiSignIn
{
    /**
     * @return array{data: array<string, mixed>, meta: array{token: string, token_type: 'Bearer', cart_id?: string}}
     */
    public function signIn(Request $request, CustomerData $customer, string $token, ?string $cartId = null): array;
}
