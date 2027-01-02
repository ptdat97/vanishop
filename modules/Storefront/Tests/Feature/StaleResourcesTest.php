<?php

/*
| ADR-065: webhook làm mới cache gửi tên tài nguyên Storefront API (đoạn đầu đường dẫn), không gửi tag nội bộ hay id plugin.
*/

use Modules\Extension\Contracts\PluginDirectory;
use Modules\Storefront\Application\Headless\StaleResources;

beforeEach(function () {
    $plugins = Mockery::mock(PluginDirectory::class);
    $plugins->allows('storefrontFeatures')->andReturn(['size_chart' => [], 'acme.notes' => []]);
    $plugins->allows('storefrontResources')->andReturnUsing(fn (string $id): ?array => ['acme.cards' => ['cards', 'products'], 'acme.pages' => ['notes', 'menus']][$id] ?? null);
    $this->of = fn (string ...$tags): array => new StaleResources($plugins)->of(array_values($tags));
});

it('đổi tag nội bộ thành tài nguyên', function (array $tags, array $resources) {
    expect(($this->of)(...$tags))->toBe($resources);
})->with([
    'sản phẩm: mọi nơi có thẻ sản phẩm, kể cả tính năng đang bật' => [['product:1', 'product:2'], ['products', 'categories', 'brands', 'collections', 'pages', 'menus', 'search', 'size-chart', 'x']],
    'builder và menu' => [['builder:home', 'menu:footer_1'], ['pages', 'menus']],
    'sitemap' => [['storefront:sitemap'], ['sitemap']],
    'tính năng khai nơi hiện' => [['acme.pages:note:5'], ['notes', 'menus']],
    'tính năng hiện trên thẻ sản phẩm' => [['acme.cards:all'], ['cards', 'products', 'categories', 'brands', 'collections', 'pages', 'menus', 'search', 'size-chart', 'x']],
    'cài đặt của plugin: thêm vỏ cửa hàng' => [['settings:acme.pages'], ['store', 'notes', 'menus']],
    'trang nội dung của plugin' => [['pages:content'], ['size-chart', 'x']],
    'loại trang luôn đi kèm tag dữ liệu' => [['pages:home'], []],
    'chỉ đổi số tồn' => [['stock:9'], []],
]);

it('không rõ nguồn thì làm mới tất cả', function (string $tag) {
    expect(($this->of)('menu:header', $tag))->toBe(['*']);
})->with(['*', 'settings:core', 'pages:api', 'path:abc', 'acme.unknown:1', 'settings:acme.unknown']);
