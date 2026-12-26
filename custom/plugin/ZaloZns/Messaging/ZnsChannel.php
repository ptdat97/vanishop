<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Messaging;

use Modules\Notification\Contracts\Data\OutgoingMessage;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Contracts\Data\SendResult;
use Modules\Notification\Contracts\NamedChannel;
use Modules\Notification\Contracts\NotificationChannel;
use Plugin\ZaloZns\Persistence\Message;

/**
 * Kênh `zns`: Zalo không nhận nội dung tự do — mẫu tin kênh `zns` trong Admin → Thông báo khai
 * `meta = {"template_id": "<id Zalo duyệt>", "params": {"<tham số của mẫu>": "{{ bien }}"}}`.
 */
final class ZnsChannel implements NamedChannel, NotificationChannel
{
    public function __construct(private readonly MessageSender $sender) {}

    public function code(): string
    {
        return 'zns';
    }

    public function label(): string
    {
        return 'vani-zalo-zns::texts.menu';
    }

    public function canReach(Recipient $recipient): bool
    {
        return $recipient->phone !== null && $recipient->phone !== '';
    }

    public function send(OutgoingMessage $message): SendResult
    {
        $templateId = (string) ($message->meta['template_id'] ?? '');
        if ($templateId === '' || $message->recipient->phone === null) {
            return SendResult::permanent('zns.template_missing');
        }

        ['message' => $sent, 'reply' => $reply] = $this->sender->send(
            Message::NOTIFICATION, $message->recipient->phone, $templateId, (array) ($message->meta['params'] ?? []), "vani{$message->logId}", $message->logId,
        );

        return match (true) {
            $reply === null || $reply->ok => SendResult::sent($sent->provider_message_id),
            $reply->temporary => SendResult::retryable((string) $reply->error),
            default => SendResult::permanent((string) $reply->error),
        };
    }
}
