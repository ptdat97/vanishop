<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Application\Products\VariantImages;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Application\Builder\BuilderEngine;
use Plugin\StoreContents\StoreContentsServiceProvider;
use Plugin\StorefrontExtras\StorefrontExtrasServiceProvider;
use Plugin\Wishlist\WishlistServiceProvider;

require_once __DIR__.'/../../../../tests/Browser/mobile-metrics.php';
require_once __DIR__.'/../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Yêu thích, toast và banner bộ sưu tập của plugin tuỳ chọn trên thẻ sản phẩm và trang chủ ở màn điện thoại.
*/

beforeEach(function () {
    Storage::fake('public');
    ['s' => $this->s, 'brand' => $this->brand] = C::store();
    $this->product = $this->s->product;
    $this->category = T::seed(fn () => Category::factory()->create(['slug' => 'dam']));
    $this->category->syncTranslations(['vi' => ['name' => 'Đầm']]);
    $this->product->categories()->sync([$this->category->id]);
    T::seed(fn () => app(VariantImages::class)->addFiles($this->product, $this->s, [
        UploadedFile::fake()->image('truoc.jpg', 600, 900),
        UploadedFile::fake()->image('sau.jpg', 610, 900),
    ]));
});

it('thẻ sản phẩm mở ảnh, lưu yêu thích và mở đăng nhập xem giá bằng các điểm bấm riêng', function () {
    T::seed(function (): void {
        app(Settings::class)->set('core', 'storefront.price_visibility', 'members');
        app(PluginManager::class)->install(WishlistServiceProvider::ID);
        app(PluginManager::class)->enable(WishlistServiceProvider::ID);
    });
    app()->register(WishlistServiceProvider::class);
    $card = '[data-vani-product="'.$this->product->slug.'"]';
    $wishlist = $card.' [data-slot="vani.storefront.plp.card_badges.right"] [data-vani-wishlist-button]';
    $page = visit('/danh-muc/dam')->resize(390, 844);

    $page->assertScript(<<<'JS'
        (() => {
            const card = document.querySelector('[data-vani-product]');
            const image = card.querySelector('img').getBoundingClientRect();
            const button = card.querySelector('[data-vani-wishlist-button]').getBoundingClientRect();
            return button.left >= image.left && button.right <= image.right
                && button.top >= image.top && button.top - image.top <= 8
                && image.right - button.right <= 8;
        })()
        JS, true)
        ->assertAttribute($wishlist, 'aria-pressed', 'false')
        ->assertScript("[...document.querySelectorAll('[data-vani-bottom-nav] li')].map((tab) => tab.textContent.trim()).join()", 'Tìm kiếm,Giỏ hàng,Yêu thích,Tài khoản')
        ->click($wishlist)
        ->assertAttribute($wishlist, 'aria-pressed', 'true')
        ->assertSeeIn('[data-vani-toast="success"]', __('vani-wishlist::storefront.added'))
        ->assertSeeIn('[data-vani-bottom-nav] [data-vani-wishlist-count]', '1')
        ->assertPathIs('/danh-muc/dam');
    $page->script(<<<'JS'
        () => {
            const image = document.querySelector('[data-vani-product] img');
            const { left, top, width, height } = image.getBoundingClientRect();
            document.elementFromPoint(left + width / 2, top + height / 2).click();
        }
    JS);
    $page->assertPathIs('/san-pham/'.$this->product->slug)
        ->back()->keys($card.' [data-vani-price-for]', 'Enter')
        ->assertPathIs('/tai-khoan/dang-nhap')
        ->assertNoJavaScriptErrors();
});

it('toast plugin khai báo: hiện theo mã, thay :name bằng chữ thuần; mã lạ thì bỏ qua', function () {
    T::seed(function (): void {
        app(PluginManager::class)->install(WishlistServiceProvider::ID);
        app(PluginManager::class)->enable(WishlistServiceProvider::ID);
    });
    app()->register(WishlistServiceProvider::class);
    $page = visit('/danh-muc/dam');
    $page->script(<<<'JS'
        () => {
            const fire = (id, params) => document.dispatchEvent(new CustomEvent('vani:toast', { detail: { id, params } }));
            fire('vani.wishlist:full', { max: '<b>7</b>' });
            fire('vani.wishlist:khong-co');
            fire('constructor');
        }
    JS);
    $page->assertSeeIn('[data-vani-toast="error"]', __('vani-wishlist::storefront.add_failed', ['max' => '<b>7</b>']))
        ->assertScript("document.querySelectorAll('[data-vani-toast] b').length", 0)
        ->assertScript("document.querySelectorAll('[data-vani-toast]').length", 1)
        ->assertNoJavaScriptErrors();
});

it('bộ sưu tập nổi bật vừa màn hình nhỏ và dẫn tới đúng tập sản phẩm', function () {
    T::seed(function (): void {
        app()->register(StorefrontExtrasServiceProvider::class);
        // Banner trang bộ sưu tập (ảnh + mô tả của chính bộ sưu tập) do vani.store-contents dựng ở slot plp.header.
        app(PluginManager::class)->install(StoreContentsServiceProvider::ID);
        app(PluginManager::class)->enable(StoreContentsServiceProvider::ID);
        $cover = app(MediaLibrary::class)->store(UploadedFile::fake()->image('collection.jpg', 800, 1000));
        $collection = ProductCollection::query()->create(['slug' => 'mua-he', 'status' => 'active', 'image_media_id' => $cover->id]);
        $collection->syncTranslations(['vi' => ['name' => 'Bộ sưu tập mùa hè', 'description' => 'Chất liệu cho ngày nắng']]);
        $collection->products()->attach($this->product->id);
        app(BuilderEngine::class)->save([['type' => 'extras_featured_collection', 'config' => [
            'collection' => (string) $collection->id,
            'image' => $cover->id,
            'image_alt' => 'Ảnh bộ sưu tập mùa hè',
        ]]]);
    });
    app()->register(StoreContentsServiceProvider::class);

    $page = visit('/')->resize(320, 844)->assertVisible('[data-block="extras_featured_collection"] img[alt="Ảnh bộ sưu tập mùa hè"]');
    expect(mobilePageMetrics($page)['overflow'])->toBeLessThanOrEqual(0);
    $page->resize(1280, 844)->assertSee('Bộ sưu tập mùa hè');
    expect(mobilePageMetrics($page)['overflow'])->toBeLessThanOrEqual(0);
    $page->click('Xem bộ sưu tập')
        ->assertPathIs('/bo-suu-tap/mua-he')
        ->assertVisible('[data-collection-banner] img')
        ->assertVisible('[data-vani-product="'.$this->product->slug.'"]')
        ->assertSee('Chất liệu cho ngày nắng')
        ->assertNoJavaScriptErrors();
    $page->resize(320, 844);
    $metrics = mobilePageMetrics($page);
    expect($metrics['overflow'])->toBeLessThanOrEqual(0)
        ->and($metrics['unsized'])->toBe([])
        ->and($metrics['lazy_first_screen'])->toBe([]);
});
