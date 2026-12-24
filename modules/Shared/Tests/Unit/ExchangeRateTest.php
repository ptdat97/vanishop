<?php

use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;

it('quy đổi hai chiều theo phần lẻ của từng tiền tệ, làm tròn nửa lên', function () {
    $rate = ExchangeRate::perUnit('USD', Money::vnd(25_400));

    expect($rate->rateMicros)->toBe(25_400_000_000)
        ->and($rate->unitAmount()->equals(Money::vnd(25_400)))->toBeTrue()
        ->and($rate->convert(Money::of(1_999, 'USD'))->equals(Money::vnd(507_746)))->toBeTrue()
        ->and($rate->convert(Money::vnd(500_000))->equals(Money::of(1_969, 'USD')))->toBeTrue()
        ->and($rate->convert(Money::of(-1_999, 'USD'))->amount)->toBe(-507_746);
});

it('không tràn số với tổng tiền lớn', function () {
    expect(ExchangeRate::perUnit('USD', Money::vnd(25_400))->convert(Money::of(100_000_000_000, 'USD'))->amount)->toBe(25_400_000_000_000);
});

it('từ chối tỷ giá không dương và tỷ giá giữa cùng một tiền tệ', function () {
    expect(fn () => ExchangeRate::perUnit('USD', Money::vnd(0)))->toThrow(InvalidArgumentException::class)
        ->and(fn () => ExchangeRate::perUnit('VND', Money::vnd(1)))->toThrow(InvalidArgumentException::class);
});

it('đọc và viết tỷ giá thập phân không mất phần lẻ', function (string $text, int $micros, string $written) {
    $rate = ExchangeRate::fromDecimal('IDR', 'VND', $text);
    expect($rate->rateMicros)->toBe($micros)->and($rate->decimal())->toBe($written);
})->with([['1.55', 1_550_000, '1.55'], ['25400', 25_400_000_000, '25400'], ['0.000001', 1, '0.000001'], ['18.90', 18_900_000, '18.9']]);

it('từ chối tỷ giá thập phân sai dạng', function (string $text) {
    ExchangeRate::fromDecimal('IDR', 'VND', $text);
})->with(['1e3', '-1', '1.1234567', '', '0'])->throws(InvalidArgumentException::class);
