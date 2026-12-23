<?php

declare(strict_types=1);

namespace Modules\Ordering\Testing;

use Closure;
use Modules\Ordering\Contracts\OrderReasonLabels;

/** Contract test cho OrderReasonLabels: có mã, mã dạng máy, nhãn là chữ đã dịch (không trống, không phải khoá dịch hay chính mã đó). */
final class OrderReasonLabelsContract
{
    /** @param  Closure(): OrderReasonLabels  $labels */
    public static function define(string $label, Closure $labels): void
    {
        describe("OrderReasonLabels contract: {$label}", function () use ($labels): void {
            it('mã hợp lệ, nhãn đã dịch', function () use ($labels): void {
                $all = $labels()->labels();
                expect($all)->not->toBeEmpty();
                foreach ($all as $code => $text) {
                    expect($code)->toMatch('/^[a-z0-9._-]+$/');
                    expect(trim($text))->not->toBe('');
                    expect($text)->not->toBe($code);
                    expect($text)->not->toContain('::');
                }
            });
        });
    }
}
