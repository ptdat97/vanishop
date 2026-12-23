<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Application\RecordStaffLogin;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Identity\Http\Requests\StaffLoginRequest;
use Modules\Identity\Persistence\Models\StaffUser;

final class StaffSessionController
{
    /**
     * Lần sai từ một IP trên mọi email: chặn thử một mật khẩu phổ biến trên nhiều tài khoản. Cả cửa hàng thường chung một IP
     * nên để cao hơn mức theo email; đăng nhập đúng không xoá bộ đếm này.
     */
    private const int FAILURES_PER_IP = 20;

    private const int IP_WINDOW_SECONDS = 600;

    public function create(): Response
    {
        return Inertia::render('Identity::Auth/Login', ['action' => route('admin.login.store'), 'forgotUrl' => route('admin.password.request')]);
    }

    public function store(StaffLoginRequest $request, RecordStaffLogin $recordLogin): RedirectResponse
    {
        $key = $request->throttleKey();
        $ipKey = 'staff-login:ip:'.$request->ip();

        foreach ([$key => (int) config('vanishop.admin.login_max_attempts', 5), $ipKey => self::FAILURES_PER_IP] as $limitKey => $max) {
            if (RateLimiter::tooManyAttempts($limitKey, $max)) {
                throw ValidationException::withMessages([
                    'email' => __('identity::auth.throttle', ['seconds' => RateLimiter::availableIn($limitKey)]),
                ]);
            }
        }

        $credentials = [...$request->safe()->only(['email', 'password']), 'status' => 'active'];

        if (! Auth::guard('staff')->attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($key);
            RateLimiter::hit($ipKey, self::IP_WINDOW_SECONDS);

            throw ValidationException::withMessages(['email' => __('identity::auth.failed')]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        /** @var StaffUser $staff */
        $staff = Auth::guard('staff')->user();
        $recordLogin->handle($staff, $request->ip());

        return redirect()->intended(route('admin.dashboard'));
    }

    public function destroy(Request $request, AuditLogger $audit): RedirectResponse
    {
        $audit->record('identity.staff.logout', 'staff_user', $request->user('staff')?->getAuthIdentifier());

        Auth::guard('staff')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
