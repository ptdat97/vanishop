<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

use Modules\Identity\Contracts\Data\AuditSubject;

/**
 * Registry: loại đối tượng của nhật ký thao tác có trang xem trong Admin. Khai báo ở `boot()` của module sở hữu bản ghi.
 */
interface AuditSubjects
{
    public function define(AuditSubject $subject): void;
}
