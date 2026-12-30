<?php

declare(strict_types=1);

namespace Modules\Notification\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;

/**
 * Tin sắp gửi, cho `RelevanceCheck`. `$key` là `NotificationRequest::$key` mà bên tạo tin đã đặt, dùng để tìm lại đối tượng
 * của tin (nhật ký giữ tối đa 160 ký tự gồm cả tên kênh, nên khoá phải ngắn hơn).
 */
#[PluginApi]
final readonly class PendingNotification
{
    public function __construct(
        public string $type,
        public string $key,
        public ?int $customerId,
    ) {}
}
