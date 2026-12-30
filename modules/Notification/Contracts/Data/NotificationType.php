<?php

declare(strict_types=1);

namespace Modules\Notification\Contracts\Data;

use Modules\Notification\Contracts\RelevanceCheck;
use Modules\Shared\Contracts\PluginApi;

/**
 * Loại tin (`order_placed`, `cart_abandoned`…) + biến dùng được trong mẫu + mẫu mặc định theo kênh.
 * Mẫu trong DB (Admin → Thông báo) luôn thắng mẫu mặc định. Mẫu mặc định là khoá dịch thì gửi theo ngôn ngữ người nhận khi đủ
 * bản dịch, thiếu thì theo ngôn ngữ mặc định của cửa hàng.
 */
#[PluginApi]
final readonly class NotificationType
{
    /**
     * @param  list<string>  $variables
     * @param  array<string, array{subject?: ?string, body?: ?string, meta?: array<string, mixed>|null}>  $defaults  kênh => mẫu
     * @param  class-string<RelevanceCheck>|null  $relevance  kiểm lại điều kiện ngay trước khi gửi; `null` = luôn gửi
     */
    public function __construct(
        public string $code,
        public string $label,
        public array $variables = [],
        public array $defaults = [],
        public ?string $relevance = null,
    ) {}
}
