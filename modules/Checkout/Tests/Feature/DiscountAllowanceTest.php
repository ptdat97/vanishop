<?php

use Modules\Checkout\Application\Calculators\GuardCalculator;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\Data\TotalsLine;
use Modules\Checkout\Contracts\DiscountAllowance;
use Modules\Pricing\Contracts\Data\DiscountCap;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\Money;

/** Giảm giá của một dòng 2 sản phẩm sau khi qua chốt chặn. */
function guardedDiscount(TotalsLine $line, int $discount): int
{
    $context = new TotalsContext(null, 'VND', [$line->withDiscount(Money::of($discount, 'VND'))], [], [], null, null, 0);

    return app(GuardCalculator::class)->calculate($context)->lines[0]->discount->amount;
}

it('DiscountAllowance trả đúng phần chốt chặn còn cho giảm', function (int $cap, int $price, ?int $compareAt, int $discount, int $remaining, int $limit) {
    app(Settings::class)->set('core', DiscountCap::SETTING, $cap);
    $line = new TotalsLine(1, 1, null, 1, 'SKU', 'Áo', [], null, 2, Money::of($price, 'VND'), $compareAt === null ? null : Money::of($compareAt, 'VND'), Money::of($price * 2, 'VND'), Money::of($discount, 'VND'));

    expect(app(DiscountAllowance::class)->remaining($line)->amount)->toBe($remaining)
        // Giảm thêm đúng số còn lại thì giữ nguyên tới giới hạn; thêm nữa thì bị cắt về giới hạn.
        ->and(guardedDiscount($line, $discount + $remaining))->toBe($limit)
        ->and(guardedDiscount($line, $discount + $remaining + 1_000))->toBe($limit);
})->with([
    'chưa giảm gì' => [50, 100_000, null, 0, 100_000, 100_000],
    'khuyến mãi đã giảm 40%' => [50, 100_000, null, 80_000, 20_000, 100_000],
    'đã giảm bằng giá 30%' => [50, 70_000, 100_000, 0, 40_000, 40_000],
    'giảm bằng giá đã quá trần' => [50, 40_000, 100_000, 0, 0, 0],
    'giảm giá dòng đã vượt trần' => [50, 100_000, null, 150_000, 0, 100_000],
    'không đặt trần: tới hết thành tiền dòng' => [100, 100_000, null, 30_000, 170_000, 200_000],
]);
