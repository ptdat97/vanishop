<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Persistence\Models\Price;
use Modules\Pricing\Persistence\Models\PriceList;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/../../modules/Pricing/Tests/Feature/PricingTestHelpers.php';
require_once __DIR__.'/../../modules/Inventory/Tests/Feature/InventoryTestHelpers.php';

/*
| Trang làm việc của bảng giá (thao tác gọn, đợt 1) trên trình duyệt thật.
*/

beforeEach(function () {
    $this->actingAs(T::staff(['admin.access', 'pricing.view', 'pricing.manage']), 'staff');
    $this->product = T::product();
    [$this->s, $this->m] = P::variants($this->product);
    P::priceList(['code' => 'base'], [$this->s->id => [299_000], $this->m->id => [299_000]]);
    $this->list = P::priceList(['code' => 'sale-1111', 'type' => 'sale', 'priority' => 10], []);
});

it('bảng giá trống mở được, gợi ý thêm sản phẩm', function () {
    visit("/admin/pricing/price-lists/{$this->list->id}/prices")->assertSee('Bảng giá chưa có sản phẩm')->assertNoJavaScriptErrors();
});

it('thêm sản phẩm → giảm 30% → xem trước → áp dụng: giá vào bảng, trang hiện −30%', function () {
    $page = visit("/admin/pricing/price-lists/{$this->list->id}/prices");

    $page->click('[data-add-products]')
        ->type('input[aria-label="Tìm sản phẩm"]', $this->product->product_code)
        ->click("[data-product=\"{$this->product->product_code}\"]")
        ->click('[data-continue]')
        ->type('input[aria-label="Giảm %"]', '30')
        ->click('[data-preview]')->assertSee('2 SKU đổi giá')
        ->click('[data-apply]')->assertSee('Đã cập nhật giá 2 SKU.')->assertSee('−30%');

    $page->assertNoJavaScriptErrors();
    expect(Price::query()->where('price_list_id', $this->list->id)->pluck('amount')->all())->toBe([209_000, 209_000]);
});

it('đến từ danh sách sản phẩm ("Đưa vào bảng giá…"): hộp thoại cách tính mở sẵn, giảm 20% → áp dụng', function () {
    $page = visit("/admin/pricing/price-lists/{$this->list->id}/prices?add={$this->product->id}");

    $page->assertSee('Đưa 1 sản phẩm vào')
        ->type('input[aria-label="Giảm %"]', '20')
        ->click('[data-preview]')->assertSee('2 SKU đổi giá')
        ->click('[data-apply]')->assertSee('Đã cập nhật giá 2 SKU.');

    $page->assertNoJavaScriptErrors();
    expect(Price::query()->where('price_list_id', $this->list->id)->pluck('amount')->all())->toBe([239_000, 239_000]);
});

it('đổi cách tính khi đang chờ xem trước: bỏ kết quả cũ, nút áp dụng vẫn tắt tới khi xem trước lại', function () {
    $page = visit("/admin/pricing/price-lists/{$this->list->id}/prices?add={$this->product->id}");

    // Làm chậm yêu cầu xem trước để kịp sửa cách tính trong lúc chờ.
    $page->script(<<<'JS'
        const original = window.fetch;
        window.fetch = (url, init) => String(url).includes('/bulk/preview')
            ? new Promise((resolve) => setTimeout(resolve, 800)).then(() => original(url, init))
            : original(url, init);
        JS);

    $page->type('input[aria-label="Giảm %"]', '20')
        ->click('[data-preview]')
        ->type('input[aria-label="Giảm %"]', '50')
        ->wait(1.5)
        ->assertDontSee('2 SKU đổi giá')
        ->assertDisabled('[data-apply]')
        ->click('[data-preview]')->assertSee('2 SKU đổi giá')
        ->click('[data-apply]')->assertSee('Đã cập nhật giá 2 SKU.');

    $page->assertNoJavaScriptErrors();
    expect(Price::query()->where('price_list_id', $this->list->id)->pluck('amount')->all())->toBe([150_000, 150_000]);
});

it('bảng giá niêm yết: chỉ xem, chỉ đường sửa giá ở sản phẩm', function () {
    $base = PriceList::query()->where('code', 'base')->sole();

    visit("/admin/pricing/price-lists/{$base->id}/prices")->assertSee('chỉ xem ở đây')->assertSee('Sửa giá ở danh sách sản phẩm')->assertDontSee('Thêm sản phẩm')->assertNoJavaScriptErrors();
});

it('nhập giá từ file: chọn tệp, xem trước giá mới và dòng lỗi, áp dụng rồi về bảng giá', function () {
    $path = tempnam(sys_get_temp_dir(), 'gia').'.csv';
    file_put_contents($path, "SKU;Giá\n{$this->s->sku};150.000\nKHONG-CO;1000\n");

    $page = visit("/admin/pricing/price-lists/{$this->list->id}/prices");
    $page->click('[data-import]')->attach('input[type="file"]', $path)->click('[data-import-submit]')
        ->assertSee('Xem trước: ')->assertSee('KHONG-CO')->assertSee('Không có SKU')->assertSee('150.000');
    expect(Price::query()->where('price_list_id', $this->list->id)->where('variant_id', $this->s->id)->value('amount'))->not->toBe(150_000);
    $page->click('[data-apply]')->assertSee('Đã nhập file: cập nhật 1 giá.');

    $page->assertNoJavaScriptErrors();
    expect(Price::query()->where('price_list_id', $this->list->id)->pluck('amount', 'variant_id')->all())->toBe([$this->s->id => 150_000]);
});

it('dán hai dòng giá từ Excel và cập nhật cùng lúc', function () {
    visit("/admin/pricing/price-lists/{$this->list->id}/prices")
        ->click('[data-import]')
        ->fill('[data-paste-prices]', "SKU\tGiá\tGiá gạch\n{$this->s->sku}\t180.000\t220.000\n{$this->m->sku}\t200000\t")
        ->click('[data-import-submit]')
        ->click('[data-apply]')
        ->assertValue('input[aria-label="Giá '.$this->s->sku.'"]', '180.000')
        ->assertValue('input[aria-label="Giá '.$this->m->sku.'"]', '200.000')
        ->assertNoJavaScriptErrors();

    expect(Price::query()->where('price_list_id', $this->list->id)->pluck('amount', 'variant_id')->all())
        ->toMatchArray([$this->s->id => 180_000, $this->m->id => 200_000]);
});

it('SkuPicker: mặc định hiện sản phẩm; mở rộng để chọn từng SKU; lựa chọn giữ khi tìm tiếp', function () {
    $other = T::product();
    P::variants($other);
    $page = visit("/admin/pricing/price-lists/{$this->list->id}/prices");

    $page->click('[data-add-products]')
        ->type('input[aria-label="Tìm sản phẩm"]', $this->product->product_code)
        ->assertSee($this->product->product_code)->assertDontSee($this->s->sku)
        ->click("[data-expand=\"{$this->product->product_code}\"]")->assertSee($this->s->sku)->assertSee($this->m->sku)
        ->click("[data-sku=\"{$this->m->sku}\"]")->assertSee('Đã chọn 1 SKU')
        ->clear('input[aria-label="Tìm sản phẩm"]')->type('input[aria-label="Tìm sản phẩm"]', $other->product_code)
        ->click("[data-product=\"{$other->product_code}\"]")->assertSee('Đã chọn 3 SKU')
        ->click('[data-continue]')
        ->click('label:has-text("Đồng giá")')->type('input[aria-label="Đồng giá"]', '99000')
        ->click('[data-preview]')->assertSee('3 SKU đổi giá')
        ->click('[data-apply]')->assertSee('Đã cập nhật giá 3 SKU.');

    $page->assertNoJavaScriptErrors();
    expect(Price::query()->where('price_list_id', $this->list->id)->pluck('variant_id')->all())->not->toContain($this->s->id)
        ->and(Price::query()->where('price_list_id', $this->list->id)->count())->toBe(3);
});

it('đóng hộp thêm SKU còn thay đổi thì hỏi lại và giữ lựa chọn nếu ở lại', function () {
    $page = visit("/admin/pricing/price-lists/{$this->list->id}/prices")
        ->click('[data-add-products]')
        ->type('input[aria-label="Tìm sản phẩm"]', $this->product->product_code)
        ->click("[data-product=\"{$this->product->product_code}\"]")
        ->keys('[role="dialog"]', 'Escape')
        ->assertSee('Đóng khi còn thay đổi chưa lưu?');

    $page->click('[role="alertdialog"] button[type="button"]')
        ->assertDontSee('Đóng khi còn thay đổi chưa lưu?')
        ->assertScript("!document.querySelector('[data-continue]').disabled", true)
        ->keys('[role="dialog"]', 'Escape')
        ->click('[role="alertdialog"] button[type="submit"]')
        ->assertMissing('[data-continue]')
        ->assertScript("document.activeElement?.matches('[data-add-products]')", true)
        ->assertNoJavaScriptErrors();
});

it('máy tính bảng dọc (768px): ô nhập giá và ô tồn trong bảng không bị ép hẹp, trang không tràn ngang', function () {
    I::stock(I::location(), $this->s->id, 5);
    P::priceList(['code' => 'tablet', 'type' => 'sale'], [$this->s->id => [199_000]]);
    $list = PriceList::query()->where('code', 'tablet')->sole();
    $this->actingAs(T::staff(['*']), 'staff');
    $page = visit('/admin')->resize(768, 1024);
    foreach (["/admin/pricing/price-lists/{$list->id}/prices" => ['[data-money-input] input', 140], '/admin/inventory/stock' => ['input[data-cell]', 80]] as $path => [$input, $width]) {
        $page->navigate($path)->assertPresent(".vani-table {$input}");
        expect($page->script("() => document.querySelector('.vani-table {$input}').getBoundingClientRect().width"))->toBeGreaterThanOrEqual($width, $path)
            ->and($page->script('() => document.documentElement.scrollWidth'))->toBeLessThanOrEqual(768, $path);
    }
    $page->assertNoJavaScriptErrors();
});
