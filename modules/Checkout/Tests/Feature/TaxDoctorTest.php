<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Application\Tax\ConfiguredTaxCalculator;
use Modules\Checkout\Application\Tax\NoTax;
use Modules\Extension\Application\Plugins\PluginDoctor;
use Modules\Shared\Contracts\Settings;
use Tests\Support\SampleMarket\SampleMarket;

require_once __DIR__.'/../../../Catalog/Tests/Feature/CatalogTestHelpers.php';

/*
| Plugin thuế không tự cài (ADR-064): quên bật thì đơn không có VAT, nên vani:plugin:doctor phải báo.
*/

beforeEach(function () {
    $this->warnings = fn (): array => collect(app(PluginDoctor::class)->diagnose())->where('code', 'tax_calculator_inactive')->values()->all();
    $this->choose = fn (string $setting, string $code) => T::seed(fn () => app(Settings::class)->set('core', $setting, $code));
});

it('doctor cảnh báo khi cách tính thuế đã chọn không có plugin nào đang bật cung cấp', function () {
    expect(($this->warnings)())->toBe([]);

    SampleMarket::disable(app());

    expect(($this->warnings)())->toHaveCount(1)
        ->and(($this->warnings)()[0])->toMatchArray(['plugin' => 'core', 'level' => PluginDoctor::WARNING])
        ->and(($this->warnings)()[0]['message'])->toContain((string) config('vanishop.tax.calculator'));
});

it('cửa hàng chủ ý chọn không tính thuế thì không cảnh báo', function () {
    SampleMarket::disable(app());
    ($this->choose)(ConfiguredTaxCalculator::DOMESTIC, NoTax::CODE);

    expect(($this->warnings)())->toBe([]);
});

it('cảnh báo cả cách tính thuế của đơn quốc tế', function () {
    ($this->choose)(ConfiguredTaxCalculator::INTERNATIONAL, 'acme_export_tax');

    expect(($this->warnings)()[0]['message'])->toContain('acme_export_tax');
});
