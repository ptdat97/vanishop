<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Application\Products\VariantImages;
use Modules\Catalog\Persistence\Models\Brand;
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

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Rào chắn mobile & tốc độ của storefront (stabilization S1): ở màn điện thoại, mọi trang chính không cuộn ngang, ảnh có
| kích thước (không nhảy trang), JS/CSS tải lúc mở trang trong ngân sách, ảnh trong màn hình đầu của trang danh sách và
| trang sản phẩm không lazy, hiệu ứng hiện dần không ẩn nội dung màn hình đầu. Số đo 2026-11-18: JS 34 KB (trang sản
| phẩm 48 KB, thêm PhotoSwipe), CSS 74–79 KB — chưa nén.
*/

const MOBILE_JS_BUDGET_KB = 64;
const MOBILE_CSS_BUDGET_KB = 96;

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

/**
 * Số đo của trang đang mở: cuộn ngang (px), JS/CSS đã tải (KB, chưa nén), ảnh thiếu width/height, ảnh chính lazy và phần tử
 * đang chờ hiệu ứng nằm trong màn hình đầu, ô nhập có chữ dưới 16px (iPhone tự phóng to trang khi chạm vào).
 *
 * @return array{overflow: int, js_kb: int, css_kb: int, unsized: list<string>, lazy_first_screen: list<string>, hidden_first_screen: int, zoom_on_tap: list<string>}
 */
function mobilePageMetrics(mixed $page): array
{
    return $page->script(<<<'JS'
        () => {
            const resources = performance.getEntriesByType('resource');
            const kb = (suffix) => Math.round(resources.filter((r) => new URL(r.name).pathname.endsWith(suffix)).reduce((sum, r) => sum + r.decodedBodySize, 0) / 1024);
            const inFirstScreen = (el) => {
                const rect = el.getBoundingClientRect();
                const clip = el.closest('[data-gallery-track]')?.getBoundingClientRect();
                const left = Math.max(0, rect.left, clip?.left ?? 0);
                const right = Math.min(window.innerWidth, rect.right, clip?.right ?? window.innerWidth);
                return right > left && rect.top < window.innerHeight && rect.bottom > 0;
            };
            const images = [...document.images];
            return {
                overflow: document.documentElement.scrollWidth - window.innerWidth,
                js_kb: kb('.js'),
                css_kb: kb('.css'),
                unsized: images.filter((img) => !(img.getAttribute('width') && img.getAttribute('height'))).map((img) => img.src),
                lazy_first_screen: images.filter((img) => img.loading === 'lazy' && !img.closest('[data-gallery-thumbs], [data-vani-card-hover]') && inFirstScreen(img)).map((img) => img.src),
                hidden_first_screen: [...document.querySelectorAll('[data-vani-motion-pending]')].filter(inFirstScreen).length,
                zoom_on_tap: [...document.querySelectorAll('input:not([type="hidden"], [type="checkbox"], [type="radio"]), select, textarea')]
                    .filter((el) => parseFloat(getComputedStyle(el).fontSize) < 16).map((el) => el.id || el.name),
            };
        }
    JS);
}

it('trang chính ở màn 375px: không cuộn ngang, ảnh có kích thước, JS/CSS trong ngân sách, màn hình đầu không bị ẩn, ô nhập không làm phóng to trang', function (string $path, bool $mainImagesFirst) {
    $path = str_replace('{product}', $this->product->slug, $path);
    $page = visit($path)->on()->mobile();
    $metrics = mobilePageMetrics($page);

    expect($metrics['overflow'])->toBeLessThanOrEqual(0, "{$path}: cuộn ngang")
        ->and($metrics['unsized'])->toBe([], "{$path}: ảnh thiếu width/height")
        ->and($metrics['js_kb'])->toBeLessThanOrEqual(MOBILE_JS_BUDGET_KB, "{$path}: JS {$metrics['js_kb']} KB")
        ->and($metrics['css_kb'])->toBeLessThanOrEqual(MOBILE_CSS_BUDGET_KB, "{$path}: CSS {$metrics['css_kb']} KB")
        ->and($metrics['hidden_first_screen'])->toBe(0, "{$path}: nội dung màn hình đầu bị ẩn chờ hiệu ứng")
        ->and($metrics['zoom_on_tap'])->toBe([], "{$path}: ô nhập chữ dưới 16px");
    if ($mainImagesFirst) {
        expect($metrics['lazy_first_screen'])->toBe([], "{$path}: ảnh màn hình đầu bị lazy");
    }
    $page->assertNoJavaScriptErrors();
})->with([
    'trang chủ' => ['/', false],
    'danh mục' => ['/danh-muc/dam', true],
    'sản phẩm' => ['/san-pham/{product}', true],
    'tìm kiếm' => ['/tim-kiem?q=dam', true],
    'thương hiệu' => ['/thuong-hieu', false],
    'mọi danh mục' => ['/danh-muc', false],
    'giỏ hàng' => ['/gio-hang', false],
    'tra cứu đơn' => ['/tra-cuu-don', false],
    'đăng nhập' => ['/tai-khoan/dang-nhap', false],
]);

it('bố cục theo chiều rộng giữ trang vừa màn hình và bộ lọc đúng trạng thái', function () {
    foreach (['/', '/danh-muc/dam', "/san-pham/{$this->product->slug}"] as $path) {
        $page = visit($path);
        foreach ([320, 375, 390, 768, 1024, 1280, 1440, 1920] as $width) {
            $page->resize($width, 844)->assertNoJavaScriptErrors();
            expect(mobilePageMetrics($page)['overflow'])->toBeLessThanOrEqual(0, "{$path} ({$width}px): cuộn ngang");
            $page->assertScript(<<<'JS'
                (() => {
                    const main = document.getElementById('main-content');
                    const header = document.querySelector(`[data-vani-header="${innerWidth >= 768 ? 'desktop' : 'mobile'}"]`);
                    const footer = document.querySelector('body > footer .container');
                    const gutter = getComputedStyle(main).paddingInlineStart;
                    return Math.abs(main.getBoundingClientRect().width - document.documentElement.clientWidth) < 1
                        && getComputedStyle(header).paddingInlineStart === gutter
                        && getComputedStyle(footer).paddingInlineStart === gutter
                        && (innerWidth >= 768 ? parseFloat(gutter) >= 28 && parseFloat(gutter) <= 56 : gutter === '16px');
                })()
                JS, true);
            if ($path === '/danh-muc/dam') {
                $page->assertVisible('[data-vani-drawer-open="vani-listing-filters"]')
                    ->assertScript("document.querySelector('#vani-listing-filters').open", false);
            }
        }
    }
});

it('sắp xếp mobile giữ bộ lọc và focus khi cập nhật kết quả tại chỗ', function () {
    $page = visit('/tim-kiem?q=lua&brand=lumiere')->on()->mobile();
    $page->script('() => { window.originalListing = true; }');

    $page->select('#vani-listing-sort', 'price_desc')
        ->assertQueryStringHas('sort', 'price_desc')
        ->assertQueryStringHas('q', 'lua')
        ->assertQueryStringHas('brand', 'lumiere')
        ->assertScript('window.originalListing', true)
        ->assertScript("document.activeElement?.id === 'vani-listing-sort'", true)
        ->assertSeeIn('[data-vani-listing-status]', '1 sản phẩm')
        ->assertNoJavaScriptErrors();
});

it('gallery mobile đổi ảnh ngay và chỉ tải PhotoSwipe khi khách phóng to', function () {
    $page = visit("/san-pham/{$this->product->slug}?sku={$this->s->sku}")->on()->mobile();
    $page->assertScript(<<<'JS'
        (() => {
            const style = (selector) => getComputedStyle(document.querySelector(selector));
            const product = style('h1.vani-product-title');
            const panel = style('#vani-search-drawer-title');
            const tracking = (style) => parseFloat(style.letterSpacing) / parseFloat(style.fontSize);
            return product.textTransform === 'none'
                && product.fontFamily.includes('Anivele')
                && Math.abs(tracking(product) - 0.015) < 0.001
                && Math.abs(tracking(panel) - 0.16) < 0.001
                && parseFloat(product.fontSize) > parseFloat(panel.fontSize)
                && product.fontWeight === '400'
                && style('[data-product-price]').fontVariantNumeric === 'tabular-nums'
                && ['[data-variant-picker] legend', '[data-pdp-purchase]'].every(selector => style(selector).textTransform === 'uppercase');
        })()
        JS, true)
        ->assertScript("performance.getEntriesByType('resource').some(({ name }) => /photoswipe|swiper-bundle/.test(name))", false)
        ->click('[data-gallery-next]')
        ->assertSeeIn('[data-gallery-position]', '2')
        ->assertVisible('[data-gallery-thumb][data-index="1"][aria-current="true"]');
    $page->script(<<<'JS'
        () => {
            document.querySelector('[data-gallery-slide]:nth-child(2) a').focus({ preventScroll: true });
            window.zoomScroll = window.scrollY;
        }
    JS);
    $page->keys('[data-gallery-slide]:nth-child(2) a', 'Enter')
        ->assertVisible('.pswp')
        ->assertScript('location.hash', '')
        ->assertScript('document.activeElement === document.querySelector(".pswp")', true)
        ->keys('.pswp', 'ArrowLeft')
        ->assertSeeIn('[data-gallery-position]', '1')
        ->keys('.pswp', 'Escape')
        ->assertMissing('.pswp')
        ->assertScript("document.activeElement === document.querySelector('[data-gallery-slide]:nth-child(1) a')", true)
        ->assertScript('Math.abs(window.scrollY - window.zoomScroll) <= 1', true)
        ->click('[data-gallery-slide]:nth-child(1) a')
        ->assertVisible('.pswp .pswp__item:first-child')
        ->click('.pswp__button--close')
        ->assertMissing('.pswp')
        ->assertScript('location.hash', '')
        ->assertScript('Math.abs(window.scrollY - window.zoomScroll) <= 1', true)
        ->assertNoJavaScriptErrors();
});

it('chọn lọc bằng bàn phím giữ ngăn mở và focus ở mục vừa chọn; đóng ngăn trả focus về nút lọc', function (int $width) {
    $trigger = '[data-vani-drawer-open="vani-listing-filters"]';
    $page = visit('/tim-kiem')->resize($width, 844);
    $page->keys($trigger, 'Enter')
        ->assertVisible('#vani-listing-filters[open]')
        ->keys('#vani-listing-filters [data-vani-drawer-close]', 'Escape')
        ->assertScript("document.activeElement?.dataset.vaniDrawerOpen === 'vani-listing-filters'", true)
        ->keys($trigger, 'Enter')
        ->keys('#vani-listing-filters [data-filter="brand"] a', 'Enter')
        ->assertVisible('#vani-listing-filters[open] [data-filter="brand"] a[aria-current="true"]')
        ->assertScript("document.activeElement?.matches('[data-filter=\"brand\"] a[aria-current=\"true\"]')", true)
        ->assertScript("document.querySelector('[data-vani-filter-results]').textContent.replace(/\\D/g, '') === document.querySelector('[data-vani-listing-count]').textContent.replace(/\\D/g, '')", true)
        ->keys('[data-vani-filter-results]', 'Enter')
        ->assertMissing('#vani-listing-filters[open]')
        ->assertSee('Bỏ tất cả bộ lọc')
        ->assertScript("document.activeElement?.dataset.vaniDrawerOpen === 'vani-listing-filters'", true)
        ->assertNoJavaScriptErrors();
})->with([375, 1280]);

it('ngăn bộ lọc: mọi nhóm mở sẵn (tiêu đề + lựa chọn hiện)', function () {
    $visibleGroups = "[...document.querySelectorAll('#vani-listing-filters [data-filter]')].map((group) => group.querySelector('h2').checkVisibility() && [...group.querySelectorAll('a, input')].every((control) => control.checkVisibility())).join()";
    visit('/tim-kiem')->resize(375, 844)
        ->click('[data-vani-drawer-open="vani-listing-filters"]')
        ->assertVisible('#vani-listing-filters[open]')
        ->assertScript("document.querySelectorAll('#vani-listing-filters [data-filter]').length >= 2", true)
        ->assertScript("({$visibleGroups}).includes('false')", false)
        ->assertNoJavaScriptErrors();
});

it('ngăn bộ lọc: thu gọn nhóm bằng tiêu đề (bàn phím được), lọc xong nhóm đã thu gọn vẫn thu gọn', function () {
    $trigger = '[data-vani-drawer-open="vani-listing-filters"]';
    $other = '#vani-listing-filters details[data-filter]:not([data-filter="brand"])';
    $page = visit('/tim-kiem')->resize(375, 844)->click($trigger);
    $key = $page->script("() => document.querySelector('{$other}').dataset.filter");
    $group = "#vani-listing-filters details[data-filter=\"{$key}\"]";

    $page->keys("{$group} > summary", 'Enter')
        ->assertScript("document.querySelector('{$group}').open", false)
        ->assertMissing("{$group} a, {$group} input:not([type=hidden])")
        ->keys('#vani-listing-filters [data-filter="brand"] a', 'Enter')
        ->assertVisible('#vani-listing-filters[open] [data-filter="brand"] a[aria-current="true"]')
        ->assertScript("document.querySelector('{$group}').open", false)
        ->assertScript("document.querySelector('#vani-listing-filters [data-filter=\"brand\"]').open", true)
        ->click("{$group} > summary")
        ->assertScript("document.querySelector('{$group}').open", true)
        ->assertNoJavaScriptErrors();
});

it('trang sản phẩm trên điện thoại: thanh mua nhanh có tên và giá, ẩn khi nút mua hoặc chân trang trong màn hình', function () {
    $bar = '[data-pdp-shortcut]';
    $page = visit("/san-pham/{$this->product->slug}")->resize(375, 667)
        ->assertVisible($bar)
        ->assertScript("document.querySelector('[data-pdp-shortcut-price]').textContent === document.querySelector('[data-product-price] [data-price]').textContent.replace(/\\s+/g, ' ').trim()", true)
        ->assertSeeIn($bar, 'Đầm lụa')
        ->click("{$bar} a")
        ->assertMissing($bar);
    $page->script("() => window.scrollTo({ top: document.body.scrollHeight, behavior: 'instant' })");
    $page->assertMissing($bar)->assertNoJavaScriptErrors();
});

it('lọc tại chỗ giữ vị trí cuộn trên mobile', function () {
    $trigger = '[data-vani-drawer-open="vani-listing-filters"]';
    $page = visit('/tim-kiem')->resize(390, 844);
    $page->script(<<<'JS'
        () => {
            const main = document.getElementById('main-content');
            main.style.minHeight = '200vh';
            main.style.paddingTop = '240px';
            window.scrollTo({ top: 80, behavior: 'instant' });
        }
    JS);
    $page->click($trigger)->assertVisible('#vani-listing-filters[open]');
    $page->script(<<<'JS'
        () => {
            document.querySelector('#vani-listing-filters [data-filter="brand"] a').focus({ preventScroll: true });
            window.filterScroll = window.scrollY;
        }
    JS);
    $page->keys('#vani-listing-filters [data-filter="brand"] a', 'Enter')
        ->assertSee('Bỏ tất cả bộ lọc')
        ->assertScript('Math.abs(window.scrollY - window.filterScroll) <= 1', true)
        ->assertNoJavaScriptErrors();
});

it('Back và Forward qua liên kết đến nội dung chính giữ nguyên danh sách', function () {
    $page = visit('/tim-kiem')->resize(1280, 844);
    $page->script(<<<'JS'
        () => {
            window.initialListing = document.querySelector('[data-vani-listing]');
            window.listingRefreshes = 0;
            const fetch = window.fetch;
            window.fetch = (url, options) => {
                if (new URL(url, location.href).pathname === location.pathname) window.listingRefreshes++;
                return fetch(url, options);
            };
        }
    JS);

    $page->keys('a[href="#main-content"]', 'Enter')
        ->assertScript('location.hash', '#main-content')
        ->assertScript('document.activeElement.id', 'main-content')
        ->back()->assertScript('location.hash', '')
        ->forward()->assertScript('location.hash', '#main-content')
        ->assertScript('window.initialListing === document.querySelector("[data-vani-listing]")', true)
        ->assertScript('window.listingRefreshes', 0)
        ->assertNoJavaScriptErrors();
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

it('trang chủ mặc định và trang chủ có khối thương hiệu đều dành kích thước cho logo', function (bool $configured) {
    T::seed(function () use ($configured): void {
        $library = app(MediaLibrary::class);
        $wideLogo = $library->store(UploadedFile::fake()->image('wide.jpg', 600, 180));
        $tallLogo = $library->store(UploadedFile::fake()->image('tall.jpg', 180, 600));
        $this->brand->update(['name' => 'Logo ngang', 'logo_media_id' => $wideLogo->id]);
        Brand::factory()->create(['name' => 'Logo dọc', 'logo_media_id' => $tallLogo->id]);
        if ($configured) {
            app(BuilderEngine::class)->save([['type' => 'brand_grid', 'config' => ['title' => 'Thương hiệu mùa này']]]);
        }
    });

    $page = visit('/')->on()->mobile()
        ->assertVisible('main img[alt="Logo ngang"]')
        ->assertVisible('main img[alt="Logo dọc"]')
        ->assertNoJavaScriptErrors();
    $metrics = mobilePageMetrics($page);

    expect($metrics['unsized'])->toBe([])
        ->and($metrics['overflow'])->toBeLessThanOrEqual(0)
        ->and($metrics['js_kb'])->toBeLessThanOrEqual(MOBILE_JS_BUDGET_KB)
        ->and($metrics['css_kb'])->toBeLessThanOrEqual(MOBILE_CSS_BUDGET_KB);
})->with(['trang mặc định' => [false], 'trang dựng bằng khối' => [true]]);

it('bàn phím có thể bỏ qua điều hướng để vào nội dung chính trên desktop', function () {
    visit('/')->keys('css=body', 'Tab')
        ->assertScript('document.activeElement.getAttribute("href")', '#main-content')
        ->keys('a[href="#main-content"]', 'Enter')
        ->assertScript('document.activeElement.id', 'main-content')
        ->assertNoJavaScriptErrors();
});

it('mobile Back và Forward khôi phục bộ lọc, kết quả rỗng và từ khoá trên cùng trang', function () {
    $page = visit('/tim-kiem?q=lua&sort=newest&opt%5Bsize%5D=XL')->on()->mobile()
        ->assertSee('Không có sản phẩm phù hợp.')
        ->click('Bỏ tất cả bộ lọc')
        ->waitForText('Đầm lụa')
        ->assertQueryStringHas('q', 'lua')
        ->assertQueryStringHas('sort', 'newest');

    $page->back()->waitForText('Không có sản phẩm phù hợp.')
        ->assertScript("new URLSearchParams(location.search).get('opt[size]')", 'XL')
        ->assertSee('Bỏ tất cả bộ lọc')
        ->forward()->waitForText('Đầm lụa')
        ->assertNoJavaScriptErrors();
});

it('gửi hai thao tác lọc liên tiếp: chỉ kết quả mới nhất được ghi vào history', function () {
    $page = visit('/tim-kiem?q=lua&opt%5Bsize%5D=XL&brand=lumiere')->on()->mobile()
        ->assertSee('Không có sản phẩm phù hợp.');
    $page->script(<<<'JS'
        () => {
            const originalFetch = window.fetch;
            const listing = document.querySelector('[data-vani-listing]');
            const before = history.length;
            let releaseFirstResponse;
            const firstResponse = new Promise((resolve) => { releaseFirstResponse = resolve; });
            let reportFirstRequest;
            window.firstListingAborted = new Promise((resolve) => { reportFirstRequest = resolve; });
            let requestCount = 0;
            window.fetch = async (url, options) => {
                if (!new URL(url, location.href).searchParams.has('q') || ++requestCount !== 1) return originalFetch(url, options);
                await firstResponse;
                try {
                    const response = await originalFetch(url, options);
                    reportFirstRequest(false);
                    return response;
                } catch (error) {
                    reportFirstRequest(error.name === 'AbortError');
                    throw error;
                }
            };
            document.addEventListener('vani:content-updated', () => {
                releaseFirstResponse();
                window.laterListingWon = history.length === before + 1 && location.search === '?q=lua';
            });
            listing.querySelector('a[aria-label^="Bỏ lọc"]').click();
            [...listing.querySelectorAll('a')].find((link) => link.textContent === 'Bỏ tất cả bộ lọc').click();
        }
    JS);

    $page->waitForText('Đầm lụa')
        ->assertScript('window.firstListingAborted', true)
        ->assertScript('window.laterListingWon', true)
        ->assertNoJavaScriptErrors();
});

it('sản phẩm dưới màn hình đầu chờ hiệu ứng và hiện ra khi cuộn tới', function () {
    foreach (range(1, 9) as $index) {
        T::product(null, ['name' => "Đầm {$index}", 'category_ids' => [$this->category->id]]);
    }
    $page = visit('/danh-muc/dam')->on()->mobile();
    retry(10, function () use ($page) {
        expect($page->script("() => document.querySelectorAll('[data-vani-motion-pending]').length"))->toBeGreaterThan(0);
    }, 100);

    $page->script('() => window.scrollTo(0, document.body.scrollHeight)');
    $page->wait(1)
        ->assertScript("document.querySelectorAll('[data-vani-motion-pending]').length", 0)
        ->assertNoJavaScriptErrors();
});

it('toast đóng được cả khi hiệu ứng bị tắt', function (string $css) {
    $page = visit('/')->on()->mobile();
    $page->script(<<<JS
        () => {
            const style = document.createElement('style');
            style.textContent = '{$css}';
            document.head.append(style);
            window.vani.toast.show('Đã lưu', 'success', 0);
        }
    JS);
    $page->assertVisible('[data-vani-toast]')->click('[data-vani-toast-close]');
    $page->wait(1)
        ->assertScript("document.querySelectorAll('[data-vani-toast]').length", 0)
        ->assertNoJavaScriptErrors();
})->with(['có hiệu ứng' => '', 'tắt hiệu ứng' => '* { animation: none !important; }']);

it('toast nằm giữa màn hình, thay thông báo cũ, tự đóng và không dựng HTML trong nội dung', function () {
    $page = visit('/')->on()->mobile();
    $page->script(<<<'JS'
        () => {
            window.vani.toast.show('Cũ', 'info', 0);
            window.vani.toast.show('<img src=x onerror="window.toastXss = true">', 'error', 0);
        }
    JS);
    $page->wait(1)
        ->assertScript("document.querySelectorAll('[data-vani-toast]').length", 1)
        ->assertScript("document.querySelector('[data-vani-toast]').getAttribute('role')", 'alert')
        ->assertScript("document.querySelector('[data-vani-toast-message]').textContent", '<img src=x onerror="window.toastXss = true">')
        ->assertScript("document.querySelectorAll('[data-vani-toast] img').length", 0)
        ->assertScript('window.toastXss === undefined', true)
        ->assertScript(<<<'JS'
            (() => {
                const rect = document.querySelector('[data-vani-toast]').getBoundingClientRect();
                return Math.abs(rect.left + rect.width / 2 - document.documentElement.clientWidth / 2) <= 1
                    && Math.abs(rect.top + rect.height / 2 - window.innerHeight / 2) <= 1;
            })()
        JS, true);

    $page->script("() => window.vani.toast.show('Tự đóng', 'success', 300)");
    $page->wait(1)
        ->assertScript("document.querySelectorAll('[data-vani-toast]').length", 0)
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

it('toast hiện trên drawer đang mở và vẫn bấm đóng được', function () {
    $page = visit('/')->on()->mobile();
    $page->script(<<<'JS'
        () => {
            document.getElementById('vani-cart-drawer').showModal();
            window.vani.toast.show('Đã cập nhật giỏ', 'success', 0);
        }
    JS);
    $page->click('[data-vani-toast-close]')->wait(1)
        ->assertScript("document.querySelectorAll('[data-vani-toast]').length", 0)
        ->assertScript("document.getElementById('vani-cart-drawer').open", true)
        ->assertNoJavaScriptErrors();
});

it('toast ở lại và vẫn bấm được khi giỏ mini đóng hoặc mở sau nó', function () {
    $page = visit('/')->on()->mobile();
    $page->script(<<<'JS'
        () => {
            document.getElementById('vani-cart-drawer').showModal();
            window.vani.toast.show('Đã cập nhật giỏ', 'error', 0);
            document.getElementById('vani-cart-drawer').close();
        }
    JS);
    $page->wait(1)
        ->assertVisible('body > [data-vani-toast]')
        ->assertScript("document.querySelector('[data-vani-toast]').matches(':popover-open')", true);

    $page->script("() => document.getElementById('vani-cart-drawer').showModal()");
    $page->wait(1)
        ->assertVisible('#vani-cart-drawer > [data-vani-toast]')
        ->click('[data-vani-toast-close]')
        ->assertMissing('[data-vani-toast]')
        ->assertScript("document.getElementById('vani-cart-drawer').open", true)
        ->assertNoJavaScriptErrors();
});

it('Esc trong toast chỉ đóng toast, trả focus về chỗ cũ', function () {
    $page = visit('/')->on()->mobile();
    $page->script(<<<'JS'
        () => {
            document.getElementById('vani-cart-drawer').showModal();
            window.focusBefore = document.activeElement;
            window.vani.toast.show('Lỗi', 'error', 0);
            document.querySelector('[data-vani-toast-close]').focus();
        }
    JS);
    $page->keys('[data-vani-toast-close]', 'Escape')
        ->assertMissing('[data-vani-toast]')
        ->assertScript("document.getElementById('vani-cart-drawer').open", true)
        ->assertScript('document.activeElement === window.focusBefore', true)
        ->assertNoJavaScriptErrors();
});

it('toast dừng đếm giờ khi khách chuyển tab, quay lại thì đếm tiếp', function () {
    $page = visit('/')->on()->mobile();
    $page->script(<<<'JS'
        () => {
            window.setHidden = (hidden) => {
                Object.defineProperty(document, 'hidden', { configurable: true, get: () => hidden });
                document.dispatchEvent(new Event('visibilitychange'));
            };
            window.vani.toast.show('Đã lưu', 'success', 800);
            window.setHidden(true);
        }
    JS);
    $page->wait(2)->assertVisible('[data-vani-toast]');
    $page->script('() => window.setHidden(false)');
    $page->wait(2)
        ->assertScript("document.querySelectorAll('[data-vani-toast]').length", 0)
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

it('trang chủ bố cục bán lẻ: không cuộn ngang, trong ngân sách CSS và JS, dải trượt có nút', function () {
    T::seed(function (): void {
        app()->register(StorefrontExtrasServiceProvider::class);
        $image = app(MediaLibrary::class)->store(UploadedFile::fake()->image('khoi.jpg', 2400, 1200))->id;
        $story = fn (int $number): array => ['media' => $image, 'title' => "Chất liệu {$number}", 'text' => 'Mềm và thoáng'];
        app(BuilderEngine::class)->save([
            ['type' => 'extras_slideshow', 'config' => ['layout' => 'cover', 'interval' => 0, 'slides' => [
                ['media' => $image, 'title' => 'Mùa hè', 'link' => '/tim-kiem', 'label' => 'Mua ngay'], ['media' => $image, 'title' => 'Mùa thu'],
            ]]],
            ['type' => 'extras_product_rail', 'config' => ['title' => 'Hàng mới', 'source' => 'newest', 'tone' => 'dark']],
            ['type' => 'extras_story_grid', 'config' => ['title' => 'Chất liệu', 'tone' => 'warm', 'stories' => array_map($story, range(1, 6))]],
            ['type' => 'extras_story_grid', 'config' => ['title' => 'Cộng đồng', 'layout' => 'rail', 'stories' => array_map($story, range(1, 7))]],
        ]);
    });

    $page = visit('/')->on()->mobile()->assertSee('Mùa hè');
    foreach ([320, 390, 768, 1024, 1440, 1920] as $width) {
        $metrics = mobilePageMetrics($page->resize($width, 900));
        expect($metrics['overflow'])->toBeLessThanOrEqual(0, "{$width}px: cuộn ngang")
            ->and($metrics['unsized'])->toBe([])
            ->and($metrics['css_kb'])->toBeLessThanOrEqual(MOBILE_CSS_BUDGET_KB)
            ->and($metrics['js_kb'])->toBeLessThanOrEqual(MOBILE_JS_BUDGET_KB);
    }
    $page->resize(1440, 900)
        ->assertScript('document.querySelector(".extras-bleed").getBoundingClientRect().width === document.documentElement.clientWidth')
        // Thẻ đang chờ hiệu ứng xuất hiện không làm dải cuộn dọc được.
        ->assertScript('document.querySelectorAll(".vani-rail-track [data-vani-motion]").length > 0')
        ->assertScript('[...document.querySelectorAll(".vani-rail-track")].every((track) => { track.querySelectorAll("[data-vani-motion]").forEach((item) => item.setAttribute("data-vani-motion-pending", "")); return getComputedStyle(track).overflowY === "hidden" && track.scrollHeight === track.clientHeight; })')
        ->click('.extras-wide-rail [data-rail-next]')->wait(0.8)
        ->assertScript('document.querySelector(".extras-wide-rail [data-rail-track]").scrollLeft > 0')
        ->assertNoJavaScriptErrors();
});

it('trình chiếu tự chuyển rồi quay về đầu, dừng khi rê chuột, nút chuyển slide', function () {
    T::seed(function (): void {
        app()->register(StorefrontExtrasServiceProvider::class);
        $image = app(MediaLibrary::class)->store(UploadedFile::fake()->image('slide.jpg', 1600, 900))->id;
        app(BuilderEngine::class)->save([['type' => 'extras_slideshow', 'config' => ['interval' => 1, 'slides' => [
            ['media' => $image, 'title' => 'Slide một'], ['media' => $image, 'title' => 'Slide hai'],
        ]]]]);
    });
    $slide = "Math.round(document.querySelector('[data-carousel-track]').scrollLeft / document.querySelector('[data-carousel-track]').clientWidth)";
    // Số slide đã đi qua khi không đụng vào: 0 → 1 → 0.
    $watch = "new Promise((done) => { const seen = [{$slide}]; const timer = setInterval(() => { const now = {$slide}; if (now !== seen.at(-1)) seen.push(now); if (seen.length > 2) { clearInterval(timer); done(seen.join()); } }, 50); setTimeout(() => done(seen.join()), 6000); })";

    $page = visit('/')->resize(1280, 900);
    expect($page->script($watch))->toMatch('/^(0,1,0|1,0,1)$/');

    $page->hover('[data-extras-slideshow]')->wait(0.8);
    $before = $page->script($slide);
    $page->wait(1.6)->assertScript($slide, $before)
        ->click('[data-carousel-next]')->wait(0.8)->assertScript($slide, 1 - $before)
        ->click('[data-carousel-prev]')->wait(0.8)->assertScript($slide, $before)
        ->assertNoJavaScriptErrors();
});

it('thẻ ảnh chuyển lớp khi hover desktop và bỏ lớp phụ khi dùng cảm ứng', function () {
    $path = '/thuong-hieu/'.$this->brand->slug;
    $card = '[data-vani-product="'.$this->product->slug.'"]';
    $layer = $card.' [data-vani-card-hover]';
    $opacity = "getComputedStyle(document.querySelector('{$layer}')).opacity";
    $scale = "new DOMMatrix(getComputedStyle(document.querySelector('{$layer} img')).transform).a";
    visit($path)->assertPresent($layer.' img[loading=lazy]')->assertScript($opacity, '0')
        ->assertScript("getComputedStyle(document.querySelector('{$card} .vani-product-card-media')).aspectRatio", '3 / 4')
        ->assertScript("getComputedStyle(document.querySelector('{$layer}')).transitionDuration", '0.42s')
        ->assertScript($scale, 1)
        ->hover($card)->wait(0.8)->assertScript($opacity, '1')
        ->assertScript("{$scale} > 1 && {$scale} <= 1.025")
        ->hover('.vani-site-header')->wait(0.5)->assertScript($opacity, '0')
        ->assertNoJavaScriptErrors();

    visit($path)->on()->mobile()
        ->assertScript("getComputedStyle(document.querySelector('{$layer}')).display", 'none')
        ->assertScript("!document.querySelector('{$layer} img').currentSrc.startsWith('http')")
        ->assertNoJavaScriptErrors();
});

it('chân trang: điện thoại là accordion đóng sẵn, bấm hoặc Enter thì mở; máy tính luôn hiện nội dung', function () {
    $section = '.vani-site-footer [data-vani-footer-section]';
    $link = "{$section} a[href$='/tra-cuu-don']";

    visit('/tim-kiem')->resize(375, 667)
        ->assertMissing($link)
        ->click("{$section} > summary")
        ->assertVisible($link)
        ->keys("{$section} > summary", 'Enter')
        ->assertMissing($link)
        ->assertScript("document.querySelector('{$section} > summary').offsetHeight >= 44", true)
        ->resize(1280, 800)
        ->assertVisible($link)
        ->assertMissing("{$section} > summary")
        ->assertNoJavaScriptErrors();
});
