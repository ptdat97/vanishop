<?php

use Illuminate\Support\Facades\Validator;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Shared\Contracts\Data\SettingDefinition;
use Modules\Shared\Contracts\Settings;

/*
| Kiểu trường `money` (FieldDefinition, SettingDefinition): số tiền nguyên minor unit, không âm — Admin nhập bằng ô tiền
| định dạng (MoneyInput), server kiểm và lưu như số nguyên.
*/

it('FieldDefinition::money: số nguyên không âm, giới hạn trên tuỳ chọn', function () {
    $field = FieldDefinition::money('price', 'Giá', required: true, max: 1_000_000);
    $passes = fn (mixed $value): bool => Validator::make(['price' => $value], ['price' => $field->rules()])->passes();

    expect($field->toArray()['type'])->toBe('money')
        ->and($passes(250_000))->toBeTrue()
        ->and($passes(0))->toBeTrue()
        ->and($passes(-1))->toBeFalse()
        ->and($passes(1_000_001))->toBeFalse()
        ->and($passes(null))->toBeFalse();
});

it('cài đặt kiểu money: lưu số nguyên, từ chối số âm và chữ', function () {
    app(Settings::class)->define(new SettingDefinition('test.plugin', 'fee', 'Phí', 'money', 30_000));
    $this->actingAs(T::staff(['admin.access', 'settings.manage']), 'staff');

    $this->put('/admin/settings', ['namespace' => 'test.plugin', 'values' => ['fee' => '-1']])->assertSessionHasErrors('values.fee');
    $this->put('/admin/settings', ['namespace' => 'test.plugin', 'values' => ['fee' => 'ba mươi']])->assertSessionHasErrors('values.fee');
    $this->put('/admin/settings', ['namespace' => 'test.plugin', 'values' => ['fee' => '45000']])->assertSessionHasNoErrors();

    expect(app(Settings::class)->get('test.plugin', 'fee'))->toBe(45_000);
});
