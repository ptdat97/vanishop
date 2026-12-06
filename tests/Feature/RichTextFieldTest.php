<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as Catalog;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Facades\Hook;
use Modules\Shared\Contracts\RichText;
use Tests\Support\JsonSchemaSubset;

it('giữ HTML định dạng và loại phần thực thi trước khi lưu và đọc lại nội dung sản phẩm', function () {
    $this->actingAs(Catalog::staff(['admin.access', 'catalog.view', 'catalog.manage']), 'staff');
    $this->get('/admin/catalog/products/create')
        ->assertInertia(fn (Assert $page) => $page->where('richTextEditor', 'TiptapEditor/Editor'));

    $description = '<h2>Chất liệu</h2><p onclick="ignored"><strong>Lụa</strong> <a href="/danh-muc/nu">Danh mục</a><a href="javascript:ignored">Không có liên kết</a></p><script>ignored</script>';
    $this->post('/admin/catalog/products', [
        'product_code' => 'RICH-TEXT', 'slug' => 'rich-text', 'status' => 'draft',
        'translations' => ['vi' => ['name' => 'Áo thử nghiệm', 'description' => $description]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $product = Product::query()->where('product_code', 'RICH-TEXT')->sole();
    $clean = '<h2>Chất liệu</h2><p><strong>Lụa</strong> <a href="/danh-muc/nu">Danh mục</a>Không có liên kết</p>';
    expect($product->translations()->sole()->description)->toBe($clean);

    Catalog::seed(fn () => app(PluginManager::class)->disable('vani.tiptap-editor'));
    $this->get("/admin/catalog/products/{$product->id}/edit")
        ->assertInertia(fn (Assert $page) => $page->where('richTextEditor', null)->where('product.translations.vi.description', $clean));

    $this->put("/admin/catalog/products/{$product->id}", [
        'product_code' => $product->product_code, 'slug' => $product->slug, 'status' => 'active', 'lock_version' => $product->lock_version,
        'translations' => ['vi' => ['name' => 'Áo thử nghiệm', 'description' => $clean.'<ol><li>Chỉnh khi tắt plugin</li></ol>']],
    ])->assertSessionHasNoErrors();
    expect($product->translations()->sole()->description)->toContain('<li>Chỉnh khi tắt plugin</li>');
    $this->get("/san-pham/{$product->slug}")->assertOk()->assertSee('<h2>Chất liệu</h2>', false);
    $response = $this->getJson("/api/storefront/v1/products/{$product->slug}")->assertOk()
        ->assertJsonPath('data.description', "Chất liệu\nLụa Danh mụcKhông có liên kết\nChỉnh khi tắt plugin")
        ->assertJsonPath('data.description_html', $clean.'<ol><li>Chỉnh khi tắt plugin</li></ol>');
    expect(JsonSchemaSubset::validate($response->json(), base_path('docs/api/schemas/storefront/responses/product.json'), closed: true))->toBe([]);

    Catalog::seed(fn () => app(PluginManager::class)->enable('vani.tiptap-editor'));
    $this->get("/admin/catalog/products/{$product->id}/edit")
        ->assertInertia(fn (Assert $page) => $page->where('richTextEditor', 'TiptapEditor/Editor'));

    Hook::onFilter('vani.admin.rich_text.editor', fn (string $editor, array $available): string => in_array($editor, $available, true) ? '' : $editor);
    $this->get("/admin/catalog/products/{$product->id}/edit")
        ->assertInertia(fn (Assert $page) => $page->where('richTextEditor', null));
});

it('lọc ảnh và URL không an toàn trong khi giữ định danh ảnh thư viện', function () {
    $raw = '<p>Ảnh <img src="/cache/anh.webp" data-media-id="42" onerror="ignored" width="400" height="600"><img src="data:text/html,ignored"><a href="javascript&#58;ignored">Nhãn</a><svg><script>ignored</script></svg></p>';
    $clean = RichText::sanitize($raw);

    expect($clean)->toBe('<p>Ảnh <img src="/cache/anh.webp" alt="" data-media-id="42" width="400" height="600" loading="lazy">Nhãn</p>')
        ->and(RichText::mediaIds($clean))->toBe([42])
        ->and(RichText::sanitize($clean))->toBe($clean)
        ->and(RichText::render("A & B\nDòng 2"))->toBe("A &amp; B<br />\nDòng 2");
});

it('dùng mô tả HTML đã lọc trên trang danh mục, thương hiệu và bộ sưu tập', function (string $resource, string $storefront, string $schema) {
    $this->actingAs(Catalog::staff(['admin.access', 'catalog.view', 'catalog.manage']), 'staff');
    $description = '<p>Cùng <strong>phối đồ</strong><script>ignored</script></p>';
    $payload = ['slug' => 'phoi-do', 'status' => 'active', 'position' => 0];
    $payload += $resource === 'brands'
        ? ['code' => 'RICH-BRAND', 'name' => 'Phối đồ', 'description' => $description]
        : ['translations' => ['vi' => ['name' => 'Phối đồ', 'description' => $description]]];
    $this->post("/admin/catalog/{$resource}", $payload)->assertRedirect()->assertSessionHasNoErrors();

    $clean = '<p>Cùng <strong>phối đồ</strong></p>';
    $this->get("/{$storefront}/phoi-do")->assertOk()->assertSee($clean, false)->assertDontSee('<script>ignored</script>', false);
    $response = $this->getJson("/api/storefront/v1/{$resource}/phoi-do")->assertOk()
        ->assertJsonPath('data.description', 'Cùng phối đồ')
        ->assertJsonPath('data.description_html', $clean);
    expect(JsonSchemaSubset::validate($response->json(), base_path("docs/api/schemas/storefront/responses/{$schema}.json"), closed: true))->toBe([]);
})->with([
    'danh mục' => ['categories', 'danh-muc', 'category'],
    'thương hiệu' => ['brands', 'thuong-hieu', 'brand'],
    'bộ sưu tập' => ['collections', 'bo-suu-tap', 'collection'],
]);
