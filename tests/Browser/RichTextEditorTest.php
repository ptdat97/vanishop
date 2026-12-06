<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as Catalog;
use Modules\Extension\Application\Plugins\PluginManager;

it('soạn HTML và tải ảnh trong Tiptap, sau đó mở nội dung bằng textarea khi tắt plugin', function () {
    Storage::fake('public');
    $this->actingAs(Catalog::staff(['admin.access', 'catalog.view', 'catalog.manage', 'media.view', 'media.manage']), 'staff');

    $image = $this->postJson('/admin/media/upload', ['images' => [UploadedFile::fake()->image('anh-editor.jpg', 400, 600)]])
        ->assertOk()->json('items.0');

    $page = visit('/admin/catalog/products/create')
        ->fill('form input >> nth=0', 'Áo soạn thảo')
        ->fill('form > div:last-child input >> nth=0', 'RICH-BROWSER')
        ->fill('form > div:last-child input >> nth=1', 'rich-browser');
    $editor = '[data-rich-text-editor] >> nth=0';
    $page->assertVisible($editor.' >> css=[contenteditable="true"]')
        ->click($editor.' >> text=Tiêu đề')
        ->type($editor.' >> css=[contenteditable="true"]', 'Chất liệu')
        ->assertSeeIn($editor.' >> css=h2', 'Chất liệu')
        ->script(<<<'JS'
            () => {
                const heading = document.querySelector('[data-rich-text-editor] h2');
                heading.closest('.tiptap').focus();
                window.getSelection().selectAllChildren(heading);
                document.dispatchEvent(new Event('selectionchange'));
            }
            JS);
    $page
        ->click($editor.' >> text=Liên kết')
        ->fill('input[aria-label="URL"]', '/danh-muc/nu')
        ->click('[role="dialog"] button >> text=Áp dụng')
        ->assertAttribute($editor.' >> css=h2 a', 'href', '/danh-muc/nu')
        ->click($editor.' >> text=Chèn ảnh')
        ->click('[role="dialog"] button[title="anh-editor.jpg"]')
        ->click('[role="dialog"] button >> text=Chọn 1 ảnh')
        ->assertPresent($editor.' >> css=img[data-media-id]')
        ->assertSeeIn($editor.' >> css=h2 a', 'Chất liệu')
        ->click('[data-product-save]')
        ->assertSee('Sửa: RICH-BROWSER')
        ->assertNoJavaScriptErrors();

    $product = Product::query()->where('product_code', 'RICH-BROWSER')->sole();
    expect($product->translations()->sole()->description)->toContain('<h2><a href="/danh-muc/nu">Chất liệu</a></h2>', 'data-media-id="'.$image['id'].'"');
    Catalog::seed(fn () => app(PluginManager::class)->disable('vani.tiptap-editor'));

    visit("/admin/catalog/products/{$product->id}/edit")
        ->assertVisible('[data-rich-text-fallback] >> nth=0')
        ->assertValue('[data-rich-text-fallback] >> nth=0', $product->translations()->sole()->description)
        ->assertNoJavaScriptErrors();
});
