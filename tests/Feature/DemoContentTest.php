<?php

use Database\Seeders\Demo\ContentSeeder;
use Database\Seeders\Demo\MenuSeeder;
use Database\Seeders\Demo\StorefrontSeeder;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Storefront\Application\Menus\MenuRepository;
use Plugin\Cms\CmsServiceProvider;
use Plugin\Cms\Database\CmsDemoPolicies;
use Plugin\Cms\Persistence\Page;

require_once __DIR__.'/../../modules/Catalog/Tests/Feature/CatalogTestHelpers.php';

it('demo seed hoạt động khi thiếu CMS, và giữ menu theo id trang khi CMS được bật', function () {
    T::seed(fn () => $this->seed(ContentSeeder::class));
    expect(array_column(app(MenuSeeder::class)->mobileMenu(), 'link'))->not->toContain(['type' => 'url', 'value' => '/tin-tuc']);

    T::seed(function () {
        app(PluginManager::class)->install(CmsServiceProvider::ID);
        app(PluginManager::class)->enable(CmsServiceProvider::ID);
        app()->register(CmsServiceProvider::class);
        $this->seed(ContentSeeder::class);
        $this->seed(ContentSeeder::class);
        $this->seed(StorefrontSeeder::class);
    });

    $sizeGuide = Page::query()->where('slug', 'huong-dan-chon-size')->sole();
    $footer = app(MenuRepository::class)->published('footer_1');
    expect($footer[1]['link'])->toMatchArray(['type' => 'page', 'value' => (string) $sizeGuide->id]);
    expect(array_column(app(MenuSeeder::class)->mobileMenu(), 'link'))->toContain(['type' => 'url', 'value' => '/tin-tuc']);
});

it('chân trang demo có đủ thông tin chủ quản và link chính sách bắt buộc; chạy lại giữ trang đã sửa, cập nhật trang chưa sửa', function () {
    T::seed(function () {
        app(PluginManager::class)->install(CmsServiceProvider::ID);
        app(PluginManager::class)->enable(CmsServiceProvider::ID);
        app()->register(CmsServiceProvider::class);
        $this->seed(ContentSeeder::class);
        $this->seed(StorefrontSeeder::class);
    });

    $html = $this->get('/')->assertOk()->getContent();
    $footer = substr($html, (int) strpos($html, 'vani-site-footer'));
    expect($footer)->toContain('Công ty TNHH Vani Studio (demo)', '12 Lê Lợi, Phường Bến Thành', 'số 0100000000', '15/01/2024', 'Nguyễn Văn Demo', 'https://online.gov.vn');
    foreach (array_keys(CmsDemoPolicies::pages()) as $slug) {
        expect(substr_count($footer, url("/trang/{$slug}").'"'))->toBe(1, $slug);
        $this->get("/trang/{$slug}")->assertOk();
    }

    $this->travel(1)->hours();
    T::seed(function () {
        Page::query()->where('slug', 'chinh-sach-bao-mat')->sole()->update(['body' => 'Cửa hàng đã sửa.']);
        Page::withoutTimestamps(fn () => Page::query()->where('slug', 'chinh-sach-doi-tra')->sole()->update(['body' => 'Bản mẫu cũ.']));
        $this->seed(ContentSeeder::class);
    });
    expect(Page::query()->where('slug', 'chinh-sach-bao-mat')->value('body'))->toBe('Cửa hàng đã sửa.')
        ->and(Page::query()->where('slug', 'chinh-sach-doi-tra')->value('body'))->toBe(CmsDemoPolicies::pages()['chinh-sach-doi-tra'][1]);
});
