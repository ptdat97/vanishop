<?php

declare(strict_types=1);

namespace Modules\Payment\Application;

use Modules\Extension\Contracts\Extensions;
use Modules\Payment\Contracts\PaymentGateway;

/**
 * Cổng thanh toán theo mã, từ tag `vani.payment.gateways` — chỉ cổng có hiệu lực trong phạm vi hiện tại
 * (plugin cổng tắt thì cổng không có mặt).
 */
final class GatewayRegistry
{
    public const string TAG = PaymentGateway::TAG;

    public function __construct(private readonly Extensions $extensions) {}

    public function get(string $code): ?PaymentGateway
    {
        return $this->all()[$code] ?? null;
    }

    /**
     * @return array<string, PaymentGateway>
     */
    public function all(): array
    {
        return $this->extensions->implementations(self::TAG, PaymentGateway::class);
    }

    /** Cổng thu khi giao đầu tiên còn nhận giao dịch mới. */
    public function collectOnDelivery(): ?PaymentGateway
    {
        return array_find($this->all(), fn (PaymentGateway $gateway): bool => $gateway->capabilities()->collectsOnDelivery && $this->extensions->acceptsNewTransactions($gateway));
    }
}
