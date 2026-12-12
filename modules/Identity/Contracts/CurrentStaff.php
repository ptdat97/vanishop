<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Service contract: nhân viên đang thao tác ở Admin. Plugin dùng để ghi "ai đã làm" vào sổ của mình.
 */
#[PluginApi]
interface CurrentStaff
{
    /** null ngoài Admin (storefront, job, lệnh console). */
    public function id(): ?int;
}
