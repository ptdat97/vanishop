<?php

declare(strict_types=1);

namespace Modules\Notification\Contracts;

use Modules\Notification\Contracts\Data\PendingNotification;
use Modules\Shared\Contracts\PluginApi;

/**
 * Bên tạo tin kiểm lại điều kiện ngay trước mỗi lần gửi: nội dung dựng lúc tạo tin, nên tin chờ qua đêm, thử lại hoặc được
 * nhân viên gửi lại có thể đã sai (giỏ đã đặt, hàng vừa hết). Khai ở `NotificationType::$relevance`.
 */
#[PluginApi]
interface RelevanceCheck
{
    /**
     * `false`: tin bị bỏ qua ở mọi kênh, không gửi lại. Ném lỗi: tính là một lần gửi lỗi tạm thời, thử lại sau.
     */
    public function stillRelevant(PendingNotification $notification): bool;
}
