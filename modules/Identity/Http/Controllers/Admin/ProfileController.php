<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Application\StaffPhone;
use Modules\Identity\Application\StaffPhoneLogin;
use Modules\Identity\Application\StaffProfile;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Contracts\OtpRejected;
use Modules\Shared\Http\PendingCode;
use Modules\Shared\Support\Phones;
use Modules\Shared\Support\StoreLocale;

/**
 * Admin → Hồ sơ của tôi (reference-parity §3.3-3): tên, ngôn ngữ Admin riêng, số điện thoại (xác minh bằng mã),
 * đổi mật khẩu (cần mật khẩu hiện tại).
 * Email và vai trò do nhân viên quản trị đổi ở Admin → Nhân viên.
 */
final class ProfileController
{
    /** Khoá phiên của số đang chờ xác minh. */
    private const string PENDING_PHONE = 'admin.phone_verification';

    public function edit(Request $request, StaffPhone $phones, StaffPhoneLogin $phoneLogin): Response
    {
        $staff = $this->staff($request);
        $pending = PendingCode::get($request->session(), self::PENDING_PHONE);

        return Inertia::render('Identity::Profile', [
            'profile' => ['name' => $staff->name, 'email' => $staff->email, 'locale' => $staff->locale],
            'locales' => StoreLocale::options(),
            'defaultLocale' => StoreLocale::default(),
            'phone' => [
                'number' => $staff->phone === null ? null : Phones::display($staff->phone),
                'can_verify' => $phones->available(),
                'login_allowed' => $phoneLogin->allows($staff),
                'pending' => $pending === null ? null : ['phone' => Phones::display($pending->phone), 'resend_in' => $pending->resendIn()],
            ],
        ]);
    }

    public function update(Request $request, StaffProfile $profile): RedirectResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'locale' => ['nullable', 'string', Rule::in(StoreLocale::supported())],
        ]);
        $profile->update($staff, $data['name'], $data['locale'] ?? null);

        return back()->with('success', __('identity::staff.profile_saved', [], $staff->locale ?? StoreLocale::default()));
    }

    public function updatePassword(Request $request, StaffProfile $profile): RedirectResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);
        $profile->changePassword($staff, $data['current_password'], $data['password']);

        return back()->with('success', __('identity::staff.password_changed'));
    }

    public function sendPhoneCode(Request $request, StaffPhone $phones): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20'], 'current_password' => ['required', 'string']]);
        try {
            $issued = $phones->requestCode($this->staff($request), $data['phone'], $data['current_password'], (string) $request->ip());
        } catch (OtpRejected $rejected) {
            throw ValidationException::withMessages(['phone' => StaffCodeMessages::of($rejected)]);
        }
        PendingCode::put($request->session(), self::PENDING_PHONE, $issued, $data['phone']);

        return back()->with('success', __('identity::staff.phone_code_sent'));
    }

    public function confirmPhone(Request $request, StaffPhone $phones): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);
        $pending = PendingCode::get($request->session(), self::PENDING_PHONE);
        try {
            $phones->confirm($this->staff($request), $pending->challengeId ?? '', $data['code']);
        } catch (OtpRejected $rejected) {
            throw ValidationException::withMessages(['code' => StaffCodeMessages::of($rejected)]);
        }
        $request->session()->forget(self::PENDING_PHONE);

        return back()->with('success', __('identity::staff.phone_verified'));
    }

    public function removePhone(Request $request, StaffPhone $phones): RedirectResponse
    {
        $data = $request->validate(['current_password' => ['required', 'string']]);
        $phones->remove($this->staff($request), $data['current_password']);
        $request->session()->forget(self::PENDING_PHONE);

        return back()->with('success', __('identity::staff.phone_removed'));
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 403);

        return $staff;
    }
}
