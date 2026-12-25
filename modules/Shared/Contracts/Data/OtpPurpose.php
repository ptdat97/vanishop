<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;

/** Việc mà mã một lần xác nhận. Mã của việc này không dùng được cho việc khác. */
#[PluginApi]
enum OtpPurpose: string
{
    case Login = 'login';
    case VerifyPhone = 'verify_phone';
    case Register = 'register';
    case DeleteAccount = 'delete_account';
}
