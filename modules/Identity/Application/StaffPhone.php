<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Contracts\Data\OtpAudience;
use Modules\Shared\Contracts\Data\OtpIssued;
use Modules\Shared\Contracts\Data\OtpPurpose;
use Modules\Shared\Contracts\Data\OtpRecipient;
use Modules\Shared\Contracts\Data\OtpRequest;
use Modules\Shared\Contracts\OneTimeCodes;
use Modules\Shared\Contracts\OtpRejected;
use Modules\Shared\Support\Phones;

/**
 * Số điện thoại của nhân viên, do chính họ khai ở Hồ sơ. Số chỉ được lưu khi nhập đúng mã, nên không ai giữ chỗ số của người khác.
 * Đổi hoặc bỏ số cần mật khẩu hiện tại: số này có thể dùng để đăng nhập.
 */
final class StaffPhone
{
    public function __construct(
        private readonly OneTimeCodes $codes,
        private readonly AuditLogger $audit,
    ) {}

    /** Có kênh gửi mã tới số điện thoại không. */
    public function available(): bool
    {
        return $this->codes->reachesPhones();
    }

    /**
     * @throws OtpRejected
     */
    public function requestCode(StaffUser $staff, string $phone, string $password, string $ip): OtpIssued
    {
        $this->confirmPassword($staff, $password);
        $e164 = Phones::parse($phone)->e164 ?? throw ValidationException::withMessages(['phone' => __('identity::auth.phone_invalid')]);
        if (StaffUser::query()->where('phone', $e164)->exists()) {
            throw $this->taken();
        }

        return $this->codes->issue(new OtpRequest(OtpAudience::Staff, OtpPurpose::VerifyPhone, $e164, new OtpRecipient($e164), $ip));
    }

    /**
     * @throws OtpRejected
     */
    public function confirm(StaffUser $staff, string $challengeId, string $code): void
    {
        $e164 = $this->codes->verifyChallenge(OtpAudience::Staff, OtpPurpose::VerifyPhone, $challengeId, $code);
        try {
            $staff->update(['phone' => $e164, 'phone_verified_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            throw $this->taken();
        }
        $this->audit->record('identity.staff.phone_verified', 'staff_user', $staff->id);
    }

    public function remove(StaffUser $staff, string $password): void
    {
        $this->confirmPassword($staff, $password);
        $staff->update(['phone' => null, 'phone_verified_at' => null]);
        $this->audit->record('identity.staff.phone_removed', 'staff_user', $staff->id);
    }

    private function confirmPassword(StaffUser $staff, string $password): void
    {
        if (! Hash::check($password, (string) $staff->password)) {
            throw ValidationException::withMessages(['current_password' => __('identity::staff.current_password_wrong')]);
        }
    }

    private function taken(): ValidationException
    {
        return ValidationException::withMessages(['phone' => __('identity::staff.phone_taken')]);
    }
}
