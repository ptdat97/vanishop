<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Identity\Persistence\Models\StaffUser;

/** Nhân viên tự sửa hồ sơ của mình (reference-parity §3.3-3): tên, ngôn ngữ Admin, mật khẩu. */
final class StaffProfile
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function update(StaffUser $staff, string $name, ?string $locale): void
    {
        $staff->update(['name' => trim($name), 'locale' => $locale]);
        $this->audit->record('identity.staff.profile_updated', 'staff_user', $staff->id, ['locale' => $staff->locale]);
    }

    public function changeLocale(StaffUser $staff, string $locale): void
    {
        if ($staff->locale !== $locale) {
            $this->update($staff, $staff->name, $locale);
        }
    }

    /** Đổi remember token: "ghi nhớ đăng nhập" ở máy khác hết hiệu lực; phiên đang dùng giữ nguyên. */
    public function changePassword(StaffUser $staff, string $current, string $new): void
    {
        if (! Hash::check($current, (string) $staff->password)) {
            throw ValidationException::withMessages(['current_password' => __('identity::staff.current_password_wrong')]);
        }
        $staff->forceFill(['password' => $new, 'remember_token' => Str::random(60)])->save();
        $this->audit->record('identity.staff.password_changed', 'staff_user', $staff->id);
    }
}
