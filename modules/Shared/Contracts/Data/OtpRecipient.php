<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts\Data;

use Modules\Shared\Contracts\PluginApi;

/** Nơi nhận mã một lần. Chỉ có `phone` khi mã phải chứng minh người nhập giữ số điện thoại đó. */
#[PluginApi]
final readonly class OtpRecipient
{
    public function __construct(
        /** E.164; chuỗi rỗng khi chỉ liên hệ được qua email. */
        public string $phone,
        public ?string $email = null,
        public ?string $fullName = null,
    ) {}
}
