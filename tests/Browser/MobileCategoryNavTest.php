<?php

use Illuminate\Http\UploadedFile;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Storefront\Application\Menus\MenuRepository;

require_once __DIR__.'/../../modules/Catalog/Tests/Feature/CatalogTestHelpers.php';

/*
| Menu di động (tab danh mục): mở drawer → tải cây danh mục từ Storefront API, bấm danh mục cấp 1 đổi
| nội dung bên dưới, bấm danh mục cấp 2 mở tầng con; màn 375px không tràn ngang, không lỗi JS.
*/

beforeEach(function () {
    T::seed(function () {
        $beauty = Category::factory()->create(['slug' => 'my-pham', 'position' => 1]);
        $beauty->syncTranslations(['vi' => ['name' => 'Mỹ phẩm']]);
        $skincare = Category::factory()->childOf($beauty)->create(['slug' => 'cham-soc-da', 'position' => 1]);
        $skincare->syncTranslations(['vi' => ['name' => 'Chăm sóc da']]);
        Category::factory()->childOf($skincare)->create(['slug' => 'serum'])->syncTranslations(['vi' => ['name' => 'Serum']]);
        Category::factory()->childOf($beauty)->create(['slug' => 'nuoc-hoa', 'position' => 2])->syncTranslations(['vi' => ['name' => 'Nước hoa']]);

        $home = Category::factory()->create(['slug' => 'gia-dung', 'position' => 2]);
        $home->syncTranslations(['vi' => ['name' => 'Gia dụng']]);
        Category::factory()->childOf($home)->create(['slug' => 'noi-chao'])->syncTranslations(['vi' => ['name' => 'Nồi chảo']]);

        Category::factory()->create(['slug' => 'qua-tang', 'position' => 3])->syncTranslations(['vi' => ['name' => 'Quà tặng']]);
    });
});

it('mở menu di động: tab cấp 1, dòng cấp 2 mở tầng con rồi quay lại, đổi tab không tải lại trang', function () {
    $tab = fn (string $slug): string => '#vani-cnav-tab-'.mobileNavCategoryId($slug);
    $page = visit('/')->resize(375, 812);
    $page->click('[data-vani-mobile-menu-open]')
        ->assertVisible($tab('my-pham'))
        ->assertAttribute($tab('my-pham'), 'aria-selected', 'true')
        ->assertScript("document.activeElement.matches('[data-vani-drawer-close]')", true)
        // Cấp 2: mục có con là nút mở tầng con, mục không con là link; cấp 3 chỉ có ở tầng con.
        ->assertSeeIn($tab('my-pham').'-panel [data-cnav-open]', 'Chăm sóc da')
        ->assertSeeIn($tab('my-pham').'-panel a[href$="/danh-muc/nuoc-hoa"]', 'Nước hoa')
        ->assertSeeIn($tab('my-pham').'-panel a[href$="/danh-muc/my-pham"]', 'Xem tất cả Mỹ phẩm')
        ->assertDontSeeIn($tab('my-pham').'-panel', 'Serum')
        ->assertVisible('[data-cnav-footer] [data-vani-account]');

    $page->click($tab('my-pham').'-panel [data-cnav-open]')
        ->assertSeeIn('[data-cnav-back]', 'Chăm sóc da')
        ->assertVisible('[data-cnav-sub] a[href$="/danh-muc/serum"]')
        ->assertVisible('[data-cnav-sub] a[href$="/danh-muc/cham-soc-da"]')
        // Danh mục chưa có ảnh → chỉ chữ, không phải ô ảnh trống.
        ->assertMissing('[data-cnav-sub] [data-cnav-thumb]')
        ->assertMissing('[data-cnav-tab-strip]')
        ->assertMissing('[data-cnav-footer]')
        ->assertScript("document.activeElement.matches('[data-cnav-back]')", true)
        ->click('[data-cnav-back]')
        ->assertMissing('[data-cnav-sub]')
        ->assertScript("document.activeElement.matches('[data-cnav-open]')", true);

    // Đóng ở tầng con, mở lại thì về tầng gốc.
    $page->click($tab('my-pham').'-panel [data-cnav-open]')
        ->click('#vani-mobile-menu [data-vani-drawer-close]')
        ->click('[data-vani-mobile-menu-open]')
        ->assertVisible('[data-cnav-tab-strip]')
        ->assertMissing('[data-cnav-sub]')
        ->keys($tab('my-pham'), 'ArrowRight')
        ->assertAttribute($tab('gia-dung'), 'aria-selected', 'true')
        ->click($tab('my-pham'));

    // Quà tặng không có con → link trong dải tab, không phải tab.
    $page->assertMissing($tab('qua-tang'))
        ->assertSeeIn('[data-cnav-tab-strip] [data-cnav-rows]', 'Quà tặng')
        ->assertAttributeContains('[data-cnav-rows] a', 'href', '/danh-muc/qua-tang');

    $page->click($tab('gia-dung'))
        ->assertAttribute($tab('gia-dung'), 'aria-selected', 'true')
        ->assertSeeIn($tab('gia-dung').'-panel', 'Nồi chảo')
        ->assertMissing($tab('my-pham').'-panel')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertMissing('#vani-mobile-menu [data-vani-bottom-nav]')
        ->assertNoJavaScriptErrors();
});

it('menu "Di động": banner có chữ dưới mục con, danh sách có ảnh ở tầng con, huy hiệu có chữ riêng', function () {
    $media = T::seed(fn () => app(MediaLibrary::class)->store(UploadedFile::fake()->image('banner.jpg', 800, 400)));
    $item = fn (array $overrides): array => ['link' => null, 'label' => [], 'badge' => null, 'enabled' => true, 'children' => [], ...$overrides];
    $track = ['type' => 'route', 'value' => 'storefront.track'];
    $menus = app(MenuRepository::class);
    $menus->saveDraft('mobile', [
        $item(['label' => ['vi' => 'Bộ sưu tập'], 'banners' => [['image_media_id' => $media->id, 'link' => $track, 'label' => ['vi' => 'Thu Đông 2026']]], 'children' => [
            $item(['label' => ['vi' => 'Theo chủ đề'], 'children' => [
                $item(['link' => $track, 'label' => ['vi' => 'Theo mùa'], 'image_media_id' => $media->id]),
                $item(['link' => $track, 'label' => ['vi' => 'Cơ bản']]),
            ]]),
        ]]),
        $item(['link' => $track, 'label' => ['vi' => 'Outlet'], 'badge' => 'sale', 'badge_label' => ['vi' => '-50%']]),
    ]);
    $menus->publish('mobile');

    visit('/')->resize(375, 812)
        ->click('[data-vani-mobile-menu-open]')
        ->assertSeeIn('#vani-cnav-tab-m0-panel [data-cnav-banners] a', 'Thu Đông 2026')
        ->assertSeeIn('[data-cnav-rows] [data-cnav-badge="sale"]', '-50%')
        ->click('#vani-cnav-tab-m0-panel [data-cnav-open]')
        // Mục thiếu ảnh trong danh sách có ảnh → chữ cái đầu.
        ->assertVisible('[data-cnav-sub] li:first-child [data-cnav-image]')
        ->assertSeeIn('[data-cnav-sub] li:nth-child(2) [data-cnav-initial]', 'C')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
});

it('menu "Di động": mục có con là tab (mở sẵn tab đầu), mục không con là link sau các tab, theo thứ tự', function () {
    $item = fn (array $overrides): array => ['link' => null, 'label' => [], 'badge' => null, 'enabled' => true, 'children' => [], ...$overrides];
    $menus = app(MenuRepository::class);
    $menus->saveDraft('mobile', [
        $item(['link' => ['type' => 'route', 'value' => 'storefront.brands'], 'label' => ['vi' => 'Thương hiệu']]),
        $item(['label' => ['vi' => 'Bộ sưu tập'], 'children' => [
            $item(['link' => ['type' => 'route', 'value' => 'storefront.track'], 'label' => ['vi' => 'Tra cứu đơn']]),
        ]]),
        $item(['link' => ['type' => 'route', 'value' => 'storefront.search'], 'label' => ['vi' => 'Tìm kiếm'], 'badge' => 'new']),
    ]);
    $menus->publish('mobile');

    visit('/')->resize(375, 812)
        ->click('[data-vani-mobile-menu-open]')
        ->assertAttribute('#vani-cnav-tab-m1', 'aria-selected', 'true')
        ->assertSeeIn('#vani-cnav-tab-m1-panel', 'Tra cứu đơn')
        ->assertMissing('#vani-cnav-tab-m0')
        ->assertScript("[...document.querySelectorAll('[data-cnav-rows] [data-cnav-name]')].map((el) => el.textContent).join('|')", 'Thương hiệu|Tìm kiếm')
        ->assertVisible('[data-cnav-rows] li:last-child [data-cnav-badge="new"]')
        ->assertNoJavaScriptErrors();
});

it('menu "Di động" không mục nào có con: không có tab, link xếp thành danh sách dọc', function () {
    $item = fn (array $overrides): array => ['link' => null, 'label' => [], 'badge' => null, 'enabled' => true, 'children' => [], ...$overrides];
    $menus = app(MenuRepository::class);
    $menus->saveDraft('mobile', [
        $item(['link' => ['type' => 'route', 'value' => 'storefront.brands'], 'label' => ['vi' => 'Thương hiệu']]),
        $item(['link' => ['type' => 'route', 'value' => 'storefront.track'], 'label' => ['vi' => 'Tra cứu đơn']]),
    ]);
    $menus->publish('mobile');

    visit('/')->resize(375, 812)
        ->click('[data-vani-mobile-menu-open]')
        ->assertVisible('[data-cnav-rows]')
        ->assertScript("document.querySelectorAll('[data-cnav-tabs] [role=tab]').length", 0)
        ->assertScript("(() => { const [first, second] = [...document.querySelectorAll('[data-cnav-rows] a')].map((link) => link.getBoundingClientRect()); return first.left === second.left && second.top >= first.bottom; })()", true)
        ->assertNoJavaScriptErrors();
});

function mobileNavCategoryId(string $slug): int
{
    return (int) Category::query()->where('slug', $slug)->value('id');
}
