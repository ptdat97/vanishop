<?php

declare(strict_types=1);

namespace Modules\Extension\Application;

use Modules\Extension\Contracts\Extensions;
use Modules\Shared\Contracts\OtpSender;
use Modules\Shared\Contracts\OtpSenders;

/**
 * Kênh gửi mã đang có hiệu lực. Bản không gửi tin thật (`vanishop.live_delivery`) bỏ kênh của plugin; kênh của Core (email,
 * ghi log khi dev) giữ nguyên, email theo `.env`.
 */
final class ActiveOtpSenders implements OtpSenders
{
    public function __construct(private readonly Extensions $extensions) {}

    public function active(): array
    {
        $live = (bool) config('vanishop.live_delivery');

        return array_values(array_filter(
            $this->extensions->tagged(OtpSender::TAG),
            fn (object $sender): bool => $sender instanceof OtpSender && ($live || $this->extensions->ownerOf($sender) === null),
        ));
    }
}
