<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Search\SearchSynonyms;
use Modules\Catalog\Application\Search\SearchTerms;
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

it('đếm từ khoá: gộp có dấu và không dấu, cùng người tìm lại không cộng thêm, bỏ email và số điện thoại', function () {
    ($this->beacon)('Đầm  lụa');
    ($this->beacon)('dam lua');
    ($this->beacon)('dam lua', 'B');
    ($this->beacon)('quần bò', 'B');
    foreach (['a', 'khach@example.com', '0901 234 567', '+84 901-234-567'] as $ignored) {
        ($this->beacon)($ignored);
    }

    expect(DB::table('search_term_daily')->orderBy('term_key')->get(['term_key', 'term', 'searches', 'results'])->map(fn (object $row): array => (array) $row)->all())->toEqual([
        ['term_key' => 'dam lua', 'term' => 'đầm lụa', 'searches' => 2, 'results' => 1],
        ['term_key' => 'quan bo', 'term' => 'quần bò', 'searches' => 1, 'results' => 0],
    ]);
});

it('trang Tìm kiếm: cộng lượt theo khoảng ngày, lọc từ khoá không ra sản phẩm theo lượt tìm gần nhất', function () {
    $row = fn (int $daysAgo, string $term, int $searches, int $results): array => ['day' => now()->subDays($daysAgo)->toDateString(), 'term_key' => $term, 'term' => $term, 'searches' => $searches, 'results' => $results];
    DB::table('search_term_daily')->insert([
        $row(20, 'dam', 5, 0), $row(2, 'dam', 3, 4), // nay đã có hàng
        $row(3, 'juyp', 4, 0), $row(60, 'juyp', 9, 0), $row(500, 'cu', 1, 0),
    ]);
    $this->actingAs(T::staff(), 'staff');

    $rows = fn (string $query = ''): array => $this->get('/admin/catalog/search'.$query)->assertOk()->inertiaProps('terms');
    expect(array_map(fn (array $term): array => [$term['term'], $term['searches'], $term['results']], $rows()))->toBe([['dam', 8, 4], ['juyp', 4, 0]])
        ->and(array_column($rows('?without_results=1'), 'term'))->toBe(['juyp'])
        ->and($rows('?days=90&q=Juýp')[0]['searches'])->toBe(13);

    expect(app(SearchTerms::class)->prune())->toBe(1);
});

it('xem cần catalog.view, sửa từ đồng nghĩa cần catalog.manage', function () {
    $this->actingAs(T::staff(['admin.access']), 'staff')->get('/admin/catalog/search')->assertForbidden();
    $this->actingAs(T::staff(['admin.access', 'catalog.view']), 'staff');
    $this->get('/admin/catalog/search')->assertOk();
    $this->put('/admin/catalog/search/synonyms', ['synonyms' => 'đầm, váy liền'])->assertForbidden();
});
