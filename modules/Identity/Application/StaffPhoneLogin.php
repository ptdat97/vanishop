<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Modules\Identity\Contracts\AuditLogger;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Identity\Persistence\Models\Role;
use Modules\Identity\Persistence\Models\StaffRoleAssignment;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Contracts\Data\OtpAudience;
use Modules\Shared\Contracts\Data\OtpIssued;
use Modules\Shared\Contracts\Data\OtpPurpose;
use Modules\Shared\Contracts\Data\OtpRecipient;
use Modules\Shared\Contracts\Data\OtpRequest;
use Modules\Shared\Contracts\OneTimeCodes;
use Modules\Shared\Contracts\OtpRejected;

/**
 * Đăng nhập Admin bằng mã gửi tới số điện thoại (ADR-020). Chỉ xác nhận tài khoản có sẵn: không tạo nhân viên, không đổi vai trò.
 * Ai được dùng: đang hoạt động, đã xác minh số, mọi vai trò đang giữ đều bật `phone_login` và không có quyền trong
 * {@see self::PASSWORD_ONLY}.
 */
final class StaffPhoneLogin
{
    /** Quyền cấp được quyền cho người khác: phải đăng nhập bằng email và mật khẩu. */
    public const array PASSWORD_ONLY = [PermissionRegistry::WILDCARD, 'staff.manage'];

    public function __construct(
        private readonly OneTimeCodes $codes,
        private readonly AuditLogger $audit,
    ) {}

    /** Hiện lựa chọn này ở trang đăng nhập: có vai trò được bật và có kênh gửi tới số điện thoại. */
    public function available(): bool
    {
        return Role::query()->where('phone_login', true)->exists() && $this->codes->reachesPhones();
    }

    public function allows(StaffUser $staff): bool
    {
        if (! $staff->isActive() || $staff->phone === null || $staff->phone_verified_at === null) {
            return false;
        }
        $roles = $staff->roleAssignments()->with('role.permissions')->get()->map(fn (StaffRoleAssignment $assignment): Role => $assignment->role);

        return $roles->isNotEmpty()
            && $roles->every(fn (Role $role): bool => $role->phone_login && $role->permissions->pluck('permission')->intersect(self::PASSWORD_ONLY)->isEmpty());
    }

    /**
     * Số có phải của nhân viên được dùng mã hay không cũng nhận cùng câu trả lời, trong cùng thời gian.
     *
     * @throws OtpRejected
     */
    public function requestCode(string $e164, string $ip): OtpIssued
    {
        return $this->codes->issueQuietly(new OtpRequest(OtpAudience::Staff, OtpPurpose::Login, $e164, new OtpRecipient($e164), $ip), function () use ($e164): bool {
            $staff = $this->staffOf($e164);
            if ($staff !== null) {
                $this->audit->record('identity.staff.login_code_sent', 'staff_user', $staff->id);
            }

            return $staff !== null;
        });
    }

    /**
     * Kiểm lại điều kiện lúc nhập mã: tài khoản vừa bị khoá hay đổi vai trò thì không vào được.
     *
     * @throws OtpRejected
     */
    public function verify(string $challengeId, string $code): StaffUser
    {
        return $this->staffOf($this->codes->verifyChallenge(OtpAudience::Staff, OtpPurpose::Login, $challengeId, $code)) ?? throw OtpRejected::invalid();
    }

    /** Ghi nhật ký sau khi trả lời để thời gian trả lời không cho biết số có thuộc nhân viên hay không. */
    public function recordFailure(string $e164): void
    {
        defer(function () use ($e164): void {
            $staff = $this->staffOf($e164);
            if ($staff !== null) {
                $this->audit->record(RecordStaffLogin::ACTION_CODE_FAILED, 'staff_user', $staff->id);
            }
        })->always();
    }

    private function staffOf(string $e164): ?StaffUser
    {
        $staff = StaffUser::query()->where('phone', $e164)->first();

        return $staff !== null && $this->allows($staff) ? $staff : null;
    }
}
