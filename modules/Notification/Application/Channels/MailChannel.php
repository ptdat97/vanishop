<?php

declare(strict_types=1);

namespace Modules\Notification\Application\Channels;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Modules\Notification\Contracts\Data\OutgoingMessage;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Contracts\Data\SendResult;
use Modules\Notification\Contracts\NamedChannel;
use Modules\Notification\Contracts\NotificationChannel;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Kênh email của Core: gửi nội dung chữ của mẫu tin qua mailer mặc định của Laravel; bản HTML do Storefront thêm lúc gửi
 * (`ApplyMailTheme`).
 */
final class MailChannel implements NamedChannel, NotificationChannel
{
    /** Ảnh từng món (`NotificationRequest::$itemImages`), đưa vào dữ liệu của `MessageSending` cho khung HTML. */
    public const string ITEM_IMAGES = 'item_images';

    public function code(): string
    {
        return 'mail';
    }

    public function label(): string
    {
        return 'notification::labels.channel_mail';
    }

    public function canReach(Recipient $recipient): bool
    {
        return $recipient->email !== null && filter_var($recipient->email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public function send(OutgoingMessage $message): SendResult
    {
        if (trim((string) $message->body) === '' || trim((string) $message->subject) === '') {
            return SendResult::permanent('mail.empty');
        }

        try {
            Mail::send(['raw' => (string) $message->body], [self::ITEM_IMAGES => $message->meta[self::ITEM_IMAGES] ?? []], function (Message $mail) use ($message): void {
                $mail->to((string) $message->recipient->email)->subject((string) $message->subject);
                $mail->getHeaders()->addTextHeader('X-Vani-Notification', $message->idempotencyKey);
            });
        } catch (TransportExceptionInterface $exception) {
            return SendResult::retryable('mail: '.$exception->getMessage());
        }

        return SendResult::sent();
    }
}
