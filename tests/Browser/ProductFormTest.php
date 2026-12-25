<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Application\Products\ProductOptions;
use Modules\Catalog\Application\Products\VariantImages;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\OptionValue;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Pricing\Tests\Feature\PricingTestHelpers;
use Modules\Shared\Contracts\Settings;

/*
| Form sản phẩm trên trình duyệt thật. Hồi quy 2026-11-13: trang "Thêm sản phẩm" treo — template truyền
| `product?.variants ?? []` (mảng mới mỗi lần render) cho ma trận biến thể → `summary` tính lại → trang render lại, lặp vô hạn.
*/

beforeEach(function () {
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage', 'pricing.manage', 'inventory.adjust']), 'staff');
});

it('trang Thêm sản phẩm mở được, chọn "Có biến thể" mở được popup biến thể, lưu tạo sản phẩm', function () {
    $page = visit('/admin/catalog/products/create')->assertSee('Thêm sản phẩm')->assertSee('Loại sản phẩm');

    $page->click('[data-product-kind] >> text=Có biến thể')->assertSee('Chưa có biến thể');
    $page->click('[data-open-variants]')->assertSee('Biến thể — sản phẩm mới')->keys('[role="dialog"]', ['Escape']);
    $page->type('form input >> nth=0', 'Áo sơ mi lụa')
        ->type('form > div:last-child input >> nth=0', 'LM-NEW-01')
        ->type('form > div:last-child input >> nth=1', 'ao-so-mi-lua')
        ->press('Lưu')
        ->assertSee('Sửa: LM-NEW-01')
        ->assertNoJavaScriptErrors();

    expect(T::seed(fn () => Product::query()->where('product_code', 'LM-NEW-01')->exists()))->toBeTrue();
});

it('mặc định là sản phẩm đơn: SKU không màu / size, nút Thêm ảnh chung mở Thư viện ảnh', function () {
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage', 'media.view', 'media.manage']), 'staff');

    visit('/admin/catalog/products/create')
        ->assertPresent('[data-single-variant]')
        ->assertNotPresent('[data-single-variant] [aria-label="Màu"]')
        ->assertDontSee('Ảnh sản phẩm')
        ->click('#product-common-images >> text=Thêm ảnh')
        ->assertSee('Chọn Ảnh chung từ thư viện')
        ->assertSee('Tải ảnh lên')
        ->assertNoJavaScriptErrors();
});

it('hiện đủ ô SKU, barcode, khối lượng, trạng thái và giá trong form sản phẩm đơn trên màn hình hẹp và rộng', function () {
    $fieldsFit = <<<'JS'
        (() => {
            const editor = document.querySelector('[data-single-variant]');
            const bounds = editor.getBoundingClientRect();
            const fields = [
                'input[aria-label="SKU"]',
                'input[aria-label="Barcode"]',
                'input[aria-label="Khối lượng (g)"]',
                'button[role="combobox"]',
                'input[aria-label="Giá bán (niêm yết)"]',
                'input[aria-label="Giá so sánh"]',
            ];

            return document.documentElement.scrollWidth <= innerWidth && fields.every((selector) => {
                const field = editor.querySelector(selector)?.getBoundingClientRect();
                return field && field.width >= 180 && field.left >= bounds.left
                    && field.right <= Math.min(bounds.right, innerWidth);
            });
        })()
        JS;

    visit('/admin/catalog/products/create')
        ->resize(390, 844)
        ->assertScript($fieldsFit)
        ->keys('[data-single-variant] button[role="combobox"]', 'Space')
        ->assertVisible('[role="listbox"]')
        ->assertScript(<<<'JS'
            (() => {
                const select = document.querySelector('[data-single-variant] button[role="combobox"]');
                const menu = document.querySelector('[role="listbox"]');
                const focusedOption = menu.querySelector('[role="option"][data-highlighted]');
                const triggerWidth = select.getBoundingClientRect().width;
                const menuBounds = menu.getBoundingClientRect();
                const focusStyle = focusedOption && getComputedStyle(focusedOption);
                return Math.abs(triggerWidth - menuBounds.width) < 1
                    && menuBounds.left >= 0 && menuBounds.right <= innerWidth
                    && getComputedStyle(menu).boxShadow === 'none'
                    && focusStyle?.outlineStyle === 'solid' && focusStyle.outlineWidth === '1px';
            })()
            JS)
        ->keys('[role="option"][data-highlighted]', 'Escape')
        ->assertAttribute('[data-single-variant] button[role="combobox"]', 'aria-expanded', 'false')
        ->resize(1280, 844)
        ->assertScript($fieldsFit)
        ->assertNoJavaScriptErrors();
});

it('ô khối lượng sản phẩm đơn báo số gram mặc định khi để trống hoặc nhập 0', function () {
    T::seed(fn () => app(Settings::class)->set('core', 'catalog.default_weight_gram', 800));
    $weightInput = '[data-single-variant] input[aria-label="Khối lượng (g)"]';

    visit('/admin/catalog/products/create')
        ->assertSee('Dùng mặc định 800 g')
        ->fill($weightInput, '450')
        ->assertMissing('[data-single-variant] [data-default-weight]')
        ->fill($weightInput, '0')
        ->assertSee('Dùng mặc định 800 g')
        ->assertNoJavaScriptErrors();
});

it('sản phẩm đơn: nhập giá → Lưu tạo sản phẩm kèm một SKU theo mã sản phẩm; trang sửa vẫn là sản phẩm đơn', function () {
    $saveIsSticky = <<<'JS'
        (() => {
            window.scrollTo(0, 640);
            const save = document.querySelector('[data-form-save]');
            const bar = save.parentElement.getBoundingClientRect();
            return window.scrollY > 0 && Math.abs(bar.bottom - innerHeight) <= 1
                && save.form?.id === 'catalog-product-form';
        })()
        JS;

    $page = visit('/admin/catalog/products/create');
    $page->type('form input >> nth=0', 'Áo thun trơn')
        ->type('form > div:last-child input >> nth=0', 'LM-ONE-01')
        ->type('form > div:last-child input >> nth=1', 'ao-thun-tron')
        ->type('[data-single-variant] input[aria-label="Giá bán (niêm yết)"]', '250000')
        ->resize(1280, 844)
        ->assertScript($saveIsSticky)
        ->resize(390, 844)
        ->assertScript($saveIsSticky)
        ->click('[data-form-save]')
        ->assertSee('Sửa: LM-ONE-01')
        ->assertPresent('[data-single-variant]')
        ->assertNotPresent('[data-product-kind]')
        ->assertNoJavaScriptErrors();

    expect(T::seed(fn () => Variant::query()->where('sku', 'LM-ONE-01')->exists()))->toBeTrue();
});

it('bấm ảnh ở danh sách mở mục ảnh chung, lưu ảnh và giữ bộ lọc khi quay lại', function () {
    Storage::fake('public');
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage', 'media.view']), 'staff');
    $product = T::product(null, ['name' => 'Áo từ danh sách', 'product_code' => 'ANH-INDEX', 'status' => 'draft']);
    $cover = T::seed(fn () => app(MediaLibrary::class)->store(UploadedFile::fake()->image('anh-chung.jpg', 600, 800)));

    visit('/admin/catalog/products?q=ANH-INDEX')
        ->click('[data-product-image]')
        ->assertPathIs("/admin/catalog/products/{$product->id}/edit")
        ->assertSeeIn('#product-common-images-title', 'Ảnh chung')
        ->assertScript('window.location.hash', '#product-common-images')
        ->click('[data-product-common-images] button >> text=Thêm Ảnh chung')
        ->click('[role="dialog"] button[title="anh-chung.jpg"]')
        ->click('[role="dialog"] button >> text=Chọn 1 ảnh')
        ->click('[data-form-save]')
        ->assertSee('Đã lưu.')
        ->click('a[href$="?q=ANH-INDEX"]')
        ->assertPathIs('/admin/catalog/products')
        ->assertQueryStringHas('q', 'ANH-INDEX')
        ->assertPresent('[data-product-image] img')
        ->assertNoJavaScriptErrors();

    expect($product->commonImages()->pluck('media_id')->all())->toBe([$cover->id]);
});

it('xem riêng dòng nhập bị lỗi và quay lại chọn file khác trong một lần bấm', function () {
    $files = Storage::fake('product-import-fixtures');
    $files->put('products.csv', "Mã sản phẩm;Tên sản phẩm\nIMP-OK;Áo nhập\nIMP-ERROR;\n");

    visit('/admin/catalog/products')
        ->click('[data-import-toggle]')
        ->attach('[data-import] input[type="file"]', $files->path('products.csv'))
        ->click('button[form="product-import-form"]')
        ->assertSee('IMP-OK')
        ->click('button >> text=Lỗi: 1')
        ->assertSee('IMP-ERROR')
        ->assertDontSee('IMP-OK')
        ->click('a >> text=Chọn file khác')
        ->assertPathIs('/admin/catalog/products')
        ->assertVisible('[data-import] input[type="file"]')
        ->assertNoJavaScriptErrors();
});

it('Thiết lập biến thể khi thêm mới: chọn màu → có ô Ảnh theo màu ngay trong popup (lưu cùng nút Lưu)', function () {
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage', 'media.view', 'media.manage']), 'staff');
    T::seed(fn () => OptionValue::factory()->color()->create(['code' => 'IVR']));

    $page = visit('/admin/catalog/products/create')->click('[data-product-kind] >> text=Có biến thể')->click('[data-open-variants]')->assertSee('Biến thể — sản phẩm mới');
    $page->click('[aria-label="Thêm giá trị Màu"]')->click('[role="option"] >> nth=0');

    $page->assertSee('Ảnh theo màu')
        ->assertPresent('[data-value-images] [data-media-field]')
        ->assertVisible('[role="dialog"] [data-default-weight]')
        ->assertNoJavaScriptErrors();
});

it('sản phẩm đơn đã lưu: Chuyển sang có biến thể → chọn màu, SKU hiện có thành một ô, Lưu', function () {
    $color = T::seed(fn () => OptionValue::factory()->color()->create(['code' => 'IVR']));
    $product = T::product(T::seed(fn () => Brand::factory()->create())->id, ['product_code' => 'LM-CVT-01']);
    $variantId = T::seed(fn () => app(ProductOptions::class)->createVariant($product, [], ['sku' => 'LM-CVT-01'])->id);

    $page = visit("/admin/catalog/products/{$product->id}/edit")->assertPresent('[data-single-variant]');
    $page->click('[data-convert-to-variants]')->assertSee('Biến thể —')
        ->click('[aria-label="Thêm trục"]')->click('[role="option"] >> text=Màu')
        ->click('[aria-label="Thêm giá trị Màu"]')->click('[role="option"] >> text=IVR')
        ->assertPresent('[data-adopt-single]')
        ->click('[data-save-variants]')
        // Khối "Sản phẩm đơn" dùng v-show (luôn trong DOM): sau khi lưu phải ẩn, thẻ "Có biến thể" hiện, popup đóng.
        ->assertMissing('[data-single-variant]')
        ->assertVisible('#variants-card-title')
        ->assertMissing('[data-save-variants]')
        ->assertNoJavaScriptErrors();

    expect(T::seed(fn () => Variant::query()->with('optionValues')->find($variantId)->optionValues->pluck('id')->all()))->toBe([$color->id]);
});

it('có biến thể: Chuyển về sản phẩm đơn — chọn SKU giữ lại, Lưu: chỉ còn SKU giữ lại, không màu / size', function () {
    $ivory = T::seed(fn () => OptionValue::factory()->color()->create(['code' => 'IVR']));
    $black = T::seed(fn () => OptionValue::factory()->color()->create(['code' => 'BLK']));
    $product = T::product(T::seed(fn () => Brand::factory()->create())->id, ['product_code' => 'LM-CLP-01']);
    T::optionValues($product, $ivory, $black);
    $kept = T::seed(fn () => app(ProductOptions::class)->createVariant($product, [$ivory->id], ['sku' => 'LM-CLP-01-IVR'])->id);
    T::seed(fn () => app(ProductOptions::class)->createVariant($product, [$black->id], ['sku' => 'LM-CLP-01-BLK']));

    $page = visit("/admin/catalog/products/{$product->id}/edit");
    $page->click('[data-collapse-to-single] summary')
        ->click('[aria-label="SKU giữ lại"]')->click('[role="option"] >> text=LM-CLP-01-IVR')
        ->press('Chuyển')
        ->assertPresent('[data-collapsing]')
        ->press('Lưu')
        ->assertNotPresent('[data-collapsing]')
        ->assertVisible('[data-single-variant]')
        ->assertNoJavaScriptErrors();

    expect(T::seed(fn () => Variant::query()->where('product_id', $product->id)->pluck('id')->all()))->toBe([$kept]);
});

it('hộp xác nhận nổi trên popup biến thể cả khi vào trang sửa bằng điều hướng Inertia (Áp ảnh cho mọi SKU cùng màu)', function () {
    // Hồi quy 2026-12-03: popup (Dialog) và hộp xác nhận cùng z-50, cùng teleport vào body. Vào trang sửa từ danh sách (layout giữ
    // nguyên, trang mount lại) → popup biến thể nằm sau hộp xác nhận trong DOM, che nó: không thấy hộp, body bị khoá (pointer-events).
    Storage::fake('public');
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage', 'media.view', 'media.manage']), 'staff');
    $product = T::product(null, ['name' => 'Đầm lụa']);
    [$small] = PricingTestHelpers::variants($product, ['S', 'M']);
    T::seed(fn () => app(VariantImages::class)->addFiles($product, $small, [UploadedFile::fake()->image('a.jpg', 600, 900)]));

    $page = visit('/admin/catalog/products')
        ->click('text=Đầm lụa')
        ->assertPathIs("/admin/catalog/products/{$product->id}/edit")
        ->click('[data-open-variants]')
        ->click('[role="dialog"] button:has(img) >> nth=0')
        // Ảnh của SKU mở trong bảng trượt (Offcanvas) trên popup biến thể.
        ->assertVisible('[data-variant-images]')
        ->assertSeeIn('[role="dialog"]:has([data-variant-images]) h2', 'Ảnh của')
        ->click('[role="dialog"] button:has-text("Áp cho mọi SKU cùng màu")')
        ->assertVisible('[role="alertdialog"]');
    $page->assertScript(<<<'JS'
        () => {
            // Đo lớp nằm trên cùng về hiển thị: body đang `pointer-events: none` (hộp xác nhận mở) làm elementFromPoint bỏ qua popup.
            const button = document.querySelector('[role="alertdialog"] button[type="submit"]');
            const box = button.getBoundingClientRect();
            const original = document.body.style.pointerEvents;
            document.body.style.pointerEvents = 'auto';
            const top = document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2);
            document.body.style.pointerEvents = original;
            return button.contains(top);
        }
    JS, true);
    $page->click('[role="alertdialog"] button[type="submit"]')
        ->assertSee('Đã áp ảnh cho 1 SKU')
        ->assertScript('document.body.style.pointerEvents', '')
        // Esc đóng bảng trượt, popup biến thể vẫn mở.
        ->keys('[data-variant-images]', ['Escape'])
        ->assertMissing('[data-variant-images]')
        ->assertVisible('[data-save-variants]')
        ->assertNoJavaScriptErrors();
});

it('ma trận nhiều SKU: bảng chi tiết vẽ 60 dòng đầu rồi vẽ thêm; sửa một dòng rồi lưu thì các SKU chưa vẽ vẫn nguyên (L110)', function () {
    $product = T::product(null, ['product_code' => 'NHIEU01']);
    PricingTestHelpers::variants($product, array_map(fn (int $i): string => "S{$i}-", range(1, 90)));
    $rows = '() => document.querySelectorAll("[role=dialog] .vani-table tbody tr").length';

    $page = visit("/admin/catalog/products/{$product->id}/edit")->click('[data-open-variants]')
        ->assertSeeIn('[role="dialog"] [data-more-rows]', '30');
    expect($page->script($rows))->toBe(60);
    $page->fill('[role="dialog"] input[aria-label="Barcode"] >> nth=0', '8930000000017');
    // Cuộn tới cuối bảng thì tự vẽ thêm; bấm nút thì nút có thể biến mất trước cú bấm vì chính việc cuộn tới nó đã vẽ thêm.
    $page->script('() => document.querySelector("[role=dialog] [data-more-rows]")?.scrollIntoView()');
    $page->assertNotPresent('[role="dialog"] [data-more-rows]');
    expect($page->script($rows))->toBe(90);
    $page->keys('[role="dialog"]', ['Escape'])->press('Lưu')->assertSee('Đã lưu')->assertNoJavaScriptErrors();

    $variants = T::seed(fn () => Variant::query()->where('product_id', $product->id)->get(['barcode', 'status']));
    expect($variants)->toHaveCount(90)
        ->and($variants->pluck('barcode')->filter()->all())->toBe(['8930000000017'])
        ->and($variants->pluck('status')->unique())->toHaveCount(1);
});
