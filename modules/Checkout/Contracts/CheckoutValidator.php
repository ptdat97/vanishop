<?php

declare(strict_types=1);

namespace Modules\Checkout\Contracts;

use Modules\Checkout\Contracts\Data\CheckoutIssue;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Checkout\Contracts\Data\Totals;
use Modules\Shared\Contracts\PluginApi;

/**
 * Extension point (tag `vani.checkout.validators`). Chạy trong transaction PlaceOrder, chỉ đọc.
 */
#[PluginApi]
interface CheckoutValidator
{
    /** Tag extension point: plugin đóng góp qua `contribute(CheckoutValidator::TAG, …)`. */
    public const string TAG = 'vani.checkout.validators';

    public function code(): string;

    /**
     * @return list<CheckoutIssue>
     */
    public function validate(CheckoutRequest $request, Totals $totals, bool $cartReady): array;
}
