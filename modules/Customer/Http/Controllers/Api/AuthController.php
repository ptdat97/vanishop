<?php

declare(strict_types=1);

namespace Modules\Customer\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Customer\Application\AuthService;
use Modules\Customer\Application\SocialLogin;
use Modules\Customer\Contracts\CustomerAccounts;
use Modules\Customer\Contracts\CustomerApiSignIn;
use Modules\Customer\Contracts\CustomerRejected;
use Modules\Customer\Contracts\CustomerSessions;
use Modules\Customer\Contracts\Data\CustomerData;
use Modules\Customer\Contracts\Requests\ForgotPasswordRequest;
use Modules\Customer\Contracts\Requests\LoginRequest;
use Modules\Customer\Contracts\Requests\PhoneCodeRequest;
use Modules\Customer\Contracts\Requests\PhoneLoginRequest;
use Modules\Customer\Contracts\Requests\RegisterOtpRequest;
use Modules\Customer\Contracts\Requests\RegisterRequest;
use Modules\Customer\Contracts\Requests\ResetPasswordRequest;

/**
 * Đăng nhập khách bằng email + mật khẩu (mặc định của Core, 0.5.12): đăng ký → link xác minh qua email → tài khoản + phiên;
 * quên mật khẩu qua link email. Trả `meta.token` (Bearer, chỉ một lần). Gửi kèm `cart_id` + `X-Vani-Cart-Token` để gộp giỏ
 * vãng lai vào giỏ của khách. Phương thức khác qua `AuthProvider`.
 */
final class AuthController
{
    /** Cùng contract với storefront Blade (L45): đăng ký, đăng nhập, mật khẩu, xác minh email đi một đường. */
    public function __construct(private readonly CustomerSessions $auth, private readonly CustomerApiSignIn $signIn) {}

    /**
     * Đăng ký (0.5.114) theo cài đặt xác minh của cửa hàng: tạo ngay → 201 + phiên (như đăng nhập, `meta.status = registered`);
     * cần xác minh → 202 `data.status` = `verify_email` (đã gửi link, `POST /auth/register/verify`) hoặc `verify_otp` (đã gửi mã
     * tới SĐT, `POST /auth/register/verify-otp`); `data.reason` (0.5.197): `existing_customer` (email/SĐT đã có đơn với cửa hàng)
     * hoặc `setting`.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->signIn->assertCart($request, $data['cart_id'] ?? null);
        $result = $this->auth->register($data['email'], $data['password'], $data['full_name'], $data['phone'], (bool) ($data['marketing_email'] ?? false), (string) $request->ip(), $data['device'] ?? null, true);
        if ($result['session'] !== null) {
            return $this->respond($result['session'], $request, $data['cart_id'] ?? null, ['status' => 'registered'], 201);
        }

        return response()->json(['data' => [
            'status' => $result['status'], 'reason' => $result['reason'], 'email' => $result['email'], 'phone' => $result['phone'], 'expires_in' => $result['expires_in'], 'channel' => $result['channel'],
        ]], 202);
    }

    /**
     * Mã OTP đăng ký (0.5.114) → tài khoản + phiên.
     */
    public function verifyRegistrationOtp(RegisterOtpRequest $request): JsonResponse
    {
        $data = $request->validated();

        $this->signIn->assertCart($request, $data['cart_id'] ?? null);

        return $this->respond($this->auth->verifyRegistrationOtp((string) ($data['phone'] ?? ''), $data['code'], $data['device'] ?? null), $request, $data['cart_id'] ?? null);
    }

    /**
     * Token trong link xác minh → tài khoản + phiên.
     */
    public function verifyRegistration(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'device' => ['nullable', 'string', 'max:64'],
            'cart_id' => ['nullable', 'string', 'size:26'],
        ]);
        $this->signIn->assertCart($request, $data['cart_id'] ?? null);
        $session = $this->auth->verifyRegistration($data['token'], $data['device'] ?? null);

        return $this->respond($session, $request, $data['cart_id'] ?? null);
    }

    /**
     * Xác minh email sau khi đổi email trong hồ sơ (0.5.32): email + token từ link trong email. Không tạo phiên đăng nhập.
     */
    public function verifyEmail(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:190'], 'token' => ['required', 'string', 'size:64']]);
        $customer = $this->auth->verifyEmail($data['email'], $data['token']) ?? throw CustomerRejected::emailLinkInvalid();

        return response()->json(['data' => ['email' => $customer->email, 'email_verified' => $customer->emailVerified]]);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->signIn->assertCart($request, $data['cart_id'] ?? null);
        $session = $this->auth->loginWithPassword($data['email'], $data['password'], (string) $request->ip(), $data['device'] ?? null);

        return $this->respond($session, $request, $data['cart_id'] ?? null);
    }

    /**
     * Gửi mã đăng nhập tới SĐT → 202 `{challenge_id, channel, expires_in, resend_in}`, như nhau dù số có tài khoản hay chưa.
     */
    public function phoneCode(PhoneCodeRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->auth->requestLoginCode($request->validated()['phone'], (string) $request->ip())->toArray()], 202);
    }

    /** Số chưa có tài khoản cần `accept_terms`; thiếu → 422 `customer.terms_required`, gọi lại với cùng mã trong 10 phút. */
    public function phoneLogin(PhoneLoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->signIn->assertCart($request, $data['cart_id'] ?? null);

        return $this->respond($this->auth->loginWithCode((string) ($data['challenge_id'] ?? ''), $data['code'], $data['device'] ?? null, (bool) ($data['accept_terms'] ?? false), (string) $request->ip()), $request, $data['cart_id'] ?? null);
    }

    /**
     * Luôn 202 (không báo email có phải tài khoản hay không).
     */
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->auth->requestPasswordReset($data['email']);

        return response()->json(['data' => ['email' => AuthService::normalizeEmail($data['email'])]], 202);
    }

    /**
     * Mật khẩu mới bằng email + token trong link email; mọi phiên cũ bị thu hồi — đăng nhập lại bằng mật khẩu mới.
     */
    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->auth->resetPassword($data['email'], $data['token'], $data['password']);

        return response()->json(null, 204);
    }

    /**
     * Huỷ nhận tin marketing bằng token trong link email (0.5.163, G34) — không cần đăng nhập. Client hỏi lại khách trước khi
     * gọi (trình quét link của hộp thư không được tự huỷ).
     */
    public function unsubscribe(Request $request, CustomerAccounts $accounts): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:200']]);

        return response()->json(['data' => ['channel' => $accounts->unsubscribeByToken($data['token'], (string) $request->ip())]]);
    }

    /**
     * Phương thức đăng nhập bên ngoài đang bật (AuthProvider của plugin).
     */
    public function socialProviders(SocialLogin $social): JsonResponse
    {
        return response()->json(['data' => $social->providers()]);
    }

    /**
     * Bắt đầu: trả URL chuyển sang nhà cung cấp + `state` (client giữ lại, gửi kèm khi hoàn tất).
     */
    public function socialStart(Request $request, string $provider, SocialLogin $social): JsonResponse
    {
        $data = $request->validate(['redirect_uri' => ['required', 'url', 'max:500']]);

        return response()->json(['data' => $social->begin($provider, $data['redirect_uri'])]);
    }

    /**
     * Hoàn tất: tham số nhà cung cấp trả về (vd. `code`) + `state` → token như đăng nhập email. Tài khoản mới cần `accept_terms`; thiếu →
     * 422 `customer.terms_required`, gọi lại với cùng `state` + `params` trong 10 phút.
     */
    public function socialComplete(Request $request, string $provider, SocialLogin $social): JsonResponse
    {
        $data = $request->validate([
            'state' => ['required', 'string', 'size:40'],
            'params' => ['required', 'array', 'max:10'],
            'params.*' => ['nullable', 'string', 'max:2000'],
            'accept_terms' => ['sometimes', 'boolean'],
            'device' => ['nullable', 'string', 'max:64'],
            'cart_id' => ['nullable', 'string', 'size:26'],
        ]);
        $this->signIn->assertCart($request, $data['cart_id'] ?? null);
        $session = $social->complete($provider, $data['state'], array_map('strval', array_filter($data['params'], fn (mixed $value): bool => $value !== null)), $data['device'] ?? null, (bool) ($data['accept_terms'] ?? false), (string) $request->ip());

        return $this->respond($session, $request, $data['cart_id'] ?? null);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->auth->logout((string) $request->bearerToken());

        return response()->json(null, 204);
    }

    /**
     * @param  array{customer: CustomerData, token: string}  $session
     * @param  array<string, string>  $extraMeta
     */
    private function respond(array $session, Request $request, ?string $cartId, array $extraMeta = [], int $status = 200): JsonResponse
    {
        $body = $this->signIn->signIn($request, $session['customer'], $session['token'], $cartId);
        $body['meta'] = [...$extraMeta, ...$body['meta']];

        return response()->json($body, $status);
    }
}
