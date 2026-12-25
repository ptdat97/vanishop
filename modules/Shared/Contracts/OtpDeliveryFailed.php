<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

use RuntimeException;

/**
 * `OtpSender::send()` ném khi không gửi được (số không nhận được tin, nhà cung cấp lỗi…): Core thử kênh kế tiếp.
 */
#[PluginApi]
final class OtpDeliveryFailed extends RuntimeException {}
