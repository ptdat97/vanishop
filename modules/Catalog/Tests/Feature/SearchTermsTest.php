<?php

use Illuminate\Support\Facades\Event;
use Modules\Catalog\Application\Search\SearchSynonyms;
use Modules\Catalog\Events\ProductsSearched;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

beforeEach(function () {
    skipOnMysqlSearch();
    $brand = Brand::factory()->create();
    foreach (['vay-lien-hoa' => 'Váy liền hoa', 'dam-lua-den' => 'Đầm lụa đen', 'chan-vay-xep' => 'Chân váy xếp'] as $slug => $name) {
        $variant = P::variants(T::product($brand->id, ['name' => $name, 'slug' => $slug]), ['S'])[0];
        P::priceList(['code' => "base-{$slug}"], [$variant->id => [300_000]]);
    }
    $this->search = fn (string $query): array => collect($this->getJson('/api/storefront/v1/products?q='.urlencode($query))->assertOk()->json('data'))->pluck('slug')->sort()->values()->all();
    $this->beacon = fn (string $query, string $browser = 'A') => $this->post('/api/storefront/v1/search/terms', ['q' => $query], ['Sec-Fetch-Site' => 'same-origin', 'User-Agent' => $browser])->assertNoContent();
});

it('từ đồng nghĩa: khách tìm cách gọi nào cũng thấy cả nhóm, có hiệu lực ngay sau khi lưu; các từ còn lại vẫn phải khớp', function () {
    expect(($this->search)('đầm'))->toBe(['dam-lua-den']);

    $this->actingAs(T::staff(), 'staff')->put('/admin/catalog/search/synonyms', ['synonyms' => "Đầm, váy liền\n\nchân váy, juýp"])->assertSessionHasNoErrors();

    expect(($this->search)('đầm'))->toBe(['dam-lua-den', 'vay-lien-hoa'])
        ->and(($this->search)('vay lien'))->toBe(['dam-lua-den', 'vay-lien-hoa'])
        ->and(($this->search)('đầm hoa'))->toBe(['vay-lien-hoa'])
        ->and(($this->search)('juyp'))->toBe(['chan-vay-xep'])
        // "váy" đứng một mình không phải "váy liền".
        ->and(($this->search)('váy'))->toBe(['chan-vay-xep', 'vay-lien-hoa']);
});

it('gợi ý khi gõ: tìm từ đồng nghĩa ra cả danh mục mang tên kia', function () {
    T::seed(fn () => Category::factory()->create(['slug' => 'vay-lien'])->syncTranslations(['vi' => ['name' => 'Váy liền']]));
    app(SearchSynonyms::class)->save('đầm, váy liền');

    $data = $this->getJson('/api/storefront/v1/search/suggestions?q='.urlencode('đầm'))->assertOk()->json('data');
    expect(array_column($data['categories'], 'name'))->toBe(['Váy liền'])->and($data['products'])->toHaveCount(2);
});

it('từ chối nhóm chỉ có một từ và từ nằm ở hai dòng', function () {
    $this->actingAs(T::staff(), 'staff');
    $this->put('/admin/catalog/search/synonyms', ['synonyms' => "đầm, váy liền\náo thun"])->assertSessionHasErrors(['synonyms' => __('catalog::messages.synonyms_group_size', ['line' => 2, 'max' => 12])]);
    $this->put('/admin/catalog/search/synonyms', ['synonyms' => "đầm, váy liền\ndam, áo dài"])->assertSessionHasErrors(['synonyms' => __('catalog::messages.synonyms_duplicate', ['line' => 2, 'phrase' => 'dam'])]);
    expect(app(SearchSynonyms::class)->text())->toBe('');
});

it('từ khoá khách tìm: phát event kèm số sản phẩm server đếm; cùng người tìm lại không tính, bỏ email và số điện thoại', function () {
    $this->searched = [];
    Event::listen(ProductsSearched::class, function (ProductsSearched $event): void {
        $this->searched[] = [$event->term, $event->results];
    });
    ($this->beacon)('Đầm  lụa');
    ($this->beacon)('dam lua');
    ($this->beacon)('dam lua', 'B');
    ($this->beacon)('quần bò', 'B');
    foreach (['a', 'khach@example.com', '0901 234 567', '+84 901-234-567'] as $ignored) {
        ($this->beacon)($ignored);
    }

    // "dam lua" của cùng người bị coi là trùng "Đầm  lụa".
    expect($this->searched)->toBe([['đầm lụa', 1], ['dam lua', 1], ['quần bò', 0]]);
});

it('xem cần catalog.view, sửa từ đồng nghĩa cần catalog.manage', function () {
    $this->actingAs(T::staff(['admin.access']), 'staff')->get('/admin/catalog/search')->assertForbidden();
    $this->actingAs(T::staff(['admin.access', 'catalog.view']), 'staff');
    $this->get('/admin/catalog/search')->assertOk();
    $this->put('/admin/catalog/search/synonyms', ['synonyms' => 'đầm, váy liền'])->assertForbidden();
});
