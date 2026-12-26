<?php

declare(strict_types=1);

namespace Modules\Payment\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Shared\Contracts\PluginApi;

/**
 * Khoản thanh toán có hướng dẫn cho khách tự trả (vd. tài khoản nhận chuyển khoản), đọc bằng `Payments::view()`. Phát lại
 * khi khoản đó được khởi tạo lại, nên listener phải chống trùng theo `paymentPublicId`.
 */
#[PluginApi]
final readonly class PaymentInstructed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $paymentId, public int $orderId, public string $gatewayCode, public string $paymentPublicId) {}
}
