<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Illuminate\Support\Facades\Lang;
use Modules\Payment\Contracts\Data\PaymentInitiation;
use Modules\Payment\Contracts\Data\PaymentView;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\MoneyFormatter;

final class PaymentPresenter
{
    public function __construct(private readonly MoneyFormatter $money, private readonly PaymentQrImage $qrImage) {}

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
                'qr_image' => $this->qrImage->src($view->action->qrPayload),
                'instructions' => $view->action->instructions === [] ? null : $view->action->instructions,
                // Nhãn theo ngôn ngữ của request cho từng khoá (G24); khoá ngoài bộ chuẩn → chính khoá.
                'instruction_labels' => $view->action->instructions === [] ? null : $this->instructionLabels(array_keys($view->action->instructions)),
            ],
            'error' => $view->actionError,
            'retryable' => $view->retryable,
            'switchable_to_cod' => $view->switchableToCod,
            'order' => ['id' => $view->orderPublicId, 'number' => $view->orderNumber],
        ];
    }

    /**
     * @param  list<string|int>  $keys
     * @return array<string, string>
     */
    private function instructionLabels(array $keys): array
    {
        $labels = [];
        foreach ($keys as $key) {
            $key = (string) $key;
            $labels[$key] = in_array($key, PaymentInitiation::INSTRUCTION_KEYS, true) && Lang::has("storefront::payment.{$key}")
                ? __("storefront::payment.{$key}")
                : $key;
        }

        return $labels;
    }
}
