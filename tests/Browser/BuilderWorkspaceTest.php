<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as Catalog;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Application\Builder\BuilderEngine;
use Plugin\StorefrontExtras\StorefrontExtrasServiceProvider;

require_once __DIR__.'/../../modules/Catalog/Tests/Feature/CatalogTestHelpers.php';

it('sửa repeater, xem trước trên viewport desktop và nhập bố cục vào bản nháp', function () {
    $this->actingAs(Catalog::staff(['admin.access', 'storefront.manage']), 'staff');
    Catalog::seed(function () {
        app()->register(StorefrontExtrasServiceProvider::class);
        app(Settings::class)->set('core', 'storefront.builder.home', [
            ['type' => 'extras_features', 'config' => ['items' => [['icon' => 'truck', 'title' => 'Giao nhanh']]]],
        ]);
    });

    $page = visit(route('admin.storefront.builder.edit', absolute: false));
    $page->click('[data-block-toggle="0"]')
        ->click('Thêm mục')
        ->type('[data-builder-repeater] input[type="text"] >> nth=2', 'Cam kết trong bản nháp')
        ->click('Nhân bản')
        ->assertPresent('[data-block-toggle="1"]')
        ->click('Xem trước responsive')
        ->assertVisible('[data-builder-preview-frame]')
        ->assertScript('document.querySelector("[data-builder-preview-frame]").style.width', '390px')
        ->assertScript('document.querySelector("[data-builder-preview-frame]").srcdoc.includes("Cam kết trong bản nháp")')
        ->click('Desktop')
        ->assertScript('document.querySelector("[data-builder-preview-frame]").style.width', '1280px')
        ->keys('[role="dialog"]', 'Escape');

    $disk = Storage::fake('local');
    $disk->put('layout.json', json_encode(['version' => 1, 'blocks' => [
        ['type' => 'rich_text', 'config' => ['body' => '<p>Bố cục tái sử dụng</p>']],
    ]], JSON_THROW_ON_ERROR));
    $page->attach('input[type="file"]', $disk->path('layout.json'))
        ->assertSee('Thay các block trong bản nháp hiện tại')
        ->click('[role="alertdialog"] button[type="submit"]')
        ->assertVisible('[data-block="rich_text"]')
        ->assertMissing('[data-block="extras_features"]')
        ->assertNoJavaScriptErrors();

    expect(app(BuilderEngine::class)->blocks()[0]['type'])->toBe('extras_features');
});

it('slideshow chọn một nguồn ảnh theo viewport khi tải trang', function (int $width, string $source) {
    [$desktop, $mobile] = Catalog::seed(function (): array {
        app()->register(StorefrontExtrasServiceProvider::class);
        $desktop = app(MediaLibrary::class)->store(UploadedFile::fake()->image('slide-desktop.jpg', 1536, 850));
        $mobile = app(MediaLibrary::class)->store(UploadedFile::fake()->image('slide-mobile.jpg', 768, 1000));
        app(BuilderEngine::class)->save([['type' => 'extras_slideshow', 'config' => ['slides' => [
            ['media' => $desktop->id, 'media_mobile' => $mobile->id, 'title' => 'Bộ sưu tập mới',
                'text' => 'Thiết kế cho mỗi ngày.', 'link' => '/tim-kiem', 'label' => 'Khám phá'],
        ]]]]);

        return [$desktop->checksum, $mobile->checksum];
    });

    $expected = $source === 'mobile' ? $mobile : $desktop;
    $unused = $source === 'mobile' ? $desktop : $mobile;
    $ratio = $source === 'mobile' ? '4 / 5' : '16 / 9';

    $page = visit('/robots.txt')->resize($width, 850)->navigate('/?picture-test='.$width);

    $page->assertScript(<<<JS
        (() => {
            const img = document.querySelector('[data-extras-slideshow] picture img');
            return img !== null && img.complete && img.naturalWidth > 0 && img.currentSrc.includes('{$expected}');
        })()
        JS, true)
        ->assertNoJavaScriptErrors();

    $page->assertScript("performance.getEntriesByType('resource').some(entry => entry.name.includes('{$unused}'))", false);
    $page->assertScript(<<<JS
        (() => {
            const { width, height } = document.querySelector('[data-extras-slideshow] picture img').getBoundingClientRect();
            return Math.abs(width - height * ({$ratio})) < 1;
        })()
        JS, true);
    $page->assertScript(<<<'JS'
        (() => {
            const { left, right } = document.querySelector('[data-extras-slideshow]').getBoundingClientRect();
            const main = document.getElementById('main-content');
            const gutter = parseFloat(getComputedStyle(main).paddingInlineStart);
            return Math.abs(left - gutter) < 1 && Math.abs(right - (document.documentElement.clientWidth - gutter)) < 1;
        })()
        JS, true);
    $page->assertScript(<<<'JS'
        (() => {
            const caption = document.querySelector('[data-extras-slideshow] figcaption');
            const casing = (selector) => getComputedStyle(caption.querySelector(selector)).textTransform;
            const heading = getComputedStyle(caption.querySelector('h2'));
            const panel = getComputedStyle(document.getElementById('vani-search-drawer-title'));
            const tracking = (style) => parseFloat(style.letterSpacing) / parseFloat(style.fontSize);
            return casing('h2') === 'none' && casing('p') === 'none' && casing('a') === 'uppercase'
                && heading.fontFamily.includes('Anivele')
                && Math.abs(tracking(heading) - 0.015) < 0.001
                && Math.abs(tracking(panel) - 0.16) < 0.001
                && parseFloat(heading.fontSize) > parseFloat(panel.fontSize)
                && Number(heading.fontWeight) < Number(panel.fontWeight);
        })()
        JS, true);
})->with(['mobile' => [390, 'mobile'], 'trước breakpoint' => [767, 'mobile'], 'desktop' => [768, 'desktop'], 'desktop rộng' => [1440, 'desktop']]);
