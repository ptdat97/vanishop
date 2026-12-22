<?php

use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Storefront\Application\Menus\MenuRepository;

require_once __DIR__.'/../../modules/Catalog/Tests/Feature/CatalogTestHelpers.php';

/*
| Menu di động (tab danh mục): mở drawer → tải cây danh mục từ Storefront API, nhóm theo cấu trúc cây, bấm
| danh mục cấp 1 đổi nội dung bên dưới; màn 375px không tràn ngang, không lỗi JS.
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

it('mở menu di động, nhóm danh mục theo cây và đổi danh mục cấp 1 không tải lại trang', function () {
    $page = visit('/')->resize(375, 812);
    $page->click('[data-vani-mobile-menu-open]')
        ->assertVisible('#vani-cnav-tab-'.mobileNavCategoryId('my-pham'))
        ->assertAttribute('#vani-cnav-tab-'.mobileNavCategoryId('my-pham'), 'aria-selected', 'true')
        // Mở menu không nhảy vào ô tìm kiếm (bàn phím điện thoại che danh mục).
        ->assertScript("document.activeElement.matches('[data-vani-drawer-close]')", true)
        // Danh mục chưa có ảnh → danh sách chữ, không phải lưới ô trống. Nhóm đầu: cấp 2 không con (Nước hoa) dưới tên cấp 1; nhóm sau: Chăm sóc da → Serum.
        ->assertSeeIn('#vani-cnav-tab-'.mobileNavCategoryId('my-pham').'-panel', 'Nước hoa')
        ->assertSeeIn('#vani-cnav-tab-'.mobileNavCategoryId('my-pham').'-panel', 'Chăm sóc da')
        ->assertSeeIn('#vani-cnav-tab-'.mobileNavCategoryId('my-pham').'-panel', 'Serum')
        ->assertScript("[...document.querySelectorAll('[data-cnav-panels] [data-cnav-grid]')].every((grid) => grid.getClientRects().length === 0)", true)
        ->keys('#vani-cnav-tab-'.mobileNavCategoryId('my-pham'), 'ArrowRight')
        ->assertAttribute('#vani-cnav-tab-'.mobileNavCategoryId('gia-dung'), 'aria-selected', 'true')
        ->click('#vani-cnav-tab-'.mobileNavCategoryId('my-pham'));

    // Quà tặng không có con → link trong dải tab, không phải tab.
    $page->assertMissing('#vani-cnav-tab-'.mobileNavCategoryId('qua-tang'))
        ->assertSeeIn('[data-cnav-tab-strip] [data-cnav-rows]', 'Quà tặng')
        ->assertAttributeContains('[data-cnav-rows] a', 'href', '/danh-muc/qua-tang');

    $page->click('#vani-cnav-tab-'.mobileNavCategoryId('gia-dung'))
        ->assertAttribute('#vani-cnav-tab-'.mobileNavCategoryId('gia-dung'), 'aria-selected', 'true')
        ->assertSeeIn('#vani-cnav-tab-'.mobileNavCategoryId('gia-dung').'-panel', 'Nồi chảo')
        ->assertMissing('#vani-cnav-tab-'.mobileNavCategoryId('my-pham').'-panel')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertMissing('#vani-mobile-menu [data-vani-bottom-nav]')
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
