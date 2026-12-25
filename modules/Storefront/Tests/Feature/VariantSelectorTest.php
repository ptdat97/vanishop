<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Application\Media\ImageSizes;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Application\Products\ProductOptions;
use Modules\Catalog\Application\Products\VariantImages;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Catalog\Persistence\Models\OptionType;
use Modules\Catalog\Persistence\Models\OptionValue;
use Modules\Catalog\Persistence\Models\ProductOptionValue;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

function variantPickerDom(string $html): DOMXPath
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);

    return new DOMXPath($document);
}

beforeEach(function () {
    ['brand' => $brand, 's' => $this->pinkS, 'm' => $this->pinkM, 'location' => $this->location] = C::store();
    $product = $this->pinkS->product;
    // Màu thứ hai hết hàng: không được chọn sẵn, size bị khoá.
    [$this->navyS] = P::variants($product, ['S']);
    I::stock($this->location, $this->navyS->id, 0);
    P::priceList(['code' => 'navy'], [$this->navyS->id => [300_000]]); // có giá — bị khoá vì hết hàng
    $this->slug = T::seed(fn () => $product->slugFor('vi'));
    $this->pink = T::seed(fn () => $this->pinkS->valueOf('color')?->code);
    $this->navy = T::seed(fn () => $this->navyS->valueOf('color')?->code);
});

it('SSR dựng một hàng mỗi trục, giữ size chưa chọn và không lặp giá hoặc ảnh trên từng input', function () {
    $html = $this->get("/san-pham/{$this->slug}")->assertOk()->getContent();
    $dom = variantPickerDom($html);

    expect($dom->query('//fieldset[@data-option-axis]')->length)->toBe(2)
        ->and($dom->query('//input[@name="axis[color]" and @checked]')->item(0)->getAttribute('value'))->toBe($this->pink)
        ->and($dom->query('//fieldset[@data-option-axis="size" and @data-missing]')->length)->toBe(1)
        ->and($dom->query('//label[@data-option-status="sold_out"]/input[@name="axis[color]"]')->item(0)->getAttribute('value'))->toBe($this->navy)
        ->and($dom->query('//p[@data-variant-status and @hidden]')->length)->toBe(1)
        // Màu chọn sẵn → nút "Chọn lại" hiện (giữa bên phải cụm trục).
        ->and($dom->query('//div[@data-variant-picker]//button[@type="button" and @data-variant-reset and not(@hidden)]')->item(0)?->textContent)->toBe(__('theme::product.reset_selection'))
        ->and($html)->not->toContain('data-price-html=', 'data-images=')
        ->and(substr_count($html, 'data-variant-state'))->toBe(1);
});

it('thêm giỏ từ trang sản phẩm: SKU phải mang giá trị trục đầu đang chọn (đổi màu sau khi đã chọn size); đúng màu thì vào giỏ', function () {
    $this->post('/gio-hang', ['variant_id' => $this->pinkS->id, 'axis' => ['color' => $this->navy]])->assertSessionHasErrors('variant_id');
    $this->post('/gio-hang', ['variant_id' => $this->pinkS->id, 'axis' => ['color' => $this->pink]])->assertSessionHasNoErrors();
    // Chọn trục đầu mà chưa chọn SKU: báo còn thiếu tuỳ chọn; JS báo theo tên trục (data-choose-message).
    $this->post('/gio-hang', ['axis' => ['color' => $this->pink]])->assertSessionHasErrors(['variant_id' => __('storefront::messages.choose_remaining')]);

    // API không gửi màu → không đổi hành vi.
    $cart = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $this->postJson("/api/storefront/v1/carts/{$cart->json('data.id')}/lines", ['variant_id' => $this->pinkM->id], ['X-Vani-Cart-Token' => $cart->json('meta.token')])->assertOk();
});

it('link SKU giữ đúng lựa chọn, giá và nút mua ngay cả khi biến thể hết hàng', function () {
    $path = "/san-pham/{$this->slug}";
    $dom = variantPickerDom($this->get($path.'?sku='.strtolower($this->navyS->sku))->assertOk()->getContent());

    expect($dom->query('//input[@name="axis[color]" and @checked]')->item(0)->getAttribute('value'))->toBe($this->navy)
        ->and($dom->query('//input[@name="axis[size]" and @checked]')->length)->toBe(1)
        ->and($dom->query('//span[@data-variant-sku]')->item(0)->textContent)->toContain($this->navyS->sku)
        ->and($dom->query('//p[@data-product-price]')->item(0)->textContent)->toContain('300.000')
        ->and($dom->query('//button[@data-pdp-purchase and @disabled]')->length)->toBe(1)
        ->and($dom->query('//input[@name="variant_id" and @disabled]')->length)->toBe(1);

    I::stock($this->location, $this->navyS->id, 3);
    $dom = variantPickerDom($this->get($path.'?sku='.$this->navyS->sku)->assertOk()->getContent());
    expect($dom->query('//button[@data-pdp-purchase and not(@disabled)]')->length)->toBe(1);

    $dom = variantPickerDom($this->get($path.'?sku=KHONG-CO')->assertOk()->getContent());
    expect($dom->query('//input[@name="axis[color]" and @checked]')->item(0)->getAttribute('value'))->toBe($this->pink)
        ->and($dom->query('//fieldset[@data-option-axis="size" and @data-missing]')->length)->toBe(1);
});

it('một trục chỉ chọn SKU khi khách chọn size hoặc mở link SKU', function () {
    $product = T::product(null, ['name' => 'Tất cổ ngắn']);
    $sizes = T::seed(fn () => [OptionValue::factory()->size()->create(['code' => 'F1']), OptionValue::factory()->size()->create(['code' => 'F2'])]);
    T::optionValues($product, ...$sizes);
    [$first, $second] = T::seed(fn () => array_map(fn (OptionValue $size) => app(ProductOptions::class)->createVariant($product, [$size->id]), $sizes));
    P::priceList(['code' => 'socks'], [$first->id => [50_000], $second->id => [50_000]]);
    I::stock($this->location, $first->id, 5);
    I::stock($this->location, $second->id, 5);

    $path = '/san-pham/'.T::seed(fn () => $product->slugFor('vi'));
    $html = $this->get($path)->assertOk()->getContent();
    $dom = variantPickerDom($html);
    expect($dom->query('//input[@name="axis[size]" and @checked]')->length)->toBe(0)
        ->and($dom->query('//button[@data-variant-reset and @hidden]')->length)->toBe(1) // chưa chọn gì → ẩn
        ->and($dom->query('//fieldset[@data-option-axis]')->length)->toBe(1)
        ->and($dom->query('//input[@name="variant_id"]')->item(0)->getAttribute('value'))->toBe('');

    $dom = variantPickerDom($this->get($path.'?sku='.$first->sku)->assertOk()->getContent());
    expect($dom->query('//input[@name="axis[size]" and @checked]')->item(0)->getAttribute('value'))->toBe('F1')
        ->and($dom->query('//input[@name="variant_id"]')->item(0)->getAttribute('value'))->toBe((string) $first->id);
});

it('ba trục render từ SSR và form Blade tìm đúng SKU khi chưa có JavaScript', function () {
    $product = T::product(null, ['name' => 'Giày da']);
    [$material, $leather, $color, $size] = T::seed(function () {
        $material = OptionType::factory()->create(['code' => 'material', 'display_type' => 'dropdown']);
        $material->syncTranslations(['vi' => ['name' => 'Chất liệu']]);
        $leather = OptionValue::factory()->create(['option_type_id' => $material->id, 'code' => 'LEATHER']);
        $leather->syncTranslations(['vi' => ['name' => 'Da bò']]);

        return [$material, $leather, OptionValue::factory()->color()->create(['code' => 'BRN']), OptionValue::factory()->size()->create(['code' => '42'])];
    });
    T::optionValues($product, $leather, $color, $size);
    $variant = T::seed(fn () => app(ProductOptions::class)->createVariant($product, [$leather->id, $color->id, $size->id]));
    P::priceList(['code' => 'shoes'], [$variant->id => [900_000]]);
    I::stock($this->location, $variant->id, 2);

    $html = $this->get('/san-pham/'.T::seed(fn () => $product->slugFor('vi')))->assertOk()->getContent();
    $dom = variantPickerDom($html);
    expect($dom->query('//select[@name="axis[material]"]/option[@selected]')->item(0)->getAttribute('value'))->toBe('LEATHER')
        ->and($dom->query('//fieldset[@data-option-axis]')->length)->toBe(3)
        ->and($dom->query('//fieldset[@data-missing]')->length)->toBe(2);

    $form = ['pdp_product' => $product->slug, 'axis' => ['material' => 'LEATHER', 'color' => 'BRN', 'size' => '42']];
    $this->post('/gio-hang', array_replace_recursive($form, ['axis' => ['size' => '41']]))->assertSessionHasErrors('variant_id');
    $this->post('/gio-hang', $form)->assertSessionHasNoErrors();
    $this->get('/gio-hang')->assertOk()->assertSee('Giày da')->assertSee($variant->sku);
    $cart = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $this->postJson("/api/storefront/v1/carts/{$cart->json('data.id')}/lines", $form, ['X-Vani-Cart-Token' => $cart->json('meta.token')])
        ->assertUnprocessable()->assertJsonPath('error.code', 'validation.failed');
});

it('dữ liệu cho bộ chọn tương tác (mỗi trục một hàng): trục và giá trị có SKU, giá trị từng trục của SKU, mua được, giá, ảnh của SKU theo vị trí slide', function () {
    Storage::fake('public');
    $product = $this->pinkS->product;
    T::seed(fn () => app(VariantImages::class)->addFiles($product, $this->pinkS, [UploadedFile::fake()->image('hong.jpg', 600, 900)]));
    T::seed(fn () => app(VariantImages::class)->addFiles($product, $this->navyS, [UploadedFile::fake()->image('navy.jpg', 610, 900)]));

    $html = $this->get("/san-pham/{$this->slug}")->assertOk()->getContent();
    expect($html)->toContain('data-variant-picker');
    preg_match('#<script type="application/json" data-variant-state>(.*?)</script>#s', $html, $match);
    $state = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    $variants = collect($state['variants'])->keyBy('id');
    [$pink, $navy] = [$variants[$this->pinkS->id], $variants[$this->navyS->id]];

    expect(array_column($state['options'], 'code'))->toBe(['color', 'size'])
        ->and(array_column($state['options'][0]['values'], 'code'))->toBe([$this->pink, $this->navy])
        ->and($pink['values'])->toBe(['color' => $this->pinkS->valueOf('color')->id, 'size' => $this->pinkS->valueOf('size')->id])
        ->and($pink['purchasable'])->toBeTrue()
        ->and($navy['purchasable'])->toBeFalse() // hết hàng
        ->and($navy['availability'])->toBe('out_of_stock')
        ->and($navy['price_html'])->toContain('300.000')
        ->and($pink['images'])->toHaveCount(1)
        ->and($navy['images'])->toHaveCount(1)
        ->and($pink['images'])->not->toBe($navy['images'])
        ->and($variants[$this->pinkM->id]['images'])->toBe([])
        ->and($state['labels']['choose'])->toBe(__('storefront::messages.choose_option', ['name' => ':name']));
});

it('ảnh nhãn theo sản phẩm thay cho kiểu hiển thị; không có thì hiện ô màu; trục thả xuống có ảnh nhãn hiện thành ô', function () {
    Storage::fake('public');
    $pinkRow = fn () => ProductOptionValue::query()->where('option_value_id', $this->pinkS->valueOf('color')->id);
    $url = T::seed(function () use ($pinkRow) {
        OptionValue::query()->whereKey($this->navyS->valueOf('color')->id)->update(['hex' => '#172554']);
        $mediaId = app(MediaLibrary::class)->store(UploadedFile::fake()->image('nhan.jpg', 300, 400))->id;
        $pinkRow()->update(['image_media_id' => $mediaId]);

        return app(MediaUrls::class)->url($mediaId, 160, ImageSizes::PRODUCT);
    });
    $page = fn () => variantPickerDom($this->get("/san-pham/{$this->slug}")->assertOk()->getContent());
    $label = fn (DOMXPath $dom, string $code) => $dom->query('//input[@name="axis[color]" and @value="'.$code.'"]/parent::label')->item(0);

    $dom = $page();
    $image = $dom->query('.//img', $label($dom, $this->pink))->item(0);
    $sizeLabel = $dom->query('//input[@name="axis[size]"]/parent::label')->item(0);
    expect($image?->getAttribute('src'))->toBe($url)->toContain('-w160')
        ->and($image->getAttribute('width'))->toBe('48')
        ->and($image->getAttribute('height'))->toBe('72')
        ->and($image->getAttribute('class'))->toContain('aspect-[2/3]', 'object-cover')
        ->and($dom->query('.//img', $label($dom, $this->navy))->length)->toBe(0)
        ->and($label($dom, $this->navy)->getAttribute('class'))->toContain('rounded-[var(--radius-full)]', 'size-11')
        ->and($sizeLabel->getAttribute('class'))->toContain('rounded-[var(--radius-theme)]', 'min-h-11', 'min-w-11')
        ->and($dom->query('.//img', $sizeLabel)->length)->toBe(0);
    $this->getJson("/api/storefront/v1/products/{$this->slug}")->assertOk()
        ->assertJsonPath('data.options.0.values.0.label_image_url', $url)
        ->assertJsonPath('data.options.0.values.1.label_image_url', null);

    // Trục thả xuống: có ảnh nhãn → ô (radio) thay cho <select>; bỏ ảnh → lại <select>.
    T::seed(fn () => OptionType::query()->where('code', OptionType::COLOR)->update(['display_type' => 'dropdown']));
    $dom = $page();
    expect($dom->query('//select[@name="axis[color]"]')->length)->toBe(0)
        ->and($dom->query('//input[@type="radio" and @name="axis[color]"]')->length)->toBe(2);
    T::seed(fn () => $pinkRow()->update(['image_media_id' => null]));
    expect($page()->query('//select[@name="axis[color]"]')->length)->toBe(1);
});

it('bộ chọn tương tác gửi mọi trục kèm SKU: server nhận khi SKU khớp mọi trục, chặn khi lệch trục sau', function () {
    $size = $this->pinkS->valueOf('size')->code;
    $this->post('/gio-hang', ['variant_id' => $this->pinkS->id, 'axis' => ['color' => $this->pink, 'size' => $size]])->assertSessionHasNoErrors();
    $this->post('/gio-hang', ['variant_id' => $this->pinkM->id, 'axis' => ['color' => $this->pink, 'size' => $size]])->assertSessionHasErrors('variant_id');
});
