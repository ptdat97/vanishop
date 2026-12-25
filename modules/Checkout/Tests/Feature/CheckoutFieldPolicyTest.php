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

it('onlyWhen() giữ nguyên khai báo và chỉ nhận ô bool luôn hiện của cùng plugin', function () {
    $field = FieldDefinition::int('floor', 'Tầng', required: true, help: 'Gợi ý', min: 1, max: 9);
    expect((array) $field->onlyWhen('lift'))->toBe([...(array) $field, 'showWhen' => 'lift']);

    $register = fn (FieldDefinition ...$fields) => fn () => (new CheckoutFieldRegistry)->register('acme.lift', array_values($fields));
    $lift = FieldDefinition::bool('lift', 'Có thang máy');
    expect($register($lift, $field->onlyWhen('lift')))->not->toThrow(InvalidArgumentException::class)
        ->and($register($field->onlyWhen('lift')))->toThrow(InvalidArgumentException::class)
        ->and($register(FieldDefinition::string('lift', 'Thang máy'), $field->onlyWhen('lift')))->toThrow(InvalidArgumentException::class)
        ->and($register($lift, FieldDefinition::bool('big', 'Hàng lớn')->onlyWhen('lift'), $field->onlyWhen('big')))->toThrow(InvalidArgumentException::class);
});

it('request form checkout dùng cùng nguồn giới hạn với CheckoutFieldPolicy', function () {
    $rules = (new CheckoutRequestForm)->rules();

    expect($rules['extra'])->toContain('max:'.CheckoutFieldPolicy::MAX_PLUGINS)
        ->and($rules['extra.*'])->toContain('max:'.CheckoutFieldPolicy::MAX_FIELDS_PER_PLUGIN);
});
