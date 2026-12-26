<?php

declare(strict_types=1);

namespace Modules\Notification\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Tuỳ chọn cho `NotificationChannel`: tên kênh hiện trong Admin → Thông báo. Không cài đặt thì Admin hiện mã kênh.
 */
#[PluginApi]
interface NamedChannel
{
    /** Khoá dịch hoặc chữ đã dịch. */
    public function label(): string;
}
