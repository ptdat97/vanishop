<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Support\Facades\Log;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Support\StoreClock;

/**
 * Ghi nhận đăng nhập Admin: cập nhật last_login_at, audit, và cảnh báo khi đăng nhập từ IP chưa từng dùng — ghi audit, log
 * và gửi email cho chính nhân viên đó, người duy nhất biết lần đăng nhập có phải của mình không (kiểm soát bù trừ khi không có 2FA — ADR-020). Lần nhập sai cũng được ghi, để chủ cửa hàng biết có người dò mật khẩu.
 */
final class RecordStaffLogin
{
    public const string ACTION_LOGIN = 'identity.staff.login';

    public const string ACTION_NEW_IP = 'identity.staff.login_new_ip';

    public const string ACTION_FAILED = 'identity.staff.login_failed';

    public const string ACTION_CODE_FAILED = 'identity.staff.login_code_failed';

    /** Lần đăng nhập không thành công, bằng mật khẩu hoặc bằng mã: người làm chưa xác định được. */
    public const array FAILURES = [self::ACTION_FAILED, self::ACTION_CODE_FAILED];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CurrentContext $context,
        private readonly StaffMail $mail,
    ) {}

    /** `$via`: cách đăng nhập khi không phải mật khẩu. */
    public function handle(StaffUser $staff, ?string $ip, ?string $via = null): void
    {
        $knownIp = AuditLog::query()
            ->where('actor_type', 'staff')
            ->where('actor_id', $staff->id)
            ->where('action', self::ACTION_LOGIN)
            ->where('ip_address', $ip)
            ->exists();
        $isFirstLogin = $staff->last_login_at === null;

        $staff->forceFill(['last_login_at' => now()])->save();

        $this->context->runAs(new ContextScope(Actor::staff($staff->id, $staff->email)), function () use ($staff, $ip, $via, $knownIp, $isFirstLogin): void {
            $this->audit->record(self::ACTION_LOGIN, 'staff_user', $staff->id, $via === null ? [] : ['via' => $via]);

            if (! $knownIp && ! $isFirstLogin) {
                $this->audit->record(self::ACTION_NEW_IP, 'staff_user', $staff->id, ['ip' => $ip]);
                Log::warning('Nhân viên đăng nhập Admin từ IP mới.', ['staff_id' => $staff->id, 'ip' => $ip]);
                $this->warnStaff($staff, $ip);
            }
        });
    }

    /** Gửi sau khi trả lời: máy chủ thư chậm không làm chậm đăng nhập. */
    private function warnStaff(StaffUser $staff, ?string $ip): void
    {
        $subject = __('identity::staff.new_ip_subject', ['store' => config('app.name')]);
        $body = __('identity::staff.new_ip_body', [
            'name' => $staff->name, 'store' => config('app.name'), 'ip' => $ip ?? '—',
            'time' => StoreClock::format(now()), 'timezone' => StoreClock::timezone(), 'url' => route('admin.password.request'),
        ]);
        defer(fn () => $this->mail->send($staff, $subject, $body))->always();
    }

    /**
     * Sai email hoặc mật khẩu, hoặc tài khoản đang bị khoá. Ghi sau khi trả lời để thời gian trả lời không cho biết email có
     * thuộc nhân viên hay không. Số dòng bị chặn bởi giới hạn số lần sai của trang đăng nhập.
     */
    public function failed(string $email): void
    {
        defer(function () use ($email): void {
            $staffId = StaffUser::query()->where('email', $email)->value('id');
            $this->audit->record(self::ACTION_FAILED, $staffId === null ? null : 'staff_user', $staffId, ['email' => $email]);
        })->always();
    }
}
