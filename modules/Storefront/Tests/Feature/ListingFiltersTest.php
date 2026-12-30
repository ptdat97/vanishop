<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Application\Products\ProductOptions;
use Modules\Catalog\Persistence\Models\Attribute;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\OptionValue;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Pricing\Application\PriceListService;
use Modules\Pricing\Persistence\Models\PriceList;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Contracts\Settings;
use Tests\Support\QueryLog;

beforeEach(function () {
    $this->lumiere = Brand::factory()->create(['slug' => 'lumiere', 'name' => 'Lumière']);
    $this->urbanx = Brand::factory()->create(['slug' => 'urbanx', 'name' => 'Urbanx']);
    T::seed(function () {
        $this->dresses = Category::factory()->create(['slug' => 'dam-vay']);
        $this->dresses->syncTranslations(['vi' => ['name' => 'Đầm váy'], 'en' => ['name' => 'Dresses', 'slug' => 'dresses']]);
        $this->material = Attribute::factory()->create(['code' => 'material', 'input_type' => 'select', 'is_filterable' => true]);
        $this->material->syncTranslations(['vi' => ['name' => 'Chất liệu']]);
        $this->silk = $this->material->values()->create(['code' => 'silk']);
        $this->silk->syncTranslations(['vi' => ['label' => 'Lụa']]);
    });
    $dress = T::product($this->lumiere->id, ['name' => 'Đầm lụa đen', 'slug' => 'dam-lua-den', 'category_ids' => [$this->dresses->id], 'attributes' => [$this->material->id => $this->silk->id]]);
    [$variant] = P::variants($dress, ['S']);
    T::seed(fn () => $variant->valueOf('color')->update(['family' => 'black']));
    P::priceList(['code' => 'base'], [$variant->id => [300_000]]);
    [$shirt] = P::variants(T::product($this->urbanx->id, ['name' => 'Áo thun Urbanx', 'slug' => 'ao-thun-urbanx']), ['M']);
    P::priceList(['code' => 'base-2'], [$shirt->id => [150_000]]);
    T::seed(fn () => $shirt->valueOf('color')->update(['family' => 'white']));
});

it('mặc định: thương hiệu, giá, loại tuỳ chọn lọc được (màu theo nhóm màu, size), thuộc tính lọc được — đúng thứ tự, nhãn theo ngôn ngữ; facet không có giá trị thì ẩn', function () {
    $filters = $this->getJson('/api/storefront/v1/products')->assertOk()->json('meta.filters');

    expect(array_column($filters, 'key'))->toBe(['brand', 'price', 'opt:color', 'opt:size', 'attr:material'])
        ->and($filters[2])->toMatchArray(['param' => 'opt.color', 'label' => 'Màu', 'display' => 'swatch'])
        ->and(collect($filters[2]['options'])->firstWhere('value', 'black'))->toMatchArray(['label' => 'Đen', 'count' => 1, 'swatch' => '#111827'])
        ->and($filters[4])->toMatchArray(['param' => 'attr.material', 'label' => 'Chất liệu'])
        ->and($filters[4]['options'][0])->toMatchArray(['value' => 'silk', 'label' => 'Lụa']);

    expect(array_column($this->getJson('/api/storefront/v1/products?q=urbanx')->json('meta.filters'), 'key'))->not->toContain('attr:material');
    expect(collect($this->getJson('/api/storefront/v1/products', ['X-Vani-Locale' => 'en'])->json('meta.filters.2.options'))->firstWhere('value', 'black')['label'])->toBe('Black');
});

it('Admin → Catalog → Bộ lọc: đổi thứ tự, tắt, ô màu → storefront theo cấu hình; khoá lạ bị từ chối', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'catalog.view', 'catalog.manage'])->create(), 'staff');
    $this->get('/admin/catalog/filters')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Catalog::Taxonomy/Filters')
        ->where('facets.4.key', 'attr:material')->where('facets.1', fn (mixed $facet) => $facet['key'] === 'price' && $facet['displays'] === ['range'])
        ->where('facets.2', fn (mixed $facet) => $facet['key'] === 'opt:color' && $facet['type'] === 'option' && $facet['displays'] === ['swatch', 'list'])->where('facets.3.displays', ['list']));

    $this->put('/admin/catalog/filters', ['facets' => [['key' => 'khong-co', 'enabled' => true, 'display' => 'list']]])->assertSessionHasErrors('facets.0.key');
    $this->put('/admin/catalog/filters', ['facets' => [['key' => 'brand', 'enabled' => true, 'display' => 'swatch']]])->assertSessionHasErrors('facets.0.display');
    $this->put('/admin/catalog/filters', ['facets' => [
        ['key' => 'attr:material', 'enabled' => true, 'display' => 'list'],
        ['key' => 'opt:color', 'enabled' => true, 'display' => 'list'],
        ['key' => 'brand', 'enabled' => false, 'display' => 'list'],
    ]])->assertSessionHasNoErrors();

    $filters = $this->getJson('/api/storefront/v1/products')->json('meta.filters');
    expect(array_column($filters, 'key'))->toBe(['attr:material', 'opt:color', 'price', 'opt:size'])
        ->and($filters[1]['display'])->toBe('list');

    $html = $this->get('/tim-kiem')->assertOk()->assertSee('data-filter="opt:color"', false)->assertDontSee('data-filter="brand"', false)->getContent();
    expect($html)->not->toContain('product="background: #111827"')
        ->and($html)->toContain(e(url('/tim-kiem?opt%5Bcolor%5D=black')))
        ->and($html)->toContain(e(url('/tim-kiem?attr%5Bmaterial%5D=silk')));
});

it('cần quyền catalog.manage để lưu', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'catalog.view'])->create(), 'staff');

    $this->put('/admin/catalog/filters', ['facets' => []])->assertForbidden();
});

it('link lọc theo thuộc tính lọc đúng và bỏ chọn được (link thường)', function () {
    $this->get('/tim-kiem?attr%5Bmaterial%5D=silk')->assertOk()->assertSee('Đầm lụa đen')->assertDontSee('Áo thun Urbanx')
        ->assertSee('href="'.e(url('/tim-kiem')).'"  aria-current="true"', false);
});

it('bỏ toàn bộ bộ lọc từ kết quả rỗng, giữ từ khoá và cách sắp xếp, quay về trang đầu', function () {
    skipOnMysqlSearch();
    $url = '/tim-kiem?q=Urbanx&sort=newest';
    $this->get($url.'&opt[size]=XL&attr[material]=silk&brand=lumiere&price_min=100&page=2')
        ->assertSeeText('Không có sản phẩm phù hợp.')
        ->assertSee('XL')
        ->assertSee('href="'.e(url('/tim-kiem?q=Urbanx&sort=newest&opt%5Bsize%5D=XL&attr%5Bmaterial%5D=silk&brand=lumiere')).'" aria-label="Bỏ lọc Giá từ', false)
        ->assertSee('href="'.e(url($url)).'">Bỏ tất cả bộ lọc', false);

    $this->get($url)->assertSeeText('Áo thun Urbanx')->assertDontSeeText('Bỏ tất cả bộ lọc');
});

it('giữ trang thương hiệu khi bỏ lọc và chỉ hiện thao tác khi khách lọc thêm', function () {
    $this->get('/thuong-hieu/lumiere')->assertDontSeeText('Bỏ tất cả bộ lọc');
    $this->get('/thuong-hieu/lumiere?opt[size]=XL')
        ->assertSee('href="'.url('/thuong-hieu/lumiere').'">Bỏ tất cả bộ lọc', false);
});

it('lọc theo size: sản phẩm có biến thể đang bán thuộc size đã chọn; nhiều size là OR; facet theo thứ tự size, đếm bỏ qua chính nhóm size', function () {
    // Đầm: S, M — Áo: M, L (cùng một bản ghi size M); thêm size XL chỉ có ở biến thể đã ngừng bán của áo.
    T::seed(function () {
        $dressS = Variant::query()->orderBy('id')->first();
        $shirtM = Variant::query()->orderByDesc('id')->first();
        $dressS->valueOf('size')->update(['code' => 'S', 'position' => 1]);
        $medium = $shirtM->valueOf('size');
        $medium->update(['code' => 'M', 'position' => 2]);
        $large = OptionValue::factory()->size()->create(['code' => 'L', 'position' => 3]);
        $extraLarge = OptionValue::factory()->size()->create(['code' => 'XL', 'position' => 4]);
        T::optionValues($dressS->product, $medium);
        T::optionValues($shirtM->product, $large, $extraLarge);
        $options = app(ProductOptions::class);
        $options->createVariant($dressS->product, [$dressS->valueOf('color')->id, $medium->id], ['sku' => 'DRESS-M']);
        $options->createVariant($shirtM->product, [$shirtM->valueOf('color')->id, $large->id], ['sku' => 'SHIRT-L']);
        $options->createVariant($shirtM->product, [$shirtM->valueOf('color')->id, $extraLarge->id], ['sku' => 'SHIRT-XL', 'status' => 'inactive']);
    });
    $list = fn (string $query = '') => $this->getJson('/api/storefront/v1/products'.$query)->assertOk();
    $slugs = fn (mixed $response) => collect($response->json('data'))->pluck('slug')->sort()->values()->all();

    $sizes = collect($list()->json('meta.filters'))->firstWhere('key', 'opt:size');
    expect($sizes)->toMatchArray(['param' => 'opt.size', 'label' => 'Size', 'display' => 'list'])
        ->and($sizes['options'])->toBe([
            ['value' => 'S', 'label' => 'S', 'count' => 1], ['value' => 'M', 'label' => 'M', 'count' => 2], ['value' => 'L', 'label' => 'L', 'count' => 1],
        ]);

    expect($slugs($list('?opt[size]=S')))->toBe(['dam-lua-den'])
        ->and($slugs($list('?opt[size]=S,L')))->toBe(['ao-thun-urbanx', 'dam-lua-den'])
        ->and($slugs($list('?opt[size]=XL')))->toBe([])
        // AND với nhóm khác; facet size vẫn hiện mọi size của kết quả theo các nhóm còn lại.
        ->and($slugs($list('?opt[size]=M&brand=urbanx')))->toBe(['ao-thun-urbanx'])
        ->and(collect(collect($list('?opt[size]=S&brand=urbanx')->json('meta.filters'))->firstWhere('key', 'opt:size')['options'])->pluck('value')->all())->toBe(['M', 'L']);

    $this->get('/tim-kiem?opt%5Bsize%5D=S')->assertOk()->assertSee('data-filter="opt:size"', false)->assertSee('Đầm lụa đen')->assertDontSee('Áo thun Urbanx');
});

it('lọc và sắp xếp theo giá niêm yết: khoảng giá của kết quả, price_min/price_max, giá đổi thì thứ tự đổi theo', function () {
    // Áo vào bảng giá `base` qua luồng thật (PriceChanged → đồng bộ sang Catalog); đầm đã có sẵn → lệnh đồng bộ điền nốt.
    $base = PriceList::query()->where('code', 'base')->firstOrFail();
    $shirt = Variant::query()->orderByDesc('id')->firstOrFail();
    $dress = Variant::query()->orderBy('id')->firstOrFail();
    T::seed(fn () => app(PriceListService::class)->setPrices($base, [['variant_id' => $shirt->id, 'amount' => 150_000, 'compare_at_amount' => null]]));
    $this->artisan('vani:pricing:sync-list-prices')->assertSuccessful();
    $list = fn (string $query = '') => $this->getJson('/api/storefront/v1/products'.$query)->assertOk();
    $slugs = fn (mixed $response) => collect($response->json('data'))->pluck('slug')->all();

    $price = collect($list()->json('meta.filters'))->firstWhere('key', 'price');
    expect($price)->toMatchArray(['param' => 'price', 'label' => 'Giá', 'display' => 'range', 'options' => [], 'range' => ['min' => 150_000, 'max' => 300_000]])
        ->and($slugs($list('?price_max=200000')))->toBe(['ao-thun-urbanx'])
        ->and($slugs($list('?price_min=200000')))->toBe(['dam-lua-den'])
        ->and($slugs($list('?price_min=100000&price_max=400000&sort=price_asc')))->toBe(['ao-thun-urbanx', 'dam-lua-den'])
        ->and($slugs($list('?sort=price_desc')))->toBe(['dam-lua-den', 'ao-thun-urbanx'])
        // Khoảng giá gợi ý không co lại theo chính bộ lọc giá.
        ->and(collect($list('?price_max=200000')->json('meta.filters'))->firstWhere('key', 'price')['range'])->toBe(['min' => 150_000, 'max' => 300_000]);
    $this->getJson('/api/storefront/v1/products?sort=gia')->assertStatus(422);
    $this->getJson('/api/storefront/v1/products?price_min=-1')->assertStatus(422);

    // Nhân viên hạ giá đầm → rẻ nhất, không cần chạy lệnh.
    T::seed(fn () => app(PriceListService::class)->setPrices($base, [['variant_id' => $dress->id, 'amount' => 90_000, 'compare_at_amount' => null]]));
    expect($slugs($list('?sort=price_asc')))->toBe(['dam-lua-den', 'ao-thun-urbanx']);

    $this->get('/tim-kiem?price_min=100000')->assertOk()->assertSee('data-filter="price"', false)->assertSee('name="price_min"', false)
        ->assertSee('<option value="price_asc"', false)->assertSee('Áo thun Urbanx')->assertDontSee('Đầm lụa đen');
});

it('ẩn giá với khách chưa đăng nhập: không lọc, không sắp xếp, không trả khoảng giá', function () {
    $base = PriceList::query()->where('code', 'base')->firstOrFail();
    T::seed(fn () => app(PriceListService::class)->setPrices($base, [['variant_id' => Variant::query()->orderByDesc('id')->firstOrFail()->id, 'amount' => 150_000, 'compare_at_amount' => null]]));
    $this->artisan('vani:pricing:sync-list-prices')->assertSuccessful();
    T::seed(fn () => app(Settings::class)->set('core', 'storefront.price_visibility', 'members'));

    $response = $this->getJson('/api/storefront/v1/products?price_max=200000&sort=price_asc')->assertOk();
    expect($response->json('data'))->toHaveCount(2)
        ->and(collect($response->json('data'))->pluck('slug')->all())->toBe(['ao-thun-urbanx', 'dam-lua-den'])
        ->and(array_column($response->json('meta.filters'), 'key'))->not->toContain('price')
        ->and($response->json('meta.facets'))->not->toHaveKey('price');
    $this->get('/tim-kiem')->assertOk()->assertDontSee('data-filter="price"', false)->assertDontSee('<option value="price_asc"', false);
});

it('trang tất cả danh mục chỉ dựng thẻ gợi ý (không tính bộ lọc); trang danh sách đọc loại tuỳ chọn một lần cho số đếm và cấu hình', function () {
    $types = fn (): array => array_filter(QueryLog::queries(), fn (string $sql): bool => str_contains($sql, 'from "option_types" where "is_filterable"') && str_starts_with($sql, 'select *'));
    $facets = fn (): array => array_filter(QueryLog::queries(), fn (string $sql): bool => str_contains($sql, 'fc.facet'));
    app()->forgetScopedInstances();

    DB::enableQueryLog();
    $this->get('/danh-muc')->assertOk()->assertSee('Đầm lụa đen')->assertSee('Áo thun Urbanx');
    expect($facets())->toBe([])->and($types())->toBe([]);

    app()->forgetScopedInstances();
    DB::flushQueryLog();
    $this->get('/danh-muc/dam-vay')->assertOk()->assertSee('Đầm lụa đen');
    expect($facets())->not->toBe([])->and($types())->toHaveCount(1);
});

it('lọc, sắp xếp và khoảng giá theo giá bán khách thấy (gồm sale đang chạy), không theo giá niêm yết', function () {
    $dressVariant = Variant::query()->orderBy('id')->first();
    P::priceList(['code' => 'sale', 'type' => 'sale', 'priority' => 10], [$dressVariant->id => [100_000]]);
    $list = fn (string $query) => $this->getJson('/api/storefront/v1/products'.$query)->assertOk();

    expect(collect($list('?price_max=120000')->json('data'))->pluck('slug')->all())->toBe(['dam-lua-den'])
        ->and(collect($list('?sort=price_asc')->json('data'))->pluck('slug')->all())->toBe(['dam-lua-den', 'ao-thun-urbanx'])
        ->and(collect($list('')->json('meta.filters'))->firstWhere('key', 'price')['range'])->toBe(['min' => 100_000, 'max' => 150_000]);
});

it('trang danh sách: thương hiệu đọc một lần cho thẻ và bộ lọc; danh mục lấy từ cây đã đọc', function () {
    DB::enableQueryLog();
    $this->get('/danh-muc/dam-vay')->assertOk()->assertSee('Lumière');
    $count = fn (string $table): int => count(array_filter(QueryLog::queries(), fn (string $sql): bool => str_contains($sql, 'from "'.$table.'"')));

    expect($count('brands'))->toBe(1)->and($count('categories'))->toBe(1);
});
