<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Application\RecordStaffLogin;
use Modules\Identity\Application\StaffPhoneLogin;
use Modules\Shared\Contracts\OtpRejected;
use Modules\Shared\Http\PendingCode;
use Modules\Shared\Support\Phones;

/** Đăng nhập Admin bằng mã gửi tới số điện thoại; cùng trang, guard và nhật ký với đăng nhập bằng mật khẩu. */
final class StaffPhoneSessionController
{
    /** Khoá phiên của lần xác thực đang chờ. */
    public const string PENDING = 'admin.phone_login';

    public function __construct(private readonly StaffPhoneLogin $phoneLogin) {}

    public function sendCode(Request $request): RedirectResponse
    {
        abort_unless($this->phoneLogin->available(), 404);
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);
        $e164 = Phones::parse($data['phone'])->e164 ?? throw ValidationException::withMessages(['phone' => __('identity::auth.phone_invalid')]);
        try {
            $issued = $this->phoneLogin->requestCode($e164, (string) $request->ip());
        } catch (OtpRejected $rejected) {
            throw ValidationException::withMessages(['phone' => StaffCodeMessages::of($rejected)]);
        }
        PendingCode::put($request->session(), self::PENDING, $issued, $e164);

        return redirect()->route('admin.login');
    }

    public function store(Request $request, RecordStaffLogin $recordLogin): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);
        $ipKey = StaffSessionController::ipThrottleKey($request);
        if (RateLimiter::tooManyAttempts($ipKey, StaffSessionController::FAILURES_PER_IP)) {
            throw ValidationException::withMessages(['code' => __('identity::auth.throttle', ['seconds' => RateLimiter::availableIn($ipKey)])]);
        }
        $pending = PendingCode::get($request->session(), self::PENDING);
        try {
            $staff = $this->phoneLogin->verify($pending->challengeId ?? '', $data['code']);
        } catch (OtpRejected $rejected) {
            RateLimiter::hit($ipKey, StaffSessionController::IP_WINDOW_SECONDS);
            if ($pending !== null) {
                $this->phoneLogin->recordFailure($pending->phone);
            }

            throw ValidationException::withMessages(['code' => StaffCodeMessages::of($rejected)]);
        }

        $request->session()->forget(self::PENDING);
        Auth::guard('staff')->login($staff);
        $request->session()->regenerate();
        $recordLogin->handle($staff, $request->ip(), 'phone_code');

        return redirect()->intended(route('admin.dashboard'));
    }

    /** Bỏ lần xác thực đang chờ để nhập số khác hoặc quay về đăng nhập bằng mật khẩu. */
    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::PENDING);

        return redirect()->route('admin.login');
    }
}
