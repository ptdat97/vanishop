<?php

use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Pricing\Persistence\Models\Price;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/../../modules/Pricing/Tests/Feature/PricingTestHelpers.php';

/*
| Stabilization A5: "Đổi giá" ở danh sách sản phẩm có bước xem trước (thao tác hàng loạt có `preview_url`) trên trình duyệt thật.
*/

beforeEach(function () {
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage', 'pricing.view', 'pricing.manage']), 'staff');
    $this->product = T::product(null, ['product_code' => 'DAM01']);
    [$s, $m] = P::variants($this->product);
    $this->base = P::priceList(['code' => 'base'], [$s->id => [300_000], $m->id => [200_000]]);
});

it('xếp nút cạnh tiêu đề và giữ đủ bộ lọc trên cùng hàng ở màn hình rộng', function () {
    T::seed(function () {
        Category::factory()->create();
        ProductCollection::query()->create(['slug' => 'mua-he', 'status' => 'active', 'position' => 0]);
    });

    $page = visit('/admin/catalog/products')->resize(1440, 900);
    $page->assertScript(<<<'JS'
        (() => {
            const title = document.querySelector('[data-page-info]').getBoundingClientRect();
            const actions = document.querySelector('[data-page-actions]').getBoundingClientRect();
            const filters = [...document.querySelectorAll('[data-product-filters] :is(input[type="search"], [role="combobox"])')];
            const rowTop = filters[0].getBoundingClientRect().top;
            return actions.top < title.bottom && actions.left >= title.right
                && filters.length === 6 && filters.every((filter) => Math.abs(filter.getBoundingClientRect().top - rowTop) <= 1);
        })()
        JS)
        ->resize(390, 844)
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->assertNoJavaScriptErrors();
});

it('chọn sản phẩm → Đổi giá (giảm 10%) → xem trước số SKU và khoảng giá → xác nhận thì mới ghi', function () {
    $page = visit('/admin/catalog/products');

    $page->assertMissing('[data-product-bulk-bar]:visible')
        ->click('input[aria-label="Chọn DAM01"]')
        ->assertVisible('[data-product-bulk-bar]')
        ->click('[data-extension-action="price"]')
        ->click('[role="alertdialog"] button[type="submit"]')
        ->assertSee('1 sản phẩm, 2 SKU: giá niêm yết 200.000 ₫ – 300.000 ₫ → 180.000 ₫ – 270.000 ₫.');
    expect(Price::query()->where('price_list_id', $this->base->id)->orderBy('amount')->pluck('amount')->all())->toEqual([200_000, 300_000]);

    $page->click('[role="alertdialog"] button[type="submit"]')->assertSee('Đã đổi giá 2 biến thể của 1 sản phẩm');
    $page->assertNoJavaScriptErrors();
    expect(Price::query()->where('price_list_id', $this->base->id)->orderBy('amount')->pluck('amount')->all())->toEqual([180_000, 270_000]);
});

it('chọn bảng giá và xem trước rồi áp dụng ngay tại danh sách sản phẩm', function () {
    $sale = P::priceList(['code' => 'flash-sale', 'type' => 'sale'], []);
    T::seed(fn () => $sale->update(['name' => 'Sale cuối tuần']));
    $page = visit('/admin/catalog/products?q=DAM01');

    $page->click('input[aria-label="Chọn DAM01"]')
        ->click('[data-extension-action="add_to_price_list"]')
        ->assertVisible('[role="alertdialog"] button[type="submit"]:disabled')
        ->click('[role="alertdialog"] [aria-label="Bảng giá"]')->click('[role="option"] >> text=Sale cuối tuần')
        ->fill('[role="alertdialog"] input[required]', '10')
        ->click('[role="alertdialog"] button[type="submit"]')
        ->assertSee('Bảng Sale cuối tuần · 2/2 SKU đổi giá, bỏ qua 0 SKU.');
    expect($sale->prices()->count())->toBe(0);

    $page->click('[role="alertdialog"] button[type="submit"]')
        ->assertSee('Đã cập nhật giá 2 SKU.')
        ->assertPathIs('/admin/catalog/products')
        ->assertNoJavaScriptErrors();
    expect($sale->prices()->orderBy('amount')->pluck('amount')->all())->toBe([180_000, 270_000])
        ->and($this->base->prices()->orderBy('amount')->pluck('amount')->all())->toBe([200_000, 300_000]);
});

it('tự lọc, chọn toàn bộ kết quả một lần và giữ bộ lọc khi quay lại từ trang sửa', function () {
    foreach (range(1, 31) as $number) {
        T::product(null, ['product_code' => sprintf('OPS%02d', $number)]);
    }
    $search = 'input[aria-label="Tìm sản phẩm"]';

    $page = visit('/admin/catalog/products')->fill($search, 'OPS');
    $page->waitForText('Chọn tất cả 31 sản phẩm khớp bộ lọc')
        ->assertQueryStringHas('q', 'OPS')
        ->click('[data-select-matching] button')
        ->assertSee('Đã chọn tất cả 31 sản phẩm khớp bộ lọc')
        ->fill($search, 'OPS31')
        ->waitForText('Đang xem 1–1 trên 1 kết quả')
        ->assertDontSee('OPS30')
        ->assertQueryStringHas('q', 'OPS31')
        ->assertMissing('[data-product-bulk-bar]:visible')
        ->click('tr[aria-label="Mở OPS31"]')
        ->assertSee('Sửa: OPS31')
        ->click('a >> text=Quay lại')
        ->assertQueryStringHas('q', 'OPS31')
        ->assertValue($search, 'OPS31')
        ->click('button >> text=Xóa bộ lọc')
        ->waitForText('Chọn tất cả 32 sản phẩm khớp bộ lọc')
        ->assertQueryStringMissing('q')
        ->assertNoJavaScriptErrors();
});
