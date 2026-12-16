<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Hooks\HookManager;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

it('trang bộ sưu tập: phần đầu mặc định của theme (tên, mô tả), SEO, giữ phạm vi sản phẩm theo URL, sitemap và API', function () {
    Storage::fake('public');
    ['s' => $sku, 'location' => $location] = C::store();
    $other = T::product(null, ['name' => 'Sản phẩm ngoài bộ sưu tập']);
    [$otherSku] = P::variants($other, ['S']);
    P::priceList([], [$otherSku->id => [450_000]]);
    I::stock($location, $otherSku->id, 10);
    $collection = T::seed(function () use ($sku): ProductCollection {
        $media = app(MediaLibrary::class)->store(UploadedFile::fake()->image('bia.jpg', 1600, 900));
        $collection = ProductCollection::query()->create(['slug' => 'mua-he', 'status' => 'active', 'image_media_id' => $media->id]);
        $collection->syncTranslations([
            'vi' => ['name' => 'Mùa hè', 'description' => 'Vải mát cho ngày nắng.', 'meta_title' => 'Mùa hè rực rỡ'],
            'en' => ['name' => 'Summer', 'slug' => 'summer'],
        ]);
        $collection->products()->attach($sku->product_id);

        return $collection;
    });

    $this->get('/tim-kiem')->assertOk()->assertSee('data-vani-product="'.$other->slug.'"', false);
    $this->get('/bo-suu-tap/mua-he')->assertOk()
        ->assertSee('<title>Mùa hè rực rỡ', false)
        ->assertSeeInOrder(['data-page-header', 'Mùa hè', 'Vải mát cho ngày nắng.', 'data-vani-listing', 'data-vani-product="'.$sku->product->slug.'"'], false)
        ->assertDontSee('data-vani-product="'.$other->slug.'"', false);
    $this->get('/bo-suu-tap/mua-he?collection=khong-co')->assertOk()->assertSee('data-vani-product="'.$sku->product->slug.'"', false);
    $this->get('/en/collections/mua-he?sort=price_asc')->assertRedirect('/en/collections/summer?sort=price_asc')->assertStatus(301);
    $this->get('/en/collections/summer')->assertOk()->assertSee('Summer');
    $this->get('/sitemap.xml')->assertOk()->assertSee('/bo-suu-tap/mua-he')->assertSee('/en/collections/summer');
    $this->getJson('/api/storefront/v1/collections/summer', ['X-Vani-Locale' => 'en'])->assertOk()
        ->assertJsonPath('data.id', $collection->id)->assertJsonPath('data.name', 'Summer')->assertJsonMissingPath('data.blocks');

    T::seed(fn () => $collection->update(['status' => 'hidden']));
    $this->get('/bo-suu-tap/mua-he')->assertNotFound();
    $this->getJson('/api/storefront/v1/collections/mua-he')->assertNotFound();
});

it('trang tất cả bộ sưu tập: bộ sưu tập đang hiện theo thứ tự Admin, link tới trang riêng, slot đầu trang, breadcrumb, sitemap và API', function () {
    Storage::fake('public');
    T::seed(function (): void {
        $media = app(MediaLibrary::class)->store(UploadedFile::fake()->image('bia.jpg', 1600, 900));
        $summer = ProductCollection::query()->create(['slug' => 'mua-he', 'status' => 'active', 'position' => 2, 'image_media_id' => $media->id]);
        $summer->syncTranslations(['vi' => ['name' => 'Mùa hè', 'description' => '<p>Vải <strong>mát</strong> cho ngày nắng.</p>'], 'en' => ['name' => 'Summer', 'slug' => 'summer']]);
        $office = ProductCollection::query()->create(['slug' => 'cong-so', 'status' => 'active', 'position' => 1]);
        $office->syncTranslations(['vi' => ['name' => 'Công sở']]);
        $hidden = ProductCollection::query()->create(['slug' => 'nhap', 'status' => 'hidden', 'position' => 0]);
        $hidden->syncTranslations(['vi' => ['name' => 'Bản nháp']]);
    });

    $this->get('/bo-suu-tap')->assertOk()
        ->assertSee('<title>'.__('theme::catalog.shop_by_collection'), false)
        ->assertSeeInOrder(['data-page-header', 'id="collection-list"', 'href="'.url('/bo-suu-tap/cong-so').'"', 'Công sở', 'href="'.url('/bo-suu-tap/mua-he').'"', 'srcset=', 'Mùa hè', 'Vải mát cho ngày nắng.'], false)
        ->assertDontSee('Bản nháp');
    $this->get('/en/collections')->assertOk()->assertSee('href="'.url('/en/collections/summer').'"', false);

    $this->get('/bo-suu-tap/mua-he')->assertOk()
        ->assertSeeInOrder(['data-vani-breadcrumb', 'href="'.url('/bo-suu-tap').'"', __('storefront::labels.collections'), 'Mùa hè'], false);
    $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.url('/bo-suu-tap').'</loc>', false);
    $this->getJson('/api/storefront/v1/collections')->assertOk()
        ->assertJsonPath('data.*.slug', ['cong-so', 'mua-he'])
        ->assertJsonPath('data.1.description', 'Vải mát cho ngày nắng.')
        ->assertJsonPath('data.0.image_url', null);
    $this->getJson('/api/storefront/v1/collections', ['X-Vani-Locale' => 'en'])->assertOk()->assertJsonPath('data.1.slug', 'summer');

    app(HookManager::class)->onSlot('vani.storefront.collections.header', fn (array $collections) => new HtmlString('<p>BANNER-BST:'.count($collections).'</p>'));
    $this->get('/bo-suu-tap')->assertOk()->assertSee('BANNER-BST:2', false)->assertDontSee('data-page-header', false);
});

it('trang tất cả bộ sưu tập khi chưa có bộ sưu tập nào hiện trạng thái trống', function () {
    $this->get('/bo-suu-tap')->assertOk()->assertSee(__('theme::catalog.no_collections'));
    $this->getJson('/api/storefront/v1/collections')->assertOk()->assertExactJson(['data' => []]);
});
