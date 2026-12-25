<?php

use Modules\Extension\Domain\Plugin\InvalidManifest;
use Modules\Extension\Domain\Plugin\PluginManifest;

$valid = [
    'id' => 'vani.sample-pay', 'name' => ['vi' => 'SamplePay', 'en' => 'SamplePay'], 'version' => '1.0.0',
    'kind' => 'payment_gateway', 'provider' => 'Plugin\\SamplePay\\SamplePayServiceProvider',
    'requires' => ['vanishop' => '^0.1', 'plugins' => ['vani.base' => '^1.0']],
    'scopes' => ['legal_entity', 'brand'],
];

it('đọc manifest hợp lệ', function () use ($valid) {
    $manifest = PluginManifest::fromArray($valid, '/p');

    expect($manifest->id)->toBe('vani.sample-pay')
        ->and($manifest->requiresCore)->toBe('^0.1')
        ->and($manifest->requiresPlugins)->toBe(['vani.base' => '^1.0'])
        ->and($manifest->displayName('en'))->toBe('SamplePay')
        ->and($manifest->conflicts)->toBe([]);
});

it('từ chối manifest sai', function (array $override, string $reason) use ($valid) {
    expect(fn () => PluginManifest::fromArray(array_merge($valid, $override), '/p'))
        ->toThrow(InvalidManifest::class, $reason);
})->with([
    'id sai dạng' => [['id' => 'SamplePay'], 'vendor.name'],
    'version không semver' => [['version' => '1.0'], 'SemVer'],
    'thiếu requires.extension_api (và requires.vanishop)' => [['requires' => ['plugins' => []]], 'requires.extension_api'],
]);

it('từ chối manifest thiếu trường bắt buộc', function () use ($valid) {
    $data = $valid;
    unset($data['provider']);

    PluginManifest::fromArray($data, '/p');
})->throws(InvalidManifest::class, 'provider');

it('tên plugin: theo locale, tên chuỗi dùng cho mọi ngôn ngữ, thiếu thì tên đầu tiên', function () use ($valid) {
    expect(PluginManifest::fromArray([...$valid, 'name' => 'Cổng SamplePay'], '/p')->displayName('fr'))->toBe('Cổng SamplePay')
        ->and(PluginManifest::fromArray([...$valid, 'name' => ['vi' => 'Cổng', 'en' => 'Gateway']], '/p')->displayName('fr'))->toBe('Cổng')
        ->and(PluginManifest::fromArray([...$valid, 'name' => ['vi' => 'Cổng', 'en' => 'Gateway']], '/p')->displayName('en'))->toBe('Gateway');
});
