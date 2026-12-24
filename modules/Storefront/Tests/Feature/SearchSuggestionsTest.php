<?php

use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Tests\Support\QueryLog;

function suggestionMedia(string $name, array $overrides = []): Media
{
    return Media::query()->create([...['disk' => 'public', 'path' => "media/{$name}.jpg", 'folder' => '', 'original_name' => "{$name}.jpg", 'mime_type' => 'image/jpeg', 'size_bytes' => 1, 'width' => 1, 'height' => 1, 'checksum' => hash('sha256', $name)], ...$overrides]);
}

beforeEach(function () {
    $this->brand = Brand::factory()->create(['slug' => 'dam-xinh', 'name' => 'Đầm Xinh']);
    Brand::factory()->create(['slug' => 'an-di', 'name' => 'Đầm Ẩn', 'status' => Brand::HIDDEN]);
    T::seed(function () {
        $category = Category::factory()->create(['slug' => 'dam-vay']);
        $category->syncTranslations(['vi' => ['name' => 'Đầm váy'], 'en' => ['name' => 'Dresses', 'slug' => 'dresses']]);
        $hidden = Category::factory()->hidden()->create(['slug' => 'dam-an']);
        $hidden->syncTranslations(['vi' => ['name' => 'Đầm ẩn']]);
    });
    [$variant] = P::variants(T::product($this->brand->id, ['name' => 'Đầm lụa đen', 'slug' => 'dam-lua-den']), ['S']);
    P::priceList(['code' => 'base'], [$variant->id => [300_000]]);
    T::product($this->brand->id, ['name' => 'Đầm nháp', 'slug' => 'dam-nhap', 'status' => 'draft']);
});

it('gợi ý: sản phẩm, danh mục, thương hiệu đang hiện — không phân biệt dấu/hoa thường, kèm URL theo ngôn ngữ, không có giá', function () {
    skipOnMysqlSearch();
    $data = $this->getJson('/api/storefront/v1/search/suggestions?q=DAM')->assertOk()->json('data');

    expect(array_column($data['products'], 'slug'))->toBe(['dam-lua-den'])
        ->and($data['products'][0])->not->toHaveKey('price')
        ->and($data['products'][0]['url'])->toBe(url('/san-pham/dam-lua-den'))
        ->and(array_column($data['categories'], 'name'))->toBe(['Đầm váy'])
        ->and($data['categories'][0]['url'])->toBe(url('/danh-muc/dam-vay'))
        ->and(array_column($data['brands'], 'slug'))->toBe(['dam-xinh'])
        ->and($data['search_url'])->toBe(url('/tim-kiem?q=DAM'));

    $en = $this->getJson('/api/storefront/v1/search/suggestions?q=dress', ['X-Vani-Locale' => 'en'])->json('data');
    expect($en['categories'][0])->toMatchArray(['name' => 'Dresses', 'url' => url('/en/category/dresses')]);
});

it('dưới 2 ký tự → rỗng; thiếu q → 422', function () {
    $this->getJson('/api/storefront/v1/search/suggestions?q=d')->assertOk()->assertExactJson(['data' => ['products' => [], 'categories' => [], 'brands' => [], 'search_url' => url('/tim-kiem?q=d')]]);
    $this->getJson('/api/storefront/v1/search/suggestions')->assertUnprocessable();
});

it('ảnh bìa gợi ý như thẻ sản phẩm: ảnh chung, ảnh SKU, poster của video; SKU chỉ nạp khi thiếu ảnh chung, không đếm và không facet', function () {
    skipOnMysqlSearch();
    $attach = fn (MorphMany $relation, Media $media, int $position = 1) => T::seed(fn () => $relation->create(['media_id' => $media->id, 'role' => 'gallery', 'position' => $position]));
    $make = function (string $name): array {
        $product = T::product($this->brand->id, ['name' => "Khăn {$name}", 'slug' => "khan-{$name}"]);

        return [$product, P::variants($product, ['S'])[0]];
    };
    $video = fn (string $name, ?int $poster): Media => tap(suggestionMedia($name, ['path' => "media/{$name}.mp4", 'mime_type' => 'video/mp4']), fn (Media $media) => $media->forceFill(['poster_media_id' => $poster])->save());

    [$common, $commonVariant] = $make('chung');
    $attach($common->commonImages(), suggestionMedia('chung-2'), 2);
    $attach($common->commonImages(), $cover = suggestionMedia('chung-1'), 1);
    $attach($commonVariant->gallery(), suggestionMedia('chung-sku'));
    $suggest = function (): array {
        app()->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $products = $this->getJson('/api/storefront/v1/search/suggestions?q=khan&limit=10')->assertOk()->json('data.products');
        DB::disableQueryLog();
        $this->queries = QueryLog::queries();

        return array_column($products, 'image_url', 'slug');
    };
    $touching = fn (string $tables): array => array_values(array_filter($this->queries, fn (string $sql): bool => (bool) preg_match('/(from|join) "('.$tables.')"/', $sql)));

    expect($suggest()['khan-chung'])->toContain($cover->checksum)
        ->and($touching('variants|product_options|option_types|variant_option_values|product_facet_values|attributes'))->toBe([])
        ->and(array_filter($this->queries, fn (string $sql): bool => str_contains($sql, 'count(*)')))->toBe([])
        ->and($touching('media'))->toHaveCount(1);

    [, $skuVariant] = $make('sku');
    $attach($skuVariant->gallery(), $video('sku-video', null), 1);
    $attach($skuVariant->gallery(), $skuImage = suggestionMedia('sku-anh'), 2);
    [, $posterVariant] = $make('poster');
    $attach($posterVariant->gallery(), $video('poster-video', ($poster = suggestionMedia('poster-anh'))->id));
    $make('trong');

    $images = $suggest();
    expect($images['khan-chung'])->toContain($cover->checksum)
        ->and($images['khan-sku'])->toContain($skuImage->checksum)
        ->and($images['khan-poster'])->toContain($poster->checksum)
        ->and($images['khan-trong'])->toBeNull()
        ->and($touching('variants'))->toHaveCount(1);

    $cards = $this->getJson('/api/storefront/v1/products?q=khan')->json('data');
    expect($images)->toBe(array_column($cards, 'image_url', 'slug'));
});

it('danh mục gợi ý theo thứ tự cây, bỏ danh mục có cha bị ẩn, tối đa 3', function () {
    T::seed(function () {
        $add = function (string $slug, ?Category $parent = null, bool $hidden = false, int $position = 0): Category {
            $category = Category::factory()->create(['slug' => $slug, 'parent_id' => $parent?->id, 'depth' => $parent === null ? 1 : 2, 'position' => $position, 'status' => $hidden ? 'hidden' : 'active']);
            $category->syncTranslations(['vi' => ['name' => "Túi {$slug}"]]);

            return $category;
        };
        $second = $add('hai', position: 2);
        $first = $add('mot', position: 1);
        $add('duoi-an', $add('an', hidden: true));
        $add('hai-con', $second);
        $add('mot-con', $first);
    });
    $data = $this->getJson('/api/storefront/v1/search/suggestions?q=tui')->assertOk()->json('data');

    expect(array_column($data['categories'], 'slug'))->toBe(['mot', 'mot-con', 'hai']);
});

it('logo của mọi thương hiệu tra trong một truy vấn, ở gợi ý và ở danh sách thương hiệu', function () {
    $logos = [];
    foreach (['mot', 'hai', 'ba'] as $position => $name) {
        $logos["logo-{$name}"] = suggestionMedia("logo-{$name}")->checksum;
        Brand::factory()->create(['slug' => "logo-{$name}", 'name' => "Logo {$name}", 'position' => $position, 'logo_media_id' => Media::query()->where('checksum', $logos["logo-{$name}"])->value('id')]);
    }
    $reads = [
        fn (): array => app(CatalogReader::class)->suggestions('logo', 'vi', now()->getTimestamp())['brands'],
        fn (): array => app(CatalogReader::class)->brands(),
    ];
    foreach ($reads as $read) {
        app()->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $urls = array_column($read(), 'logo_url', 'slug');
        DB::disableQueryLog();

        foreach ($logos as $slug => $checksum) {
            expect($urls[$slug])->toContain($checksum);
        }
        expect(array_filter(QueryLog::queries(), fn (string $sql): bool => str_contains($sql, 'from "media"')))->toHaveCount(1);
    }
});

it('ô tìm kiếm của theme khai báo endpoint gợi ý', function () {
    $this->get('/')->assertOk()
        ->assertSee('data-vani-search-open', false)
        ->assertSee('data-vani-drawer-open="vani-search-drawer"', false)
        ->assertSee('aria-label="'.__('Tìm kiếm').'"', false)
        ->assertSee('data-lucide="search"', false)
        ->assertSee('id="vani-search-drawer" class="vani-drawer vani-search-drawer"', false)
        ->assertSee('action="'.route('storefront.search').'"', false)
        ->assertSee('data-vani-suggest="'.route('api.storefront.v1.search.suggestions').'"', false)
        ->assertSee('data-vani-suggest-box', false);
});
