<?php

use Modules\Shared\Domain\Money\Currency;
use Modules\Shared\Domain\Money\CurrencyMismatch;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Domain\Money\UnsupportedCurrency;
use Modules\Shared\Support\MoneyFormatter;

it('cộng trừ nhân trên cùng tiền tệ', function () {
    $money = Money::vnd(159_000)->add(Money::vnd(1_000))->subtract(Money::vnd(10_000))->multiply(3);

    expect($money->amount)->toBe(450_000)
        ->and($money->currency->code)->toBe('VND');
});

it('không cho tính toán khác tiền tệ', function () {
    Money::vnd(1_000)->add(Money::of(100, 'USD'));
})->throws(CurrencyMismatch::class);

it('từ chối mã không phải tiền tệ ISO 4217 đang lưu hành', function (string $code) {
    Currency::of($code);
})->with(['XYZ', 'XAU', 'US', 'D A', ''])->throws(UnsupportedCurrency::class);

it('số chữ số phần lẻ theo ISO 4217', function (string $code, int $exponent) {
    expect(Currency::of($code)->exponent)->toBe($exponent);
})->with([['VND', 0], ['JPY', 0], ['USD', 2], ['eur', 2], ['KWD', 3]]);

it('mọi tiền tệ dựng được từ mã, không trùng', function () {
    $codes = Currency::codes();
    expect(array_map(fn (string $code): string => Currency::of($code)->code, $codes))->toBe($codes)
        ->and(array_unique($codes))->toHaveCount(count($codes))
        ->and(array_diff(array_keys(Currency::unusualExponents()), $codes))->toBe([]);
});

it('tính phần trăm bằng basis points và làm tròn half-up', function (int $amount, int $basisPoints, int $expected) {
    expect(Money::vnd($amount)->percentage($basisPoints)->amount)->toBe($expected);
})->with([
    '10% của 159.000' => [159_000, 1_000, 15_900],
    '12,5% của 99.999 làm tròn lên' => [99_999, 1_250, 12_500],
    '0,5 ₫ làm tròn xa 0' => [1, 5_000, 1],
    'số âm làm tròn xa 0' => [-1, 5_000, -1],
]);

it('hỗ trợ làm tròn half-even và towards-zero', function () {
    expect(Money::vnd(5)->percentage(5_000, RoundingMode::HalfEven)->amount)->toBe(2)
        ->and(Money::vnd(7)->percentage(5_000, RoundingMode::HalfEven)->amount)->toBe(4)
        ->and(Money::vnd(19)->percentage(5_000, RoundingMode::TowardsZero)->amount)->toBe(9);
});

it('làm tròn đến bước 1.000 ₫', function () {
    expect(Money::vnd(159_499)->roundToStep(1_000)->amount)->toBe(159_000)
        ->and(Money::vnd(159_500)->roundToStep(1_000)->amount)->toBe(160_000);
});

it('phân bổ theo largest remainder, phần dư cho phần có số lẻ lớn nhất', function () {
    $parts = Money::vnd(10_001)->allocate([1, 2, 1]);

    expect(array_map(fn (Money $m) => $m->amount, $parts))->toBe([2_500, 5_001, 2_500]);
});

it('phân bổ luôn bảo toàn tổng', function (int $amount, array $weights) {
    $parts = Money::vnd($amount)->allocate($weights);

    expect(array_sum(array_map(fn (Money $m) => $m->amount, $parts)))->toBe($amount)
        ->and($parts)->toHaveCount(count($weights));
})->with([
    [100, [1, 1, 1]],
    [-50_000, [3, 7]],
    [7, [0, 5, 5]],
    [1_234_567, [13, 29, 1, 57]],
    [0, [1, 2]],
]);

it('từ chối trọng số không hợp lệ', function (array $weights) {
    Money::vnd(100)->allocate($weights);
})->with([[[]], [[0, 0]], [[1, -1]]])->throws(InvalidArgumentException::class);

it('định dạng tiền theo cấu hình (kiểu Việt Nam); mặc định trung lập', function () {
    expect((new MoneyFormatter)->format(Money::vnd(1_250_000)))->toBe('1,250,000 VND');

    $formatter = new MoneyFormatter('.', ',', ['VND' => '₫', 'USD' => '$']);

    expect($formatter->format(Money::vnd(1_250_000)))->toBe('1.250.000 ₫')
        ->and($formatter->format(Money::vnd(-5_000)))->toBe('-5.000 ₫')
        ->and($formatter->format(Money::of(1_250, 'USD')))->toBe('12,50 $')
        ->and($formatter->toArray(Money::vnd(159_000)))->toBe(['amount' => 159_000, 'currency' => 'VND', 'formatted' => '159.000 ₫'])
        ->and($formatter->number(1_250_000))->toBe('1.250.000')
        ->and($formatter->number(-1_230))->toBe('-1.230')
        ->and((new MoneyFormatter)->number(1_250_000))->toBe('1,250,000');
});

it('quy tắc định dạng cho client khớp cấu hình; tiền tệ thiếu ký hiệu in mã', function () {
    $formatter = new MoneyFormatter('.', ',', ['VND' => '₫']);

    expect($formatter->rules('VND'))->toBe(['currency' => 'VND', 'exponent' => 0, 'thousandsSeparator' => '.', 'decimalSeparator' => ',', 'symbol' => '₫', 'symbolFirst' => false, 'compactUnits' => ['K', 'M', 'B']])
        ->and($formatter->rules('USD'))->toMatchArray(['exponent' => 2, 'symbol' => 'USD']);
});

it('số rút gọn cho dashboard: nghìn/triệu/tỷ theo ngôn ngữ, một chữ số thập phân, làm tròn sang đơn vị lớn hơn', function () {
    $formatter = new MoneyFormatter('.', ',', ['VND' => '₫'], ['vi' => ['N', 'Tr', 'Tỷ'], 'en' => ['K', 'M', 'B']]);

    expect($formatter->compact(950, 'vi'))->toBe('950')
        ->and($formatter->compact(1_250, 'vi'))->toBe('1,3 N')
        ->and($formatter->compact(2_400_000, 'vi'))->toBe('2,4 Tr')
        ->and($formatter->compact(2_000_000, 'vi'))->toBe('2 Tr')
        ->and($formatter->compact(999_950, 'vi'))->toBe('1 Tr')
        ->and($formatter->compact(1_200_000_000, 'vi'))->toBe('1,2 Tỷ')
        ->and($formatter->compact(-1_500, 'en'))->toBe('-1,5 K')
        ->and($formatter->compact(3_000, 'fr'))->toBe('3 K')
        ->and($formatter->compactMoney(Money::vnd(2_400_000), 'vi'))->toBe('2,4 Tr ₫');
});
