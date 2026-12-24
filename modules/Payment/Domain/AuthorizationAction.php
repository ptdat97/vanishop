<?php

declare(strict_types=1);

namespace Modules\Payment\Domain;

/** Việc phải làm với khoản cổng đang giữ tiền. */
enum AuthorizationAction: string
{
    case Capture = 'capture';
    case Void = 'void';
}
