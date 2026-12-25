<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature\Fixtures;

use Illuminate\Http\Request;
use Modules\Payment\Contracts\CallbackResponder;
use Modules\Payment\Contracts\Data\CallbackOutcome;
use Modules\Payment\Contracts\Data\GatewayCallback;
use Modules\Payment\Contracts\Data\GatewayCapabilities;
use Modules\Payment\Contracts\Data\PaymentContext;
use Modules\Payment\Contracts\Data\PaymentData;
use Modules\Payment\Contracts\Data\PaymentInitiation;
use Modules\Payment\Contracts\PaymentGateway;
use Modules\Payment\Contracts\ReceivesCallbacks;

/**
 * Cổng giả đòi phản hồi IPN theo định dạng riêng: luôn HTTP 200 kèm `code` (`CallbackResponder`). Phần còn lại như
 * `FakeOnlineGateway`.
 */
final class FakeRespondingGateway implements CallbackResponder, PaymentGateway, ReceivesCallbacks
{
    public function __construct(private readonly FakeOnlineGateway $gateway) {}

    public function code(): string
    {
        return 'fake_responding';
    }

    public function label(): string
    {
        return 'Cổng giả tự phản hồi';
    }

    public function capabilities(): GatewayCapabilities
    {
        return $this->gateway->capabilities();
    }

    public function isAvailable(PaymentContext $context): bool
    {
        return true;
    }

    public function initiate(PaymentData $payment): PaymentInitiation
    {
        return $this->gateway->initiate($payment);
    }

    public function verifyCallback(Request $request): GatewayCallback
    {
        return $this->gateway->verifyCallback($request);
    }

    public function callbackResponse(CallbackOutcome $outcome, ?GatewayCallback $callback): array
    {
        return ['status' => 200, 'body' => ['code' => $outcome->value, 'txn' => $callback?->gatewayTransactionId]];
    }
}
