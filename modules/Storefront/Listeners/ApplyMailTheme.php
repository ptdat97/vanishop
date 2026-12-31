<?php

declare(strict_types=1);

namespace Modules\Storefront\Listeners;

use Illuminate\Mail\Events\MessageSending;
use Modules\Storefront\Application\Mail\MailTheme;
use Throwable;

/**
 * Email chỉ có chữ (tin đơn hàng, tài khoản, mã xác thực, thư nhân viên, tin của plugin) được thêm bản HTML theo giao diện cửa
 * hàng trước khi gửi; bản chữ giữ nguyên. Email đã có HTML thì không đụng tới. Dựng HTML lỗi thì vẫn gửi bản chữ.
 */
final class ApplyMailTheme
{
    public function __construct(private readonly MailTheme $theme) {}

    public function handle(MessageSending $event): void
    {
        $text = $event->message->getTextBody();
        if ($event->message->getHtmlBody() !== null || ! is_string($text) || trim($text) === '') {
            return;
        }

        try {
            $event->message->html($this->theme->html((string) $event->message->getSubject(), $text, (array) ($event->data['item_images'] ?? [])));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
