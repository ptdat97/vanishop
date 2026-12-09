<?php

declare(strict_types=1);

namespace Modules\Checkout\Application\Calculators;

use Illuminate\Support\Facades\Log;
use Modules\Checkout\Contracts\Data\Fee;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\Data\TotalsLine;
use Modules\Checkout\Contracts\FeeProvider;
use Modules\Checkout\Contracts\TotalsCalculator;
use Modules\Extension\Contracts\Extensions;

/**
 * Bước `fees` (600, sau phí giao, trước thuế): gom phí của mọi FeeProvider đang bật, bỏ phí sai (≤ 0, khác tiền tệ,
 * dòng không có, trùng mã trên cùng dòng của cùng plugin) và ghi log. Provider lỗi → bỏ phí của provider đó.
 * Thuế của phí tính ở {@see TaxStage}.
 */
final class FeeStage implements TotalsCalculator
{
    public const int PRIORITY = 600;

    public function __construct(private readonly Extensions $extensions) {}

    public function code(): string
    {
        return 'fees';
    }

    public function priority(): int
    {
        return self::PRIORITY;
    }

    public function calculate(TotalsContext $context): TotalsContext
    {
        $lineKeys = array_flip(array_map(fn (TotalsLine $line): int => $line->key, $context->lines));
        $fees = [];
        $seen = [];
        foreach ($this->extensions->tagged(FeeProvider::TAG) as $provider) {
            if (! $provider instanceof FeeProvider) {
                continue;
            }
            $source = $this->extensions->ownerOf($provider) ?? 'core';
            $provided = $this->extensions->call($provider, fn (): array => $provider->fees($context), [], 'checkout.fees');
            foreach (is_array($provided) ? $provided : [] as $fee) {
                $problem = match (true) {
                    ! $fee instanceof Fee => 'not_a_fee',
                    $fee->amount->currency->code !== $context->currencyCode => 'currency',
                    $fee->amount->amount <= 0 => 'amount',
                    $fee->lineKey !== null && ! isset($lineKeys[$fee->lineKey]) => 'line',
                    trim($fee->code) === '' || trim($fee->label) === '' => 'code',
                    isset($seen[$source][$fee->lineKey ?? 0][$fee->code]) => 'duplicate',
                    default => null,
                };
                if ($problem !== null) {
                    Log::warning('Totals fees: bỏ phí không hợp lệ.', ['plugin' => $source, 'problem' => $problem, 'code' => $fee instanceof Fee ? $fee->code : null]);

                    continue;
                }
                $seen[$source][$fee->lineKey ?? 0][$fee->code] = true;
                $fees[] = $fee->withSource($source);
            }
        }

        return $context->withFees($fees);
    }
}
