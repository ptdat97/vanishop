<?php

declare(strict_types=1);

namespace Modules\Customer\Application\OtpSenders;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Modules\Shared\Contracts\Data\OtpPurpose;
use Modules\Shared\Contracts\Data\OtpRecipient;
use Modules\Shared\Contracts\OtpDeliveryFailed;
use Modules\Shared\Contracts\OtpSender;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Kênh OTP mặc định của Core: email đã lưu trên hồ sơ (khách chưa có email cần kênh của plugin).
 */
final class EmailOtpSender implements OtpSender
{
    public function channel(): string
    {
        return 'email';
    }

    public function priority(): int
    {
        return 10;
    }

    public function isAvailable(OtpRecipient $recipient): bool
    {
        return $recipient->email !== null && $recipient->email !== '';
    }

    public function send(OtpRecipient $recipient, string $code, OtpPurpose $purpose): ?string
    {
        try {
            // Thư riêng cho việc xoá tài khoản (L40): khách nhận ra ngay đây không phải mã đăng nhập.
            [$subject, $body] = $purpose === OtpPurpose::DeleteAccount
                ? ['customer::messages.delete_otp_subject', 'customer::messages.delete_otp_body']
                : ['customer::messages.otp_subject', 'customer::messages.otp_body'];
            Mail::raw(__($body, ['code' => $code]), function (Message $message) use ($recipient, $subject): void {
                $message->to((string) $recipient->email, $recipient->fullName)->subject(__($subject, ['store' => (string) config('app.name')]));
            });
        } catch (TransportExceptionInterface $exception) {
            // Để Core chuyển sang kênh OTP kế tiếp.
            throw new OtpDeliveryFailed('mail: '.$exception->getMessage(), previous: $exception);
        }

        return null;
    }
}
