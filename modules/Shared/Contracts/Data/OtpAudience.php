<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts\Data;

/** Nhóm tài khoản của một mã một lần: mã phát cho khách không bao giờ dùng được cho nhân viên và ngược lại. */
enum OtpAudience: string
{
    case Customer = 'customer';
    case Staff = 'staff';
}
