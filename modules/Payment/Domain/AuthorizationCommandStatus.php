<?php

declare(strict_types=1);

namespace Modules\Payment\Domain;

/** Trạng thái lệnh thu/huỷ khoản giữ tiền: `Failed` = cổng từ chối hoặc hết lượt thử, chờ nhân viên. */
enum AuthorizationCommandStatus: string
{
    case Pending = 'pending';
    case Done = 'done';
    case Failed = 'failed';
}
