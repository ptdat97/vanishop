<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Application\Products\ProductOptions;
use Modules\Catalog\Application\Products\VariantImages;
use Modules\Catalog\Persistence\Models\OptionType;
use Modules\Catalog\Persistence\Models\OptionValue;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Bộ chọn biến thể trên trang sản phẩm (ADR-045, 1–3 trục): trục đầu là radio `axis[<mã loại>]` (ô màu / nút / danh sách),
| mỗi giá trị một nhóm SKU theo các trục còn lại, chỉ nhóm của giá trị đang chọn hiện ra (CSS :has, không cần JS). Một trục:
| chọn thẳng SKU. Giá từng SKU sẵn để JS thay. Server chặn SKU không mang giá trị trục đầu đã chọn.
*/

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

it('swatch cho mỗi màu, màu còn hàng được chọn sẵn; mỗi màu một nhóm size; size hết hàng bị khoá; giá từng biến thể sẵn cho JS', function () {
    $html = $this->get("/san-pham/{$this->slug}")->assertOk()->getContent();

    expect($html)->toContain('name="axis[color]" value="'.$this->pink.'"')
        ->and($html)->toContain('name="axis[color]" value="'.$this->navy.'"')
        ->and($html)->toMatch('/name="axis\\[color\\]" value="'.preg_quote($this->pink, '/').'"[^>]*checked/')
        ->and($html)->not->toMatch('/name="axis\\[color\\]" value="'.preg_quote($this->navy, '/').'"[^>]*checked/')
        ->and($html)->toContain('<fieldset data-option-group="'.$this->pink.'"')
        ->and($html)->toContain('<fieldset data-option-group="'.$this->navy.'"')
        ->and($html)->toMatch('/value="'.$this->navyS->id.'"[^>]*disabled/')
        ->and($html)->toContain('data-price-html=')
        ->and($html)->toContain('300.000');
});

it('thêm giỏ từ trang sản phẩm: SKU phải mang giá trị trục đầu đang chọn (đổi màu sau khi đã chọn size); đúng màu thì vào giỏ', function () {
    $this->post('/gio-hang', ['variant_id' => $this->pinkS->id, 'axis' => ['color' => $this->navy]])->assertSessionHasErrors('variant_id');
    $this->post('/gio-hang', ['variant_id' => $this->pinkS->id, 'axis' => ['color' => $this->pink]])->assertSessionHasNoErrors();
    // Chọn trục đầu mà chưa chọn SKU: báo còn thiếu tuỳ chọn; JS báo theo tên trục (data-choose-message).
    $this->post('/gio-hang', ['axis' => ['color' => $this->pink]])->assertSessionHasErrors(['variant_id' => __('storefront::messages.choose_remaining')]);
    expect($this->get("/san-pham/{$this->slug}")->getContent())->toContain('data-choose-message="'.e(__('storefront::messages.choose_option', ['name' => 'Size'])).'"');

    // API không gửi màu → không đổi hành vi.
    $cart = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $this->postJson("/api/storefront/v1/carts/{$cart->json('data.id')}/lines", ['variant_id' => $this->pinkM->id], ['X-Vani-Cart-Token' => $cart->json('meta.token')])->assertOk();
});

it('link ?sku=<mã SKU>: chọn sẵn màu và size của SKU đó; SKU hết hàng/lạ → giữ mặc định', function () {
    I::stock($this->location, $this->navyS->id, 3); // navy còn hàng
    $html = $this->get("/san-pham/{$this->slug}?sku=".strtolower($this->navyS->sku))->assertOk()->getContent();
    expect($html)->toMatch('/name="axis\\[color\\]" value="'.preg_quote($this->navy, '/').'"[^>]*checked/')
        ->and($html)->toMatch('/value="'.$this->navyS->id.'"[^>]*checked/');

    $html = $this->get("/san-pham/{$this->slug}?sku=KHONG-CO")->assertOk()->getContent();
    expect($html)->toMatch('/name="axis\\[color\\]" value="'.preg_quote($this->pink, '/').'"[^>]*checked/');
});

it('một trục (chỉ size): chọn thẳng SKU, SKU mặc định chọn sẵn, không có nhóm phụ', function () {
    $product = T::product(null, ['name' => 'Tất cổ ngắn']);
    $sizes = T::seed(fn () => [OptionValue::factory()->size()->create(['code' => 'F1']), OptionValue::factory()->size()->create(['code' => 'F2'])]);
    T::optionValues($product, ...$sizes);
    [$first, $second] = T::seed(fn () => array_map(fn (OptionValue $size) => app(ProductOptions::class)->createVariant($product, [$size->id]), $sizes));
    P::priceList(['code' => 'socks'], [$first->id => [50_000], $second->id => [50_000]]);
    I::stock($this->location, $first->id, 5);
    I::stock($this->location, $second->id, 5);

    $html = $this->get('/san-pham/'.T::seed(fn () => $product->slugFor('vi')))->assertOk()->getContent();
    expect($html)->toMatch('/name="variant_id" value="'.$first->id.'"[^>]*data-option-value="F1"[^>]*checked/')
        ->and($html)->not->toContain('<fieldset data-option-group')
        ->and($html)->not->toContain('name="axis[');
});

it('ba trục, trục đầu kiểu danh sách thả xuống: nhóm SKU nhãn theo hai trục còn lại', function () {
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
    expect($html)->toContain('<select name="axis[material]"')
        ->and($html)->toMatch('/<option value="LEATHER" data-primary data-option-value="LEATHER"[^>]*selected/')
        ->and($html)->toContain('<fieldset data-option-group="LEATHER"')
        ->and($html)->toMatch('/name="variant_id" value="'.$variant->id.'"/')
        ->and($html)->toContain('Màu '.$color->code.' / 42')
        ->and($html)->toContain(e(__('storefront::messages.choose_option', ['name' => 'Màu, Size'])));
    $this->post('/gio-hang', ['variant_id' => $variant->id, 'axis' => ['material' => 'LEATHER']])->assertSessionHasNoErrors();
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

it('bộ chọn tương tác gửi mọi trục kèm SKU: server nhận khi SKU khớp mọi trục, chặn khi lệch trục sau', function () {
    $size = $this->pinkS->valueOf('size')->code;
    $this->post('/gio-hang', ['variant_id' => $this->pinkS->id, 'axis' => ['color' => $this->pink, 'size' => $size]])->assertSessionHasNoErrors();
    $this->post('/gio-hang', ['variant_id' => $this->pinkM->id, 'axis' => ['color' => $this->pink, 'size' => $size]])->assertSessionHasErrors('variant_id');
});
