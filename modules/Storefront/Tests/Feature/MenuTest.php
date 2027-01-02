<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Application\PageCache\BatchedPageCacheInvalidator;
use Modules\Shared\Support\StoreClock;
use Modules\Storefront\Application\Links\BrandLinkType;
use Modules\Storefront\Application\Links\CategoryLinkType;
use Modules\Storefront\Application\Links\CollectionLinkType;
use Modules\Storefront\Application\Links\ProductLinkType;
use Modules\Storefront\Application\Links\RouteLinkType;
use Modules\Storefront\Application\Links\UrlLinkType;
use Modules\Storefront\Application\Menus\MenuPresenter;
use Modules\Storefront\Application\Menus\MenuRepository;
use Modules\Storefront\Contracts\Data\LinkTarget;
use Modules\Storefront\Contracts\MenuLinks;
use Modules\Storefront\Testing\LinkTypeContract;
use Tests\Support\JsonSchemaSubset;
use Tests\Support\QueryLog;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

LinkTypeContract::define('core category', fn () => app(CategoryLinkType::class),
    visible: fn () => (string) T::seed(fn () => Category::factory()->create(['slug' => 'dam']))->id,
    hidden: fn () => (string) T::seed(fn () => Category::factory()->hidden()->create())->id);
LinkTypeContract::define('core brand', fn () => app(BrandLinkType::class),
    visible: fn () => (string) Brand::factory()->create()->id,
    hidden: fn () => (string) Brand::factory()->create(['status' => Brand::HIDDEN])->id);
LinkTypeContract::define('core collection', fn () => app(CollectionLinkType::class),
    visible: fn () => (string) T::seed(function () {
        $collection = ProductCollection::query()->create(['slug' => 'he-2026', 'status' => 'active']);
        $collection->syncTranslations(['vi' => ['name' => 'Hè 2026']]);

        return $collection;
    })->id,
    hidden: fn () => (string) T::seed(fn () => ProductCollection::query()->create(['slug' => 'an', 'status' => 'hidden']))->id);
LinkTypeContract::define('core product', fn () => app(ProductLinkType::class),
    visible: fn () => (string) T::product(Brand::factory()->create()->id, ['name' => 'Áo lụa'])->id,
    hidden: fn () => (string) T::product(Brand::factory()->create()->id, ['name' => 'Áo nháp', 'status' => 'draft'])->id);
LinkTypeContract::define('core route', fn () => app(RouteLinkType::class), visible: fn () => 'storefront.brands', missing: 'admin.dashboard');
LinkTypeContract::define('core url', fn () => app(UrlLinkType::class), visible: fn () => 'https://zalo.me/0912345678', missing: '//evil.example');

beforeEach(function () {
    ['brand' => $this->brand] = C::store();
    $this->category = T::seed(fn () => Category::factory()->create(['slug' => 'dam-vay']));
    $this->category->syncTranslations(['vi' => ['name' => 'Đầm váy']]);
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'storefront.manage'])->create(), 'staff');
    $this->url = '/admin/storefront/menus';
    $this->item = fn (array $overrides = []): array => ['link' => null, 'label' => [], 'badge' => null, 'enabled' => true, 'children' => [], ...$overrides];
});

it('Admin: vị trí theo theme; lưu nháp không đổi cửa hàng; xuất bản thì header đọc menu, link theo slug hiện tại', function () {
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->component('Storefront::Design/Menus')
        ->where('location', 'header')
        ->where('locations', fn (mixed $locations) => collect($locations)->pluck('code')->all() === ['header', 'mobile', 'search', 'footer_1', 'footer_2', 'footer_3', 'footer_4', 'checkout'])
        ->where('linkTypes', fn (mixed $types) => collect($types)->pluck('type')->contains('category')));

    $this->put("{$this->url}/header", ['items' => [
        ($this->item)(['link' => ['type' => 'category', 'value' => (string) $this->category->id], 'badge' => 'sale', 'children' => [
            ($this->item)(['link' => ['type' => 'brand', 'value' => (string) $this->brand->id]]),
        ]]),
        ($this->item)(['link' => ['type' => 'url', 'value' => 'https://zalo.me/0912345678'], 'label' => ['vi' => 'Chat Zalo']]),
        ($this->item)(['label' => ['vi' => 'Bộ sưu tập'], 'children' => [($this->item)(['link' => ['type' => 'route', 'value' => 'storefront.search'], 'label' => ['vi' => 'Tất cả']])]]),
    ]])->assertSessionHasNoErrors();

    $this->get('/')->assertOk()->assertSee('Thương hiệu')->assertDontSee('Chat Zalo');

    $this->post("{$this->url}/header/publish")->assertSessionHasNoErrors();
    $html = $this->get('/')->assertOk()->getContent();
    expect($html)->toContain('Đầm váy')->toContain(route('storefront.category', 'dam-vay'))->toContain('Sale')
        ->toContain(route('storefront.brand', $this->brand->slug))
        ->toContain('Chat Zalo')->toContain('https://zalo.me/0912345678')
        ->toContain('Bộ sưu tập')->toContain(route('storefront.search'));

    // Đổi slug: link theo ngay (không cache qua request).
    T::seed(fn () => $this->category->update(['slug' => 'dam-moi']));
    expect($this->get('/')->getContent())->toContain(route('storefront.category', 'dam-moi'))
        ->and(AuditLog::query()->where('action', 'storefront.menu_published')->exists())->toBeTrue();
});

it('tiêu đề mỗi cột footer được dịch, xuất bản và khôi phục cùng cây menu', function () {
    $footer = "{$this->url}/footer_1";
    $title = ['vi' => 'Chăm sóc khách hàng', 'en' => 'Customer care'];
    $items = [($this->item)(['label' => ['vi' => 'Tra cứu'], 'link' => ['type' => 'route', 'value' => 'storefront.track']])];
    $api = '/api/storefront/v1/menus/footer_1';

    $this->get("{$this->url}?location=footer")->assertInertia(fn (Assert $page) => $page->where('location', 'footer_1')->has('menu.title', 0));
    $this->put($footer, ['items' => $items, 'title' => ['vi' => str_repeat('a', 121)]])->assertSessionHasErrors('title.vi');
    $this->put($footer, ['items' => $items, 'title' => $title])->assertSessionHasNoErrors();
    $this->put($footer, ['items' => $items])->assertSessionHasNoErrors();
    $this->getJson($api)->assertJsonMissingPath('meta.title');
    $this->get('/')->assertDontSeeText($title['vi']);

    $this->post("{$footer}/publish")->assertSessionHasNoErrors();
    $this->get('/')->assertSeeTextInOrder([$title['vi'], 'Tra cứu']);
    $this->get('/en')->assertSeeText($title['en']);
    $this->getJson($api)->assertJsonPath('meta.title', $title['vi']);
    $this->getJson('/api/storefront/v1/menus/footer_2')->assertJsonMissingPath('meta.title');

    $this->put($footer, ['items' => $items, 'title' => ['vi' => 'Nháp mới']])->assertSessionHasNoErrors();
    $this->get("{$this->url}?location=footer_1")->assertInertia(fn (Assert $page) => $page->where('menu.has_changes', true));
    $this->post("{$footer}/discard")->assertSessionHasNoErrors();
    $this->get("{$this->url}?location=footer_1")->assertInertia(fn (Assert $page) => $page->where('menu.title.vi', $title['vi']));

    $this->put($footer, ['items' => $items, 'title' => ['vi' => '']])->assertSessionHasNoErrors();
    $this->post("{$footer}/publish")->assertSessionHasNoErrors();
    $this->getJson($api)->assertJsonMissingPath('meta.title');
    $this->post("{$footer}/restore/0")->assertSessionHasNoErrors();
    $this->get("{$this->url}?location=footer_1")->assertInertia(fn (Assert $page) => $page->where('menu.title.en', $title['en']));
});

it('menu mobile toàn màn hình: tab danh mục dựng từ menu "Di động" đã phân giải (nhúng JSON)', function () {
    $this->put("{$this->url}/mobile", ['items' => [
        ($this->item)([
            'link' => ['type' => 'route', 'value' => 'storefront.brands'],
            'label' => ['vi' => 'Thương hiệu'],
            'children' => [
                ($this->item)(['link' => ['type' => 'route', 'value' => 'storefront.track'], 'label' => ['vi' => 'Tra cứu đơn']]),
            ],
        ]),
    ]])->assertSessionHasNoErrors();
    $this->post("{$this->url}/mobile/publish")->assertSessionHasNoErrors();

    $html = $this->get('/')->assertOk()->getContent();
    expect($html)->toContain('data-vani-mobile-menu-open')
        ->toContain('id="vani-mobile-menu"')
        ->toContain('data-vani-category-nav')
        ->toContain('data-source="'.route('api.storefront.v1.categories.index').'"')
        ->toContain('data-category-url="'.route('storefront.category', '__vani_slug__').'"')
        ->toContain('data-cnav-template="tab"')
        ->toContain('data-vani-bottom-nav')
        ->toContain('data-cnav-items')
        ->toContain('Tra cứu đơn');
});

it('chưa có menu nào thì menu mobile không nhúng dữ liệu (JS tải cây danh mục Catalog qua API)', function () {
    expect($this->get('/')->assertOk()->getContent())->toContain('data-vani-category-nav')->not->toContain('data-cnav-items');
});

it('ảnh mục menu theo image_depth của vị trí: "mobile" giữ ảnh mọi cấp, "header" chỉ cấp 1', function () {
    $tree = [($this->item)([
        'label' => ['vi' => 'Nữ'], 'image_media_id' => 11,
        'children' => [($this->item)([
            'label' => ['vi' => 'Trang phục'], 'image_media_id' => 12,
            'children' => [($this->item)(['link' => ['type' => 'route', 'value' => 'storefront.track'], 'image_media_id' => 13])],
        ])],
    ])];

    $this->put("{$this->url}/mobile", ['items' => $tree])->assertSessionHasNoErrors();
    $this->put("{$this->url}/header", ['items' => $tree])->assertSessionHasNoErrors();

    $mobile = app(MenuRepository::class)->state('mobile')['draft'][0];
    $header = app(MenuRepository::class)->state('header')['draft'][0];
    expect([$mobile['image_media_id'], $mobile['children'][0]['image_media_id'], $mobile['children'][0]['children'][0]['image_media_id']])->toBe([11, 12, 13])
        ->and([$header['image_media_id'], $header['children'][0]['image_media_id'], $header['children'][0]['children'][0]['image_media_id']])->toBe([11, null, null]);
});

it('ảnh mobile của menu đi theo bản xuất bản và được ghi nhận đang dùng', function () {
    Storage::fake('public');
    $desktop = app(MediaLibrary::class)->store(UploadedFile::fake()->image('menu-desktop.jpg', 800, 480));
    $mobile = app(MediaLibrary::class)->store(UploadedFile::fake()->image('menu-mobile.jpg', 640, 800));
    $item = ($this->item)(['label' => ['vi' => 'Thời trang'], 'image_media_id' => $desktop->id, 'image_mobile_media_id' => $mobile->id]);
    $this->put("{$this->url}/mobile", ['items' => [$item]])->assertSessionHasNoErrors();
    $this->post("{$this->url}/mobile/publish")->assertSessionHasNoErrors();

    $published = app(MenuPresenter::class)->items('mobile', 'vi')[0];
    expect($published['image_url'])->toContain($desktop->checksum)
        ->and($published['image_mobile_url'])->toContain($mobile->checksum);
    $this->assertDatabaseHas('mediables', ['mediable_type' => 'storefront.menu', 'role' => 'mobile', 'media_id' => $mobile->id]);
});

it('ảnh mục menu header không hiện ở menu desktop, vẫn có trong dữ liệu menu di động khi chưa có menu riêng', function () {
    Storage::fake('public');
    $image = app(MediaLibrary::class)->store(UploadedFile::fake()->image('menu.jpg', 800, 480));
    $this->put("{$this->url}/header", ['items' => [($this->item)(['label' => ['vi' => 'Nữ'], 'image_media_id' => $image->id])]])->assertSessionHasNoErrors();
    $this->post("{$this->url}/header/publish")->assertSessionHasNoErrors();

    $html = $this->get('/')->assertOk()->getContent();
    expect($html)->not->toMatch('/<img[^>]*'.$image->checksum.'/')
        ->toMatch('/data-cnav-items>[^<]*'.$image->checksum.'/');
});

describe('banner và chữ huy hiệu của menu di động', function () {
    beforeEach(function () {
        Storage::fake('public');
        $this->banner = app(MediaLibrary::class)->store(UploadedFile::fake()->image('banner.jpg', 800, 400));
        $this->entry = fn (array $overrides = []): array => ($this->item)([
            'label' => ['vi' => 'Bộ sưu tập'],
            'banners' => [['id' => 'b1', 'image_media_id' => $this->banner->id, 'link' => ['type' => 'category', 'value' => (string) $this->category->id], 'label' => ['vi' => 'Thu Đông']]],
            ...$overrides,
        ]);
    });

    it('mục cấp 1 gắn banner không cần mega-menu; API trả banner và chữ huy hiệu, ảnh được ghi nhận đang dùng', function () {
        $this->put("{$this->url}/mobile", ['items' => [
            ($this->entry)(['children' => [($this->entry)(['label' => ['vi' => 'Con']])]]),
            ($this->item)(['label' => ['vi' => 'Outlet'], 'badge' => 'sale', 'badge_label' => ['vi' => '-50%']]),
            ($this->item)(['label' => ['vi' => 'Thường'], 'badge' => null, 'badge_label' => ['vi' => '-10%']]),
        ]])->assertSessionHasNoErrors();
        $this->post("{$this->url}/mobile/publish")->assertSessionHasNoErrors();

        $response = $this->getJson('/api/storefront/v1/menus/mobile')->assertOk()->json();
        $menu = $response['data'];
        expect(JsonSchemaSubset::validate($response, base_path('docs/api/schemas/storefront/responses/menu.json'), closed: true))->toBe([])
            ->and($menu[0])->not->toHaveKey('display')
            ->and($menu[0]['banners'])->toHaveCount(1)
            ->and($menu[0]['banners'][0])->toMatchArray(['label' => 'Thu Đông', 'url' => route('storefront.category', 'dam-vay')])
            ->and($menu[0]['children'][0])->not->toHaveKey('banners')
            ->and($menu[1])->toMatchArray(['badge' => 'sale', 'badge_label' => '-50%'])
            ->and($menu[2])->not->toHaveKey('badge_label');
        $this->assertDatabaseHas('mediables', ['mediable_type' => 'storefront.menu', 'role' => 'mobile', 'media_id' => $this->banner->id]);
    });

    it('giới hạn số banner theo theme.json; vị trí không khai banner thì bỏ', function () {
        $max = app(MenuRepository::class)->locations()['mobile']['banners'];
        $banner = ['image_media_id' => $this->banner->id];
        $this->put("{$this->url}/mobile", ['items' => [($this->entry)(['banners' => array_fill(0, $max, $banner)])]])->assertSessionHasNoErrors();
        $this->put("{$this->url}/mobile", ['items' => [($this->entry)(['banners' => array_fill(0, $max + 1, $banner)])]])->assertSessionHasErrors('items.0.banners');

        $this->put("{$this->url}/header", ['items' => [($this->entry)()]])->assertSessionHasNoErrors();
        expect(app(MenuRepository::class)->state('header')['draft'][0])->not->toHaveKey('banners');
    });
});

describe('mega-menu', function () {
    beforeEach(function () {
        Storage::fake('public');
        $this->banner = app(MediaLibrary::class)->store(UploadedFile::fake()->image('banner.jpg', 800, 480));
        $this->mega = fn (array $overrides = []): array => ($this->item)([
            'label' => ['vi' => 'Thời trang nữ'], 'display' => 'mega',
            'children' => [($this->item)(['label' => ['vi' => 'Trang phục'], 'children' => [($this->item)(['link' => ['type' => 'category', 'value' => (string) $this->category->id]])]])],
            'banners' => [['id' => 'b1', 'image_media_id' => $this->banner->id, 'link' => ['type' => 'category', 'value' => (string) $this->category->id], 'label' => ['vi' => 'Ưu đãi hè']]],
            ...$overrides,
        ]);
    });

    it('mục cấp 1 chọn mega-menu: trang hiện panel có cột mục con và banner, API trả cùng dữ liệu, ảnh được ghi nhận đang dùng', function () {
        $this->put("{$this->url}/header", ['items' => [($this->mega)(), ($this->item)(['label' => ['vi' => 'Thường'], 'children' => [($this->item)(['label' => ['vi' => 'Con']])]])]])->assertSessionHasNoErrors();
        $this->post("{$this->url}/header/publish")->assertSessionHasNoErrors();

        $response = $this->getJson('/api/storefront/v1/menus/header')->assertOk()->json();
        $menu = $response['data'];
        expect(JsonSchemaSubset::validate($response, base_path('docs/api/schemas/storefront/responses/menu.json'), closed: true))->toBe([])
            ->and($menu[0]['display'])->toBe('mega')
            ->and($menu[0]['banners'][0])->toMatchArray(['label' => 'Ưu đãi hè', 'alt' => 'Ưu đãi hè', 'url' => route('storefront.category', 'dam-vay')])
            ->and($menu[0]['banners'][0]['image']['url'])->toContain($this->banner->checksum)
            ->and($menu[1])->not->toHaveKeys(['display', 'banners']);

        $html = $this->get('/')->assertOk()->assertSeeInOrder(['data-vani-mega-menu', 'Trang phục', 'Đầm váy', $this->banner->checksum, 'Ưu đãi hè'], false)->getContent();
        expect(substr_count($html, 'data-vani-mega-menu'))->toBe(1);
        $this->assertDatabaseHas('mediables', ['mediable_type' => 'storefront.menu', 'role' => 'header', 'media_id' => $this->banner->id]);
        $this->get("{$this->url}?location=header")->assertInertia(fn (Assert $page) => $page->where('locations.0.mega', true)->where('locations.1.mega', false)
            ->where('menu.items.0.banners.0.id', 'b1')
            ->where('linkLabels', fn (mixed $labels) => collect($labels)->contains('label', 'Đầm váy')));
    });

    it('bỏ banner trỏ tới danh mục đã ẩn; banner không link vẫn hiện', function () {
        $hidden = T::seed(fn () => Category::factory()->hidden()->create());
        $this->put("{$this->url}/header", ['items' => [($this->mega)(['children' => [], 'banners' => [
            ['image_media_id' => $this->banner->id, 'link' => ['type' => 'category', 'value' => (string) $hidden->id], 'label' => ['vi' => 'Đã ẩn']],
            ['image_media_id' => $this->banner->id, 'link' => null, 'label' => []],
        ]])]])->assertSessionHasNoErrors();
        $this->post("{$this->url}/header/publish");

        expect(app(MenuPresenter::class)->items('header', 'vi')[0]['banners'])->toHaveCount(1)->{0}->toMatchArray(['label' => null, 'alt' => '', 'url' => null]);
        $this->get('/')->assertOk()->assertSee('data-vani-mega-menu', false);
    });

    it('chỉ giữ kiểu mega ở cấp 1 của vị trí hỗ trợ; đổi về kiểu thường thì bỏ banner', function () {
        $draft = fn (string $location): array => app(MenuRepository::class)->state($location)['draft'][0];
        $this->put("{$this->url}/mobile", ['items' => [($this->mega)()]])->assertSessionHasNoErrors();
        expect($draft('mobile'))->not->toHaveKey('display');

        $this->put("{$this->url}/header", ['items' => [($this->item)(['label' => ['vi' => 'Cha'], 'children' => [($this->mega)(['children' => []])]])]])->assertSessionHasNoErrors();
        expect($draft('header')['children'][0])->not->toHaveKeys(['display', 'banners']);

        $this->put("{$this->url}/header", ['items' => [($this->mega)(['display' => 'dropdown'])]])->assertSessionHasNoErrors();
        expect($draft('header'))->not->toHaveKeys(['display', 'banners']);
    });

    it('từ chối kiểu lạ, banner thiếu ảnh, link nguy hiểm, quá số banner', function (array $overrides, string $error) {
        $overrides = array_map(fn (mixed $value): mixed => is_array($value) ? array_map(fn (array $banner): array => ['image_media_id' => $this->banner->id, ...$banner], $value) : $value, $overrides);
        $this->put("{$this->url}/header", ['items' => [($this->mega)($overrides)]])->assertSessionHasErrors($error);
    })->with([
        'kiểu lạ' => [['display' => 'popup'], 'items.0.display'],
        'thiếu ảnh' => [['banners' => [['image_media_id' => null]]], 'items.0.banners.0.image_media_id'],
        'ảnh không có' => [['banners' => [['image_media_id' => 999999]]], 'items.0.banners.0.image_media_id'],
        'link nguy hiểm' => [['banners' => [['link' => ['type' => 'url', 'value' => 'javascript:alert(1)']]]], 'items.0.banners.0.link'],
        'quá số banner' => [['banners' => [[], [], [], []]], 'items.0.banners'],
    ]);
});

it('storefront bỏ mục tắt, ngoài khung giờ, hoặc trỏ tới đối tượng đã ẩn (kèm nhánh con)', function () {
    $hidden = T::seed(fn () => Category::factory()->hidden()->create(['slug' => 'an-di']));
    $this->put("{$this->url}/header", ['items' => [
        ($this->item)(['link' => ['type' => 'category', 'value' => (string) $hidden->id], 'label' => ['vi' => 'Mục ẩn'], 'children' => [($this->item)(['link' => ['type' => 'route', 'value' => 'storefront.track'], 'label' => ['vi' => 'Con của mục ẩn']])]]),
        ($this->item)(['link' => ['type' => 'route', 'value' => 'storefront.track'], 'label' => ['vi' => 'Đang tắt'], 'enabled' => false]),
        ($this->item)(['link' => ['type' => 'route', 'value' => 'storefront.track'], 'label' => ['vi' => 'Chưa tới giờ'], 'visible_from' => now()->addDay()->format('Y-m-d\TH:i')]),
        ($this->item)(['link' => ['type' => 'route', 'value' => 'storefront.track'], 'label' => ['vi' => 'Đã hết giờ'], 'visible_to' => now()->subDay()->format('Y-m-d\TH:i')]),
        ($this->item)(['link' => ['type' => 'route', 'value' => 'storefront.track'], 'label' => ['vi' => 'Tra cứu đơn']]),
    ]])->assertSessionHasNoErrors();
    $this->post("{$this->url}/header/publish");

    $items = app(MenuPresenter::class)->items('header', 'vi');
    expect(array_column($items, 'label'))->toBe(['Tra cứu đơn']);
});

it('từ chối link nguy hiểm, quá độ sâu của vị trí, loại link không có', function () {
    $this->put("{$this->url}/header", ['items' => [($this->item)(['link' => ['type' => 'url', 'value' => 'javascript:alert(1)'], 'label' => ['vi' => 'X']])]])
        ->assertSessionHasErrors('items.0.link');
    $this->put("{$this->url}/header", ['items' => [($this->item)(['link' => ['type' => 'nope', 'value' => '1']])]])->assertSessionHasErrors('items.0.link');
    $this->put("{$this->url}/footer_1", ['items' => [($this->item)(['label' => ['vi' => 'Hỗ trợ'], 'children' => [($this->item)(['label' => ['vi' => 'Con']])]])]])
        ->assertSessionHasErrors('items.0.children');
    $this->put("{$this->url}/header", ['items' => [($this->item)()]])->assertSessionHasErrors('items.0.label');
    $this->put("{$this->url}/khong-co", ['items' => []])->assertNotFound();
    $this->put("{$this->url}/sidebar", ['items' => []])->assertSessionHasErrors('location');
});

it('phiên bản: xuất bản đẩy bản cũ vào lịch sử; khôi phục vào nháp; bỏ nháp về bản đang hiển thị', function () {
    $publish = function (string $label): void {
        $this->put("{$this->url}/footer_1", ['items' => [($this->item)(['link' => ['type' => 'route', 'value' => 'storefront.track'], 'label' => ['vi' => $label]])]]);
        $this->post("{$this->url}/footer_1/publish");
    };
    $publish('Bản 1');
    $publish('Bản 2');
    expect(app(MenuPresenter::class)->items('footer_1', 'vi')[0]['label'])->toBe('Bản 2');

    $this->get("{$this->url}?location=footer_1")->assertInertia(fn (Assert $page) => $page->has('menu.versions', 1)->where('menu.has_changes', false));
    $this->post("{$this->url}/footer_1/restore/0")->assertSessionHasNoErrors();
    $this->get("{$this->url}?location=footer_1")->assertInertia(fn (Assert $page) => $page->where('menu.items.0.label.vi', 'Bản 1')->where('menu.has_changes', true));
    expect($this->get('/')->getContent())->toContain('Bản 2')->not->toContain('Bản 1');

    $this->post("{$this->url}/footer_1/discard");
    $this->get("{$this->url}?location=footer_1")->assertInertia(fn (Assert $page) => $page->where('menu.items.0.label.vi', 'Bản 2'));
});

it('phân giải theo lô: số truy vấn không tăng theo số link cùng loại', function () {
    $categories = T::seed(fn () => Category::factory()->count(6)->create());
    $queries = function (int $count) use ($categories): int {
        $this->put("{$this->url}/header", ['items' => $categories->take($count)->map(fn (mixed $category) => ($this->item)(['link' => ['type' => 'category', 'value' => (string) $category->id]]))->values()->all()]);
        $this->post("{$this->url}/header/publish");
        // Mỗi lần đo như một request mới (cây danh mục, ảnh ghi nhớ trong request), sau một lượt làm nóng cache cài đặt.
        app(MenuPresenter::class)->items('header', 'vi');
        app()->forgetScopedInstances();
        DB::enableQueryLog();
        app(MenuPresenter::class)->items('header', 'vi');
        $count = count(QueryLog::entries());
        DB::disableQueryLog();
        DB::flushQueryLog();

        return $count;
    };

    expect($queries(6))->toBe($queries(1));
});

it('tìm đối tượng cho bộ chọn link; cần quyền storefront.manage', function () {
    $this->getJson("{$this->url}/links?type=category&q=dam")->assertOk()->assertJsonPath('data.0.label', 'Đầm váy')->assertJsonPath('data.0.value', (string) $this->category->id);

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access'])->create(), 'staff');
    $this->getJson("{$this->url}/links?type=category")->assertForbidden();
    $this->put("{$this->url}/header", ['items' => []])->assertForbidden();
});

it('cache trang bật: menu dựng một lần cho các trang; mục hẹn giờ hiện đúng mốc; xuất bản menu thì trang thấy ngay', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    $collection = T::seed(function () {
        $collection = ProductCollection::query()->create(['slug' => 'he-2026', 'status' => 'active']);
        $collection->syncTranslations(['vi' => ['name' => 'Hè 2026']]);

        return $collection;
    });
    $this->put("{$this->url}/header", ['items' => [
        ($this->item)(['link' => ['type' => 'collection', 'value' => (string) $collection->id]]),
        ($this->item)(['link' => ['type' => 'route', 'value' => 'storefront.track'], 'label' => ['vi' => 'Sắp mở'], 'visible_from' => StoreClock::toInput(now()->addMinutes(10))]),
    ]])->assertSessionHasNoErrors();
    $this->post("{$this->url}/header/publish")->assertSessionHasNoErrors();
    auth('staff')->logout();
    $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    $render = function (string $url): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->get($url)->assertOk();
        $html = $response->assertHeader('X-Vani-Cache', 'MISS')->getContent();

        return [$html, count(array_filter(QueryLog::queries(), fn (string $sql): bool => str_contains($sql, 'from "collection')))];
    };

    [$home, $homeReads] = $render('/');
    [$brands, $brandsReads] = $render('/thuong-hieu');
    expect($home)->toContain('Hè 2026')->not->toContain('Sắp mở')->and($homeReads)->toBeGreaterThan(0)
        ->and($brands)->toContain('Hè 2026')->and($brandsReads)->toBe(0);

    $this->travel(11)->minutes();
    Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->getTimestamp(), 3600);
    expect($render('/')[0])->toContain('Sắp mở');

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'storefront.manage'])->create(), 'staff');
    $this->put("{$this->url}/header", ['items' => [($this->item)(['link' => ['type' => 'route', 'value' => 'storefront.track'], 'label' => ['vi' => 'Menu mới']])]])->assertSessionHasNoErrors();
    $this->post("{$this->url}/header/publish")->assertSessionHasNoErrors();
    auth('staff')->logout();
    expect($render('/')[0])->toContain('Menu mới')->not->toContain('Hè 2026');
});

it('MenuLinks: chỉ link của bản đã xuất bản đang hiện, mọi cấp; vị trí lạ hoặc chưa có menu thì rỗng', function () {
    $link = fn (string $value): array => ['type' => 'url', 'value' => "https://example.com/{$value}"];
    $values = fn (string $location): array => array_map(fn (LinkTarget $target): string => basename($target->value), app(MenuLinks::class)->shownAt($location));
    $items = [
        ($this->item)(['label' => ['vi' => 'Nhóm'], 'children' => [($this->item)(['link' => $link('con'), 'label' => ['vi' => 'Con']])]]),
        ($this->item)(['link' => $link('mot'), 'label' => ['vi' => 'Một']]),
        ($this->item)(['link' => $link('tat'), 'label' => ['vi' => 'Tắt'], 'enabled' => false, 'children' => [($this->item)(['link' => $link('con-cua-tat'), 'label' => ['vi' => 'X']])]]),
        ($this->item)(['link' => $link('chua-toi'), 'label' => ['vi' => 'Chưa tới'], 'visible_from' => StoreClock::now()->modify('+1 day')->format('Y-m-d\TH:i')]),
    ];
    $this->put("{$this->url}/header", ['items' => $items])->assertSessionHasNoErrors();
    expect($values('header'))->toBe([]);

    $this->post("{$this->url}/header/publish")->assertSessionHasNoErrors();
    expect($values('header'))->toBe(['con', 'mot'])->and($values('checkout'))->toBe([])->and($values('khong-co'))->toBe([]);
});

it('các menu của trang phân giải chung một lượt: link cùng loại ở đầu trang và chân trang tra một lần', function () {
    $products = array_map(fn (string $name) => T::product($this->brand->id, ['name' => $name]), ['Áo đầu trang', 'Áo cột hai', 'Áo chân trang']);
    foreach (['header', 'footer_1', 'footer_2'] as $index => $location) {
        $this->put("{$this->url}/{$location}", ['items' => [($this->item)(['link' => ['type' => 'product', 'value' => (string) $products[$index]->id]])]]);
        $this->post("{$this->url}/{$location}/publish");
    }
    $this->get('/tra-cuu-don');
    app()->forgetScopedInstances();

    DB::enableQueryLog();
    $this->get('/tra-cuu-don')->assertOk()->assertSee('Áo đầu trang')->assertSee('Áo cột hai')->assertSee('Áo chân trang');

    expect(array_filter(QueryLog::queries(), fn (string $sql): bool => str_contains($sql, 'from "products"')))->toHaveCount(1);
});
