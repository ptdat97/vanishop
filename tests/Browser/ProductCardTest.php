<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Modules\Catalog\Application\Products\VariantImages;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Hooks\HookManager;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Thẻ sản phẩm trong danh sách: ô màu đổi ảnh và link sang đúng màu; nút thêm nhanh mở biểu mẫu mua của trang sản phẩm ngay
| trong ngăn, trang danh sách giữ nguyên.
*/

beforeEach(function () {
    Storage::fake('public');
    ['s' => $this->s, 'brand' => $this->brand, 'location' => $this->location] = C::store();
    $this->product = $this->s->product;
    [$this->second] = P::variants($this->product, ['S']);
    P::priceList([], [$this->second->id => [350_000]]);
    I::stock($this->location, $this->second->id, 5);
    T::seed(function (): void {
        app(VariantImages::class)->addFiles($this->product, $this->s, [UploadedFile::fake()->image('mau-1.jpg', 600, 900)]);
        app(VariantImages::class)->addFiles($this->product, $this->second, [UploadedFile::fake()->image('mau-2.jpg', 610, 900)]);
    });
    $this->path = '/thuong-hieu/'.$this->brand->slug;
    $this->card = '[data-vani-product="'.$this->product->slug.'"]';
});

it('bấm ô màu: ảnh thẻ đổi theo màu và mở trang sản phẩm đúng SKU của màu', function () {
    $swatch = "{$this->card} [data-sku=\"{$this->second->sku}\"]";
    $page = visit($this->path)->resize(1280, 844);
    $page->click($swatch)
        ->assertAttribute($swatch, 'aria-pressed', 'true')
        ->assertScript("document.querySelector('{$this->card} .vani-product-card-media > img').getAttribute('src') === document.querySelector('".addslashes($swatch)."').dataset.image", true)
        ->assertNotPresent("{$this->card} [data-vani-card-hover]")
        ->click("{$this->card} h3 a")
        ->assertPathIs('/san-pham/'.$this->product->slug)
        ->assertQueryStringHas('sku', $this->second->sku)
        ->assertNoJavaScriptErrors();
});

it('thêm nhanh: thiếu lựa chọn thì báo tại chỗ, chọn đủ thì vào giỏ; địa chỉ trang không đổi, đóng ngăn trả focus về nút', function (int $width) {
    $quick = "{$this->card} [data-vani-quick-add]";
    $form = '#vani-quick-add form[data-variant-form]';
    $page = visit($this->path)->resize($width, 844);
    $page->click($quick)->assertVisible($form)
        ->keys('#vani-quick-add', 'Escape')->assertMissing($form)
        ->assertScript("document.activeElement?.matches('[data-vani-quick-add]')", true)
        ->click($quick)->assertVisible($form)
        ->click("{$form} [data-pdp-purchase]")
        ->assertVisible("{$form} [data-vani-error-for=\"variant_id\"]");
    $optionIds = json_encode($this->second->optionValues()->pluck('option_values.id')->all());
    $page->script(<<<JS
        () => {
            for (const id of {$optionIds}) document.querySelector('#vani-quick-add [data-option-id="' + id + '"]').click();
        }
    JS);
    $page->assertSeeIn('#vani-quick-add [data-variant-sku]', $this->second->sku)
        ->assertScript('window.location.pathname + window.location.search', $this->path)
        ->assertScript("(() => { const ids = [...document.querySelectorAll('[id]')].map((e) => e.id); return ids.length === new Set(ids).size; })()", true)
        ->click("{$form} [data-pdp-purchase]")
        ->assertVisible('[data-vani-offcanvas-cart][open]')
        ->assertScript("document.getElementById('vani-quick-add').open", false)
        ->assertSeeIn('[data-vani-mini-cart-body] ul', '350.000')
        ->assertNoJavaScriptErrors();
})->with([390, 1280]);

it('sản phẩm hết hàng không có nút thêm nhanh', function () {
    $product = T::product($this->brand->id, ['name' => 'Áo hết hàng']);
    $variant = P::variants($product, ['S'])[0];
    P::priceList([], [$variant->id => [200_000]]);
    I::stock($this->location, $variant->id, 0);

    visit($this->path)
        ->assertPresent("{$this->card} [data-vani-quick-add]")
        ->assertPresent("[data-vani-product=\"{$product->slug}\"]")
        ->assertNotPresent("[data-vani-product=\"{$product->slug}\"] [data-vani-quick-add]");
});

it('nhãn dài trên thẻ hai cột luôn một dòng, phần số liệu nối sau hiện đủ', function (int $width) {
    $hooks = app(HookManager::class);
    $hooks->onSlot('vani.storefront.plp.card_badges', fn () => new HtmlString(Blade::render(
        '<x-vani::product-card-label text="ƯU ĐÃI CUỐI NĂM CHO THÀNH VIÊN" suffix="còn 120" class="bg-primary text-surface" data-test-label />',
    )));
    $hooks->onSlot('vani.storefront.plp.card_badges.right', fn () => new HtmlString('<span style="width:44px;height:44px"></span>'));

    visit($this->path)->resize($width, 844)->assertScript(<<<JS
        (() => {
            const label = document.querySelector('{$this->card} [data-test-label]');
            const suffix = label.querySelector('[data-vani-label-suffix]');
            const [box, tail, frame] = [label, suffix, label.closest('.vani-product-card-media')].map((node) => node.getBoundingClientRect());
            return box.height < 24 && suffix.scrollWidth <= suffix.clientWidth + 1 && tail.right <= box.right && box.right <= frame.right - 44;
        })()
        JS, true);
})->with([360, 390]);
