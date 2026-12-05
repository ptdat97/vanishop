<?php

declare(strict_types=1);

namespace Plugin\PhoneOtpLogin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Customer\Contracts\CustomerApiSignIn;
use Modules\Customer\Contracts\PhoneOtpLogin;

/**
 * Storefront API của plugin: gửi mã OTP tới SĐT, đổi mã lấy token Bearer (trả một lần trong `meta.token`, ADR-024). Lỗi
 * nghiệp vụ theo error.v1 của Core (`customer.otp_invalid`, `customer.otp_rate_limited`, `customer.phone_invalid`…). Gửi kèm
 * `cart_id` + header `X-Vani-Cart-Token` để gộp giỏ vãng lai như `/auth/login` của Core (`CustomerApiSignIn`, G30).
 */
final class OtpLoginApiController
{
    public function __construct(private readonly PhoneOtpLogin $otp, private readonly CustomerApiSignIn $signIn) {}

    public function request(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);

        return response()->json(['data' => $this->otp->requestCode($data['phone'], (string) $request->ip())], 202);
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'max:10'],
            'device' => ['nullable', 'string', 'max:64'],
            'cart_id' => ['nullable', 'string', 'size:26'],
        ]);
        $this->signIn->assertCart($request, $data['cart_id'] ?? null); // giỏ sai → 404 khi mã OTP chưa bị tiêu
        $session = $this->otp->login($data['phone'], $data['code'], $data['device'] ?? null);

        return response()->json($this->signIn->signIn($request, $session['customer'], $session['token'], $data['cart_id'] ?? null));
    }
}
