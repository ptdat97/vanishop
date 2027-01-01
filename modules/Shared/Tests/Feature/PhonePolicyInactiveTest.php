<?php

use Illuminate\Support\Facades\Log;
use Modules\Extension\Application\Plugins\PluginDoctor;
use Modules\Shared\Support\Phones;
use Tests\Support\SampleMarket\SampleMarket;

/*
| Luật số điện thoại đã chọn thuộc plugin đang tắt: cửa hàng vẫn nhận số trong nước. Việc này xảy ra ở mỗi request nên không ghi log;
| vani:plugin:doctor báo một lần.
*/

beforeEach(function () {
    $this->warnings = fn (): array => collect(app(PluginDoctor::class)->diagnose())->where('code', 'phone_policy_inactive')->values()->all();
});

it('plugin của luật đã chọn tắt: vẫn đọc số trong nước, không ghi log, doctor cảnh báo', function () {
    expect(($this->warnings)())->toBe([]);
    SampleMarket::disable(app());
    Log::spy();

    expect(Phones::parse('0912 345 678')?->e164)->toBe('+84912345678');

    Log::shouldNotHaveReceived('warning');
    expect(($this->warnings)())->toHaveCount(1)
        ->and(($this->warnings)()[0])->toMatchArray(['plugin' => 'core', 'level' => PluginDoctor::WARNING])
        ->and(($this->warnings)()[0]['message'])->toContain((string) config('vanishop.locale.phone_policy'));
});

it('cửa hàng chọn luật quốc tế: không ghép mã nước, doctor không cảnh báo', function () {
    config(['vanishop.locale.phone_policy' => 'international']);
    SampleMarket::disable(app());

    expect(Phones::parse('0912345678'))->toBeNull()->and(($this->warnings)())->toBe([]);
});
