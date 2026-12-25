<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Admin;

use Modules\Shared\Contracts\OtpRejected;

/** Câu báo lỗi mã một lần cho nhân viên. */
final class StaffCodeMessages
{
    public static function of(OtpRejected $rejected): string
    {
        return match ($rejected->errorCode()) {
            OtpRejected::RATE_LIMITED => __('identity::auth.code_throttle', ['seconds' => $rejected->retryAfter]),
            OtpRejected::UNAVAILABLE => __('identity::auth.code_unavailable'),
            default => __('identity::auth.code_invalid'),
        };
    }
}
