<?php

use Database\Seeders\Demo\CatalogSeeder;
use Database\Seeders\Demo\DemoProducts;
use Database\Seeders\Demo\StoreSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Application\Products\VariantImages;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Contracts\StorefrontDisplay;
use Modules\Storefront\Tests\Feature\Fixtures\SampleDisplay;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../modules/Storefront/Tests/Feature/Fixtures/Enrichers.php';

it('chạm bộ chọn thì tải Vue, mỗi trục một hàng; SKU hết hàng khoá nút mua; ảnh, URL, SKU theo lựa chọn; thêm giỏ đúng SKU', function () {
    Storage::fake('public');
    ['s' => $pinkS, 'location' => $location] = C::store();
    $product = $pinkS->product;
    [$navyS] = P::variants($product, ['S']);
    P::priceList(['code' => 'navy'], [$navyS->id => [300_000]]);
    I::stock($location, $navyS->id, 0);
    T::seed(fn () => app(VariantImages::class)->addFiles($product, $pinkS, [UploadedFile::fake()->image('hong.jpg', 600, 900)]));
    T::seed(fn () => app(VariantImages::class)->addFiles($product, $navyS, [UploadedFile::fake()->image('navy.jpg', 610, 900)]));
    T::seed(function (): void {
        $placeholder = app(MediaLibrary::class)->store(UploadedFile::fake()->image('thay-the.jpg', 600, 800));
        app(Settings::class)->set('core', 'storefront.placeholder_image', $placeholder->id);
    });
    [$pink, $navy, $pinkSize] = T::seed(fn () => [$pinkS->valueOf('color')->code, $navyS->valueOf('color')->code, $pinkS->valueOf('size')->code]);

    // Màu đầu (hồng) chọn sẵn: gallery hiện ảnh riêng của màu ngay từ HTML server, không dùng ảnh thay thế.
    $page = visit("/san-pham/{$product->slug}")->on()->mobile()
        ->assertPresent('fieldset[data-option-axis="size"]')
        ->assertMissing('[data-gallery-placeholder]')
        ->assertScript("[...document.querySelectorAll('[data-gallery-slide]')].map((slide) => !slide.hidden).join()", 'true,false');

    $page->script(<<<'JS'
        document.querySelector('[data-variant-form]').addEventListener('change', (event) => {
            if (event.target.name === 'variant_id') window.observedSkuId = event.target.value;
        })
        JS);

    // Chọn màu hết hàng: island tiếp quản node SSR và tự chọn size duy nhất của màu đó.
    $page->click("label:has(input[name=\"axis[color]\"][value=\"{$navy}\"])")
        ->assertPresent('fieldset[data-option-axis="size"]')
        ->assertSeeIn('[data-variant-status]', $navyS->sku)
        ->assertSeeIn('[data-variant-status]', 'Hết hàng')
        ->assertDisabled('[data-pdp-purchase]')
        ->assertDisabled('input[name="variant_id"]')
        ->assertQueryStringHas('sku', $navyS->sku)
        ->assertScript('window.observedSkuId', (string) $navyS->id)
        ->assertScript("document.querySelectorAll('[data-gallery-slide]:not([hidden])').length", 1)
        ->assertMissing('[data-gallery-placeholder]')
        ->assertMissing('[data-gallery-counter]'); // một ảnh: ẩn bộ đếm, nút và thumbnail

    // Đổi màu: size của màu cũ không có ở màu mới → bỏ chọn, chờ khách chọn size; gallery về ảnh của màu mới; nút mua mở lại.
    $page->click("fieldset[data-option-axis=\"color\"] label:has(input[value=\"{$pink}\"])")
        ->assertPresent('fieldset[data-option-axis="size"][data-missing]')
        ->assertMissing('[data-variant-status]')
        ->assertEnabled('[data-pdp-purchase]')
        ->assertQueryStringMissing('sku')
        ->assertMissing('[data-gallery-placeholder]')
        ->assertScript("[...document.querySelectorAll('[data-gallery-slide]')].map((slide) => !slide.hidden).join()", 'true,false')
        ->click("fieldset[data-option-axis=\"size\"] label:has(input[value=\"{$pinkSize}\"])")
        ->assertSeeIn('[data-variant-status]', $pinkS->sku)
        ->assertEnabled('[data-pdp-purchase]')
        ->assertSeeIn('[data-pdp-purchase]', 'Thêm vào giỏ')
        ->assertValue('input[name="variant_id"]', (string) $pinkS->id)
        ->assertQueryStringHas('sku', $pinkS->sku)
        ->assertSeeIn('[data-product-price]', '300.000')
        ->assertScript("[...document.querySelectorAll('[data-gallery-slide]')].findIndex((slide) => !slide.hidden)", 0)
        ->click('[data-pdp-purchase]')
        ->assertVisible('dialog[data-vani-offcanvas-cart][open]')
        ->assertSeeIn('[data-vani-mini-cart-body]', 'Đầm lụa')
        ->assertNoJavaScriptErrors();
});

it('màu đang chọn không có ảnh riêng và sản phẩm không có ảnh chung: hiện ảnh thay thế; chọn màu có ảnh thì đổi sang ảnh màu đó', function () {
    Storage::fake('public');
    ['s' => $pinkS] = C::store();
    $product = $pinkS->product;
    [$navyS] = P::variants($product, ['S']);
    P::priceList(['code' => 'navy'], [$navyS->id => [300_000]]);
    $navy = T::seed(function () use ($product, $navyS): string {
        app(VariantImages::class)->addFiles($product, $navyS, [UploadedFile::fake()->image('navy.jpg', 610, 900)]);
        $placeholder = app(MediaLibrary::class)->store(UploadedFile::fake()->image('thay-the.jpg', 600, 800));
        app(Settings::class)->set('core', 'storefront.placeholder_image', $placeholder->id);

        return $navyS->valueOf('color')->code;
    });

    visit("/san-pham/{$product->slug}")->on()->mobile()
        ->assertVisible('[data-gallery-placeholder]')
        ->assertScript("document.querySelectorAll('[data-gallery-slide]:not([hidden])').length", 0)
        ->click("label:has(input[name=\"axis[color]\"][value=\"{$navy}\"])")
        ->assertSeeIn('[data-variant-status]', $navyS->sku)
        ->assertMissing('[data-gallery-placeholder]')
        ->assertScript("document.querySelectorAll('[data-gallery-slide]:not([hidden])').length", 1)
        ->assertNoJavaScriptErrors();
});

it('mở trang không tải Vue; chưa đủ trục thì báo tại trục còn thiếu, không gửi lên server', function () {
    ['s' => $pinkS] = C::store();
    $product = $pinkS->product;

    $page = visit("/san-pham/{$product->slug}")->on()->mobile();
    expect($page->script("() => performance.getEntriesByType('resource').some((entry) => /vue|product-variant-island/.test(entry.name))"))->toBeFalse();

    $page->click('[data-variant-picker] fieldset[data-option-axis="color"] label')
        ->assertPresent('fieldset[data-option-axis="size"][data-missing]')
        ->click('[data-pdp-purchase]')
        ->assertVisible('[data-vani-error-for="variant_id"]')
        ->assertAttribute('fieldset[data-option-axis="size"]', 'aria-invalid', 'true')
        ->assertMissing('dialog[data-vani-offcanvas-cart][open]')
        ->assertNoJavaScriptErrors();
});

it('link SKU hiển thị đúng giá và gallery trước island, giữ nguyên node và lựa chọn khi tải Vue', function () {
    Storage::fake('public');
    ['s' => $pinkS, 'location' => $location] = C::store();
    $product = $pinkS->product;
    [$navy] = P::variants($product, ['S']);
    P::priceList(['code' => 'navy-sku'], [$navy->id => [410_000]]);
    T::seed(fn () => app(VariantImages::class)->addFiles($product, $pinkS, [UploadedFile::fake()->image('first.jpg', 600, 900)]));
    T::seed(fn () => app(VariantImages::class)->addFiles($product, $navy, [UploadedFile::fake()->image('second.jpg', 600, 900)]));
    I::stock($location, $navy->id, 2);

    $page = visit("/san-pham/{$product->slug}?sku={$navy->sku}")
        ->assertSeeIn('[data-product-price]', '410.000')
        ->assertSeeIn('[data-variant-status]', $navy->sku)
        ->assertScript(<<<'JS'
            (() => {
                const state = JSON.parse(document.querySelector('[data-variant-state]').textContent);
                const id = Number(document.querySelector('input[name="variant_id"]').value);
                const expected = state.variants.find((variant) => variant.id === id).images;
                const shown = [...document.querySelectorAll('[data-gallery-slide]')].flatMap((slide, index) => slide.hidden ? [] : [index]);
                return expected.length === 1 && expected[0] === shown[0] && shown.length === 1;
            })()
            JS, true);
    $page->script("void (window.originalPicker = document.querySelector('[data-variant-picker] input[type=radio]'))");
    $page->script("document.querySelector('[data-variant-picker]').dispatchEvent(new Event('mouseenter'))");
    $page->assertScript(<<<'JS'
        new Promise((resolve) => {
            const input = document.querySelector('input[name="variant_id"]');
            if (!input.disabled) return resolve(true);
            const observer = new MutationObserver(() => {
                if (!input.disabled) {
                    observer.disconnect();
                    resolve(true);
                }
            });
            observer.observe(input, { attributes: true, attributeFilter: ['disabled'] });
            setTimeout(() => { observer.disconnect(); resolve(false); }, 3000);
        })
        JS, true);
    $page->assertScript("window.originalPicker === document.querySelector('[data-variant-picker] input[type=radio]')", true)
        ->assertSeeIn('[data-product-price]', '410.000')
        ->assertSeeIn('[data-variant-status]', $navy->sku)
        ->assertQueryStringHas('sku', $navy->sku)
        ->assertNoJavaScriptErrors();
});

it('PDP mở với ảnh chung, chọn SKU có ảnh riêng thì đổi ảnh và chọn SKU trống thì về ảnh chung', function () {
    Storage::fake('public');
    ['s' => $small, 'm' => $medium] = C::store();
    $product = $small->product;
    T::seed(function () use ($product, $small): void {
        $cover = app(MediaLibrary::class)->store(UploadedFile::fake()->image('chung.jpg', 600, 800));
        $product->commonImages()->create(['media_id' => $cover->id, 'role' => 'gallery', 'position' => 0]);
        app(VariantImages::class)->addFiles($product, $small, [UploadedFile::fake()->image('sku.jpg', 610, 810)]);
    });
    [$smallSize, $mediumSize] = T::seed(fn () => [$small->valueOf('size')->code, $medium->valueOf('size')->code]);
    $visible = "[...document.querySelectorAll('[data-gallery-slide]')].flatMap((slide, index) => slide.hidden ? [] : [index])";

    visit("/san-pham/{$product->slug}")
        ->assertScript($visible, [0])
        ->click("fieldset[data-option-axis=\"size\"] label:has(input[value=\"{$smallSize}\"])")
        ->assertSeeIn('[data-variant-status]', $small->sku)
        ->assertScript($visible, [1])
        ->click("fieldset[data-option-axis=\"size\"] label:has(input[value=\"{$mediumSize}\"])")
        ->assertSeeIn('[data-variant-status]', $medium->sku)
        ->assertScript($visible, [0])
        ->assertNoJavaScriptErrors();
});

it('ba trục (sản phẩm demo): trục chỉ còn một giá trị thì tự chọn; chọn chất liệu không có tổ hợp thì bỏ size, chờ chọn lại', function () {
    Storage::fake('public');
    $this->seed([StoreSeeder::class, CatalogSeeder::class]);
    $code = DemoProducts::THREE_AXIS;
    $sku = fn (string $combination): string => "{$code}-{$combination}";

    $page = visit('/san-pham/'.DemoProducts::slug($code, DemoProducts::all()[$code]['name']))->on()->mobile()
        ->click('fieldset[data-option-axis="color"] label:has(input[value="BLK"])')
        ->assertPresent('select[name="axis[material]"]')
        ->click('fieldset[data-option-axis="size"] label:has(input[value="L"])')
        // Đen / L chỉ có Cotton → tự chọn Cotton, ra SKU.
        ->assertSeeIn('[data-variant-status]', $sku('BLK-L-COT'))
        ->assertSeeIn('[data-product-price]', '390.000');

    $page->select('select[name="axis[material]"]', 'SLK')
        ->assertPresent('fieldset[data-option-axis="size"][data-missing]')
        ->assertMissing('[data-variant-status]')
        ->click('fieldset[data-option-axis="size"] label:has(input[value="S"])')
        ->assertSeeIn('[data-variant-status]', $sku('BLK-S-SLK'))
        ->assertSeeIn('[data-product-price]', '490.000')
        ->assertNoJavaScriptErrors();
});

it('thông báo riêng của SKU hiện, ẩn theo lựa chọn; câu chung luôn hiện (ADR-065)', function () {
    ['s' => $s, 'm' => $m] = C::store();
    app(Extensions::class)->contribute(StorefrontDisplay::TAG, SampleDisplay::class, 'vani.cod');
    $detail = $this->getJson('/api/storefront/v1/products/'.$s->product->slug)->json('data.notices');
    [$noticeFor] = collect($detail)->firstWhere('code', 'vani.cod.left')['variant_ids'];
    [$with, $without] = $noticeFor === $s->id ? [$s, $m] : [$m, $s];
    $size = fn ($variant): string => "label:has(input[name=\"axis[size]\"][value=\"{$variant->valueOf('size')->code}\"])";

    visit("/san-pham/{$s->product->slug}")
        ->assertVisible('[data-vani-notice="vani.cod.gift"]')
        ->assertMissing('[data-vani-notice="vani.cod.left"]')
        ->click($size($with))->assertVisible('[data-vani-notice="vani.cod.left"]')
        ->click($size($without))->assertMissing('[data-vani-notice="vani.cod.left"]')
        ->assertVisible('[data-vani-notice="vani.cod.gift"]')
        ->assertNoJavaScriptErrors();
});
