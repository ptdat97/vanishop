<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Messaging;

use Plugin\ZaloZns\Connection\ZaloClient;
use Plugin\ZaloZns\Connection\ZaloReply;
use Plugin\ZaloZns\Persistence\Message;

/**
 * Gửi một tin và ghi sổ theo `tracking_id`. Tin đã gửi được thì không gửi lại dù job chạy lần nữa; mất kết nối khi đang chờ trả lời
 * thì không biết tin đã đi hay chưa nên vẫn gửi lại (Zalo không có khoá chống trùng).
 */
final class MessageSender
{
    public function __construct(private readonly ZaloClient $client) {}

    /**
     * @param  array<string, scalar|null>  $params
     * @return array{message: Message, reply: ZaloReply|null} reply null: tin đã gửi từ lần trước
     */
    public function send(string $purpose, string $e164, string $templateId, array $params, string $trackingId, ?int $notificationLogId = null): array
    {
        $message = Message::query()->firstOrCreate(
            ['tracking_id' => $trackingId],
            ['purpose' => $purpose, 'template_id' => $templateId, 'notification_log_id' => $notificationLogId],
        );
        if (in_array($message->state(), ['sent', 'delivered'], true)) {
            return ['message' => $message, 'reply' => null];
        }

        $reply = $this->client->send($e164, $templateId, $params, $trackingId);
        $message->update($reply->ok
            ? ['template_id' => $templateId, 'provider_message_id' => $reply->text('msg_id'), 'sent_at' => now(), 'error' => null]
            : ['template_id' => $templateId, 'error' => $reply->error]);

        return ['message' => $message, 'reply' => $reply];
    }
}
