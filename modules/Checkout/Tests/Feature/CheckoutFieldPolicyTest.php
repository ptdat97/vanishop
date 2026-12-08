<?php

use Modules\Checkout\Contracts\CheckoutFieldPolicy;
use Modules\Extension\Application\Checkout\CheckoutFieldRegistry;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Storefront\Http\Requests\CheckoutRequestForm;

/*
 * Kiểu trường và giới hạn `extra` ở checkout do Checkout sở hữu (CheckoutFieldPolicy). Extension chỉ đăng ký + lọc theo
 * trạng thái plugin; Storefront request form dùng cùng một nguồn giới hạn.
 */

it('kiểu trường và giới hạn checkout do Checkout sở hữu, không còn ở Extension registry', function () {
    expect(CheckoutFieldPolicy::TYPES)->toBe(['string', 'text', 'int', 'bool', 'select', 'date'])
        ->and(CheckoutFieldPolicy::MAX_PLUGINS)->toBe(10)
        ->and(CheckoutFieldPolicy::MAX_FIELDS_PER_PLUGIN)->toBe(20);

    $registry = new ReflectionClass(CheckoutFieldRegistry::class);
    expect($registry->hasConstant('TYPES'))->toBeFalse()
        ->and($registry->hasConstant('MAX_FIELDS'))->toBeFalse();
});

it('CheckoutFieldPolicy::supported() chỉ giữ kiểu được nhập ở checkout', function () {
    $fields = [
        FieldDefinition::string('a', 'A'),
        FieldDefinition::media('img', 'Ảnh'),
        FieldDefinition::repeater('rows', 'Dòng', [FieldDefinition::string('x', 'X')]),
        FieldDefinition::date('d', 'Ngày'),
    ];

    expect(CheckoutFieldPolicy::supported($fields))->toHaveCount(2);
});

it('request form checkout dùng cùng nguồn giới hạn với CheckoutFieldPolicy', function () {
    $rules = (new CheckoutRequestForm)->rules();

    expect($rules['extra'])->toContain('max:'.CheckoutFieldPolicy::MAX_PLUGINS)
        ->and($rules['extra.*'])->toContain('max:'.CheckoutFieldPolicy::MAX_FIELDS_PER_PLUGIN);
});
