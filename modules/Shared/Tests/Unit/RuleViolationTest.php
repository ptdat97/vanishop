<?php

use Modules\Shared\Domain\BusinessRuleViolation;
use Modules\Shared\Domain\RuleViolation;

it('lỗi nghiệp vụ dùng sẵn (0.5.204): mã, thông điệp, status 4xx, chi tiết', function () {
    $error = RuleViolation::of('loyalty.not_enough_points', 'Không đủ điểm.', details: ['available' => 10]);

    expect($error)->toBeInstanceOf(BusinessRuleViolation::class)
        ->and([$error->errorCode(), $error->getMessage(), $error->status(), $error->details()])->toBe(['loyalty.not_enough_points', 'Không đủ điểm.', 422, ['available' => 10]])
        ->and(RuleViolation::of('loyalty.busy', 'Bận', 409)->status())->toBe(409);
});

it('từ chối mã không theo dạng phạm vi.lỗi và status ngoài 4xx', function () {
    expect(fn () => RuleViolation::of('Loyalty', 'x'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => RuleViolation::of('loyalty error', 'x'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => RuleViolation::of('loyalty.error', 'x', 500))->toThrow(InvalidArgumentException::class);
});
