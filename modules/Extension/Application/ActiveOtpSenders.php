<?php

declare(strict_types=1);

namespace Modules\Extension\Application;

use Modules\Extension\Contracts\Extensions;
use Modules\Shared\Contracts\OtpSender;
use Modules\Shared\Contracts\OtpSenders;

final class ActiveOtpSenders implements OtpSenders
{
    public function __construct(private readonly Extensions $extensions) {}

    public function active(): array
    {
        return array_values(array_filter($this->extensions->tagged(OtpSender::TAG), fn (object $sender): bool => $sender instanceof OtpSender));
    }
}
