<?php

use Illuminate\Http\UploadedFile;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Storefront\Application\Menus\MenuRepository;

require_once __DIR__.'/../../modules/Catalog/Tests/Feature/CatalogTestHelpers.php';

/*
| Admin → Giao diện → Menu, vị trí "Menu di động": mục cấp 1 gắn banner (không cần mega-menu) và chữ riêng cho huy hiệu.
*/

it('sửa chữ huy hiệu và thêm banner cho mục cấp 1 của menu di động rồi lưu nháp', function () {
    $media = T::seed(fn () => app(MediaLibrary::class)->store(UploadedFile::fake()->image('banner.jpg', 800, 400)));
    $menus = app(MenuRepository::class);
    $menus->saveDraft('mobile', [[
        'id' => 'outlet', 'link' => null, 'label' => ['vi' => 'Outlet'], 'badge' => 'sale',
        'banners' => [['id' => 'b1', 'image_media_id' => $media->id, 'link' => null, 'label' => ['vi' => 'Thu Đông']]],
    ]]);
    $this->actingAs(T::staff(['admin.access', 'storefront.manage']), 'staff');

    $page = visit('/admin/storefront/menus?location=mobile')
        ->click('[data-menu-item="outlet"] button[aria-expanded]')
        ->assertVisible('[data-menu-banners]')
        // Vị trí có banner: cấp 1 không còn ô ảnh riêng.
        ->assertDontSee('Ảnh banner menu di động')
        ->fill(':nth-match(input[maxlength="12"], 1)', '-70%')
        ->assertSeeIn('[data-menu-item="outlet"]', '-70%')
        ->click('[data-menu-banners] > button')
        ->assertSee('Banner 2');
    $page->screenshot(filename: 'admin-mobile-menu-editor');
    $page->click(':nth-match([data-menu-banners] .mb-3 > button.text-red-600, 2)')
        ->assertDontSee('Banner 2')
        ->click('Lưu nháp')
        ->assertSee('Đã lưu')
        ->assertNoJavaScriptErrors();

    expect($menus->state('mobile')['draft'][0])->toMatchArray(['badge' => 'sale', 'badge_label' => ['vi' => '-70%']])
        ->and($menus->state('mobile')['draft'][0]['banners'])->toHaveCount(1);
});
