<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Application\Plugins\PluginManager;
use Plugin\StoreContents\Persistence\Banner;
use Plugin\StoreContents\StoreContentsServiceProvider;

require_once __DIR__.'/../../../../modules/Catalog/Tests/Feature/CatalogTestHelpers.php';

beforeEach(function () {
    $category = T::seed(fn () => Category::factory()->create(['slug' => 'dam']));
    $this->edit = "/admin/catalog/categories/{$category->id}/edit";
});

it('chọn ảnh banner trong form danh mục và lưu cùng nội dung banner', function () {
    Storage::fake('public');
    $media = T::seed(function () {
        app(PluginManager::class)->install(StoreContentsServiceProvider::ID);
        app(PluginManager::class)->enable(StoreContentsServiceProvider::ID);
        Category::query()->where('slug', 'dam')->sole()->syncTranslations(['vi' => ['name' => 'Đầm']]);

        return app(MediaLibrary::class)->store(UploadedFile::fake()->image('banner-danh-muc.jpg', 800, 400));
    });
    app()->register(StoreContentsServiceProvider::class);
    $this->actingAs(T::staff(['admin.access', 'catalog.manage', 'store_contents.manage', 'media.view']), 'staff');
    $section = '[data-extension="vani.store-contents:banner"]';

    visit($this->edit)
        ->click($section.' button:has-text("Chọn ảnh desktop")')
        ->click('[role="dialog"] button[title="banner-danh-muc.jpg"]')
        ->click('[role="dialog"] button:has-text("Chọn 1 ảnh")')
        ->assertVisible($section.' img[alt="banner-danh-muc.jpg"]')
        ->fill('#ext-vani-store-contents-banner-title-vi', 'Đầm cuối tuần')
        ->click('#ext-vani-store-contents-banner-active')
        ->click('form button[type="submit"]')
        ->assertSee(__('catalog::messages.saved'))
        ->assertNoJavaScriptErrors();

    expect(Banner::query()->where('subject_type', 'category')->sole())->desktop_media_id->toBe($media->id)->active->toBeTrue();
});
