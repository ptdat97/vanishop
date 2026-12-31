<?php

declare(strict_types=1);

namespace Modules\Notification\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;

#[PluginApi]
final readonly class NotificationRequest
{
    public const string TRANSACTIONAL = 'transactional';

    public const string MARKETING = 'marketing';

    /**
     * @param  string  $key  khoá idempotency của sự việc (vd. "order_placed:123"); cùng key + kênh chỉ gửi một lần
     * @param  array<string, scalar|null>  $variables  biến cho template: {{ order_number }}…
     * @param  array<string, string>  $itemImages  ảnh từng món cho bản HTML của email: dòng danh sách trong nội dung (không có `- `) => URL ảnh. Mẫu tin vẫn chỉ là chữ; dòng không khớp thì không có ảnh
     */
    public function __construct(
        public string $type,
        public string $key,
        public Recipient $recipient,
        public array $variables,
        public string $category = self::TRANSACTIONAL,
        public array $itemImages = [],
    ) {}
}
