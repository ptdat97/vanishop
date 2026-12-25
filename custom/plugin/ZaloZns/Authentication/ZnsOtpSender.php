<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Authentication;

use Illuminate\Support\Str;
use Modules\Shared\Contracts\Data\OtpPurpose;
use Modules\Shared\Contracts\Data\OtpRecipient;
use Modules\Shared\Contracts\OtpDeliveryFailed;
use Modules\Shared\Contracts\OtpSender;
use Plugin\ZaloZns\Connection\ZaloAccount;
use Plugin\ZaloZns\Connection\ZaloSettings;
use Plugin\ZaloZns\Messaging\MessageSender;
use Plugin\ZaloZns\Persistence\Message;

/**
 * Đưa mã xác thực tới số Zalo của khách. Core sinh, băm và kiểm mã; ở đây chỉ gửi, mã không được ghi ra bất kỳ đâu.
 */
final class ZnsOtpSender implements OtpSender
{
    /** Tên tham số cố định của mẫu loại OTP ở Zalo. */
    private const string PARAM = 'otp';

    public function __construct(
        private readonly MessageSender $sender,
        private readonly ZaloAccount $account,
        private readonly ZaloSettings $settings,
    ) {}

    public function channel(): string
    {
        return 'zns';
    }

    public function priority(): int
    {
        return 60;
    }

    public function isAvailable(OtpRecipient $recipient): bool
    {
        return $recipient->phone !== '' && $this->settings->otpEnabled() && $this->settings->otpTemplateId() !== '' && $this->account->connected();
    }

    public function send(OtpRecipient $recipient, string $code, OtpPurpose $purpose): ?string
    {
        $reply = $this->sender->send(
            Message::OTP, $recipient->phone, $this->settings->otpTemplateId(), [self::PARAM => $code], 'otp'.Str::lower((string) Str::ulid()),
        )['reply'];
        if ($reply?->ok !== true) {
            throw new OtpDeliveryFailed((string) $reply?->error);
        }

        return $reply->text('msg_id');
    }
}
