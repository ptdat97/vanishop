<?php

use Modules\Extension\Application\Storefront\StorefrontApiDocument;
use Modules\Extension\Testing\StorefrontApiSurface;

require_once __DIR__.'/../plugins.php';
require_once __DIR__.'/plugin-api.php';

/*
| Bề mặt hợp đồng Storefront API v1 (ADR-044, stabilization S0.3): mọi thao tác, mã trạng thái và từng trường của
| response (kiểu, bắt buộc, enum — đã giải `$ref`) trong docs/api/openapi/storefront-v1.json được chụp vào
| storefront-api.snapshot. StorefrontApiContractTest giữ code khớp OpenAPI; test này giữ OpenAPI không đổi âm thầm.
|
| Đổi hợp đồng → test đỏ. Khi thay đổi là có chủ đích:
|   1. xếp loại (thêm trường/thao tác = minor; xoá, đổi kiểu, thêm bắt buộc ở đầu vào = phá vỡ — với 0.x: tăng số giữa),
|      tăng `vanishop.version` và ghi docs/04-extension/CHANGELOG-extension.md
|   2. chạy lại với VANI_UPDATE_API_SNAPSHOT=1 để ghi snapshot mới
*/

/** @return list<string> bề mặt của Core và plugin hệ thống; plugin tuỳ chọn kiểm ở repo `vanishop-plugins` (ADR-065). */
function storefrontApiSurface(): array
{
    return StorefrontApiSurface::lines(StorefrontApiDocument::compose(base_path(), bundledPluginPaths()));
}

it('bề mặt hợp đồng Storefront API khớp snapshot; đổi hợp đồng phải tăng version và ghi CHANGELOG', function () {
    $snapshot = __DIR__.'/storefront-api.snapshot';
    $version = (string) config('vanishop.version');
    $surface = implode("\n", storefrontApiSurface())."\n";
    $recorded = is_file($snapshot) ? (string) file_get_contents($snapshot) : '';
    [$recordedHeader, $recordedSurface] = array_pad(explode("\n", $recorded, 2), 2, '');

    if (getenv('VANI_UPDATE_API_SNAPSHOT') === '1' || $recorded === '') {
        if ($recorded !== '' && $recordedSurface !== $surface && ! contractStageIsDev()) {
            expect($recordedHeader)->not->toBe("Storefront API v1 — VaniShop {$version}", 'Hợp đồng đổi: tăng vanishop.version trước khi ghi snapshot');
        }
        file_put_contents($snapshot, "Storefront API v1 — VaniShop {$version}\n".$surface);
        [$recordedHeader, $recordedSurface] = explode("\n", (string) file_get_contents($snapshot), 2);
    }

    expect($recordedSurface)->toBe($surface, 'Hợp đồng Storefront API đổi: tăng version, ghi CHANGELOG-extension, chạy lại với VANI_UPDATE_API_SNAPSHOT=1');

    $changedIn = substr($recordedHeader, strlen('Storefront API v1 — VaniShop '));
    expect(str_contains((string) file_get_contents(base_path('docs/04-extension/CHANGELOG-extension.md')), "## {$changedIn} "))
        ->toBeTrue("CHANGELOG-extension thiếu mục cho version {$changedIn} — nơi ghi thay đổi hợp đồng");
});
