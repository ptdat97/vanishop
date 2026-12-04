<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Modules\Payment\Contracts\Data\PaymentView;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\MoneyFormatter;

final class PaymentPresenter
{
    public function __construct(private readonly MoneyFormatter $money) {}

    /**
     * @return array<string, mixed>
     */
    public function present(PaymentView $view): array
    {
        return [
            'id' => $view->publicId,
            'method' => $view->gatewayCode,
            'status' => $view->status,
            // Tiền theo quy ước chung {amount, currency, formatted} (0.5.157, G22).
            'amount' => $this->money->toArray(Money::of($view->amount, $view->currencyCode)),
            'expires_at' => $view->expiresAt,
            'action' => $view->action === null ? null : [
                'type' => $view->action->type->value,
                'url' => $view->action->url,
                'qr' => $view->action->qrPayload,
                'instructions' => $view->action->instructions === [] ? null : $view->action->instructions,
            ],
            'error' => $view->actionError,
            'retryable' => $view->retryable,
            'order' => ['id' => $view->orderPublicId, 'number' => $view->orderNumber],
        ];
    }
}
