<?php

declare(strict_types=1);

namespace Modules\Checkout\Testing;

use Closure;
use Modules\Checkout\Contracts\Data\Fee;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\Data\TotalsLine;
use Modules\Checkout\Contracts\FeeProvider;

/**
 * Contract test cho FeeProvider. Kiểm tra: chỉ trả Fee; số tiền > 0 cùng tiền tệ của giỏ; `lineKey` là dòng của giỏ;
 * mã + nhãn không rỗng, không trùng mã trên cùng dòng; không tự điền phần Core sở hữu (`source`, thuế); xác định.
 *
 *   FeeProviderContract::define('vani.engraving', fn () => app(EngravingFees::class), fn () => $contextCoDongKhac);
 */
final class FeeProviderContract
{
    /**
     * @param  Closure(): FeeProvider  $provider
     * @param  (Closure(): TotalsContext)|null  $context  ngữ cảnh làm phát sinh phí (vd. dòng có tuỳ chọn khắc tên)
     */
    public static function define(string $label, Closure $provider, ?Closure $context = null): void
    {
        $context ??= fn (): TotalsContext => Samples::totalsContext();

        describe("FeeProvider contract: {$label}", function () use ($provider, $context): void {
            it('trả phí hợp lệ cho giỏ, không tự điền nguồn/thuế, xác định', function () use ($provider, $context): void {
                $input = $context();
                $fees = $provider()->fees($input);
                $lineKeys = array_map(fn (TotalsLine $line): int => $line->key, $input->lines);

                expect($fees)->toBeArray();
                $seen = [];
                foreach ($fees as $fee) {
                    expect($fee)->toBeInstanceOf(Fee::class);
                    $slot = ($fee->lineKey ?? 0).':'.$fee->code;
                    expect($fee->code)->toMatch('/^[a-z][a-z0-9_.]*$/')
                        ->and(trim($fee->label))->not->toBe('')
                        ->and($fee->amount->currency->code)->toBe($input->currencyCode)
                        ->and($fee->amount->amount)->toBeGreaterThan(0)
                        ->and($fee->lineKey === null || in_array($fee->lineKey, $lineKeys, true))->toBeTrue()
                        ->and($fee->source)->toBeNull()
                        ->and($fee->tax)->toBeNull()
                        ->and(isset($seen[$slot]))->toBeFalse();
                    $seen[$slot] = true;
                }
                expect($provider()->fees($context()))->toEqual($fees);
            });
        });
    }
}
