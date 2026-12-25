<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

use Modules\Shared\Contracts\Data\OtpPurpose;
use Modules\Shared\Contracts\Data\OtpRecipient;

/**
 * Extension point: kênh gửi mã một lần, dùng chung cho khách và nhân viên. Core có `email` (khi có email) và `log` (chỉ dev);
 * kênh tới số điện thoại là plugin. Kênh `isAvailable()` được thử theo `priority()` giảm dần; kênh ném `OtpDeliveryFailed` thì
 * chuyển sang kênh kế tiếp. Core sinh, băm và kiểm mã; kênh chỉ gửi và không được ghi mã ra log hay lưu lại.
 */
#[PluginApi]
interface OtpSender
{
    public const string TAG = 'vani.otp.senders';

    public function channel(): string;

    /** Số lớn hơn được thử trước (kênh tới SĐT nên cao hơn email). */
    public function priority(): int;

    public function isAvailable(OtpRecipient $recipient): bool;

    /**
     * @return string|null mã tin ở nhà cung cấp, để đối chiếu
     *
     * @throws OtpDeliveryFailed không gửi được — Core thử kênh có priority thấp hơn
     */
    public function send(OtpRecipient $recipient, string $code, OtpPurpose $purpose): ?string;
}
