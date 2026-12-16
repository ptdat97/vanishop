<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Support\StoreLocale;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin: CurrentContext = nhân viên đang đăng nhập + locale. Ngôn ngữ Admin theo hồ sơ nhân viên (§3.3-3) nếu cửa hàng
 * hỗ trợ, không thì ngôn ngữ mặc định.
 *
 * Phiên giữ dấu mật khẩu của nhân viên: mật khẩu đổi ở nơi khác (đặt lại qua link, máy khác) → phiên này bị đăng xuất; phiên
 * vừa đổi mật khẩu lưu dấu mới nên giữ. Dấu gắn với id nhân viên (khác `AuthenticateSession` của Laravel): đăng nhập người
 * khác trên cùng trình duyệt không bị coi là đổi mật khẩu.
 */
final class ResolveStaffContext
{
    private const string PASSWORD_KEY = 'vani.staff_password';

    public function __construct(private readonly CurrentContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $staff = $request->user('staff');

        if (! $staff instanceof StaffUser || ! $staff->isActive() || $this->passwordChangedElsewhere($request, $staff)) {
            Auth::guard('staff')->logout();

            return redirect()->route('admin.login');
        }

        Auth::shouldUse('staff');
        if ($staff->locale !== null && StoreLocale::isSupported($staff->locale)) {
            App::setLocale($staff->locale);
        }

        $this->context->set(new ContextScope(
            actor: Actor::staff($staff->id, $staff->email),
            locale: app()->getLocale(),
        ));

        $response = $next($request);
        if ($request->hasSession()) {
            $request->session()->put(self::PASSWORD_KEY, ['id' => $staff->id, 'hash' => self::fingerprint($staff)]);
        }

        return $response;
    }

    private function passwordChangedElsewhere(Request $request, StaffUser $staff): bool
    {
        $stored = $request->hasSession() ? $request->session()->get(self::PASSWORD_KEY) : null;

        return is_array($stored) && ($stored['id'] ?? null) === $staff->id && ! hash_equals((string) ($stored['hash'] ?? ''), self::fingerprint($staff));
    }

    /** HMAC của hash mật khẩu — phiên không chứa hash mật khẩu thật. */
    private static function fingerprint(StaffUser $staff): string
    {
        return hash_hmac('sha256', (string) $staff->getAuthPassword(), (string) config('app.key'));
    }
}
