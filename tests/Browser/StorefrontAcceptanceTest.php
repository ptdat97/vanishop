<?php

use Database\Seeders\Demo\DemoOrders;
use Database\Seeders\Demo\DemoPassword;
use Database\Seeders\Demo\DemoProducts;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Ordering\Persistence\Models\Order;

/*
| Nghiệm thu theme vani-base trên cửa hàng demo đủ plugin: đi qua mọi trang khách mở được, ở điện thoại, máy tính bảng và máy tính.
| Từng tính năng có test riêng cùng thư mục; ở đây kiểm điều mọi trang phải đạt (ACCEPTANCE_CHECK + axe) và một lượt mua xuyên các phần
| của trang chủ, trang sản phẩm. Lỗi của mọi trang gom lại rồi báo một lần.
*/

beforeEach(function () {
    Storage::fake('public');
    Cache::flush();
    $this->seed(DemoSeeder::class);
    // Dòng đơn chụp lại địa chỉ ảnh theo APP_URL lúc nạp; server của test ở cổng khác nên bỏ tên miền để ảnh tải từ chính nó.
    DB::table('order_lines')->whereNotNull('image_url')->update(['image_url' => DB::raw('replace(image_url, '.DB::getPdo()->quote(url('/')).", '')")]);
});

/** Trả danh sách lỗi của trang đang mở. Cuộn hết trang trước để ảnh tải chậm và phần hiện dần đều đã hiện. */
const ACCEPTANCE_CHECK = <<<'JS'
async () => {
    document.documentElement.style.scrollBehavior = 'auto';
    for (let y = 0; y < document.documentElement.scrollHeight; y += innerHeight * 0.8) {
        scrollTo(0, y);
        await new Promise((resolve) => setTimeout(resolve, 40));
    }
    scrollTo(0, 0);
    // Hiệu ứng hiện dần xong thì màu chữ mới là màu thật để đo tương phản.
    // Thanh thông báo tự đổi dòng: rê chuột vào để dừng, không thì nó mờ đi đúng lúc đang đo. Mờ đi xong mới tới hiện ra nên chờ nhiều lượt.
    document.querySelector('[data-vani-store-contents-announcement]')?.dispatchEvent(new MouseEvent('mouseenter'));
    const deadline = performance.now() + 2000;
    while (performance.now() < deadline) {
        const running = document.getAnimations().filter((animation) => animation.playState === 'running' && animation.effect?.getComputedTiming().endTime !== Infinity);
        if (!running.length) break;
        await Promise.race([Promise.allSettled(running.map((animation) => animation.finished)), new Promise((resolve) => setTimeout(resolve, deadline - performance.now()))]);
        await new Promise((resolve) => setTimeout(resolve, 0));
    }
    await Promise.race([Promise.all([...document.images].filter((image) => image.currentSrc).map((image) => image.decode().catch(() => {}))), new Promise((resolve) => setTimeout(resolve, 3000))]);

    const issues = [];
    const shown = (element) => element.checkVisibility({ visibilityProperty: true }) && element.getBoundingClientRect().width > 0;
    const attributes = [...document.querySelectorAll('[aria-label], [title], [placeholder], [alt]')].flatMap((element) => ['aria-label', 'title', 'placeholder', 'alt'].map((name) => element.getAttribute(name) ?? ''));
    const words = `${document.title} ${document.body.innerText} ${attributes.join(' ')}`;

    if (document.documentElement.scrollWidth > innerWidth) issues.push(`tràn ngang ${document.documentElement.scrollWidth}px`);
    for (const image of document.images) if (image.currentSrc && image.complete && image.naturalWidth === 0) issues.push(`ảnh hỏng ${image.currentSrc}`);
    for (const [text] of words.matchAll(/\b[a-z][a-z-]*::[a-z_]+(\.[a-z_]+)*|\bundefined\b|\bNaN\b|\[object |(?<![\w:]):[a-z_]{3,}\b/g)) issues.push(`chữ lộ "${text}"`);
    if ([...document.querySelectorAll('h1')].filter((heading) => heading.checkVisibility()).length !== 1) issues.push('không đúng một h1');
    if (document.querySelectorAll('main').length !== 1) issues.push('không đúng một main');
    for (const button of document.querySelectorAll('.vani-carousel-nav')) {
        const box = button.getBoundingClientRect();
        for (const text of shown(button) ? button.parentElement.querySelectorAll('figcaption > *') : []) {
            const range = document.createRange();
            range.selectNodeContents(text);
            if ([...range.getClientRects()].some((line) => line.width > 0 && line.left < box.right && line.right > box.left && line.top < box.bottom && line.bottom > box.top)) issues.push(`nút trình chiếu che chữ "${text.textContent.trim()}"`);
        }
    }
    const ids = [...document.querySelectorAll('[id]')].map((element) => element.id);
    for (const id of new Set(ids.filter((id, index) => ids.indexOf(id) !== index))) issues.push(`trùng id ${id}`);
    for (const icon of document.querySelectorAll('i[data-lucide]')) if (shown(icon)) issues.push(`biểu tượng không hiện ${icon.dataset.lucide}`);
    const header = document.querySelector('[data-vani-header="desktop"]');
    if (header && shown(header) && header.offsetHeight > 80) issues.push(`header xuống hai hàng (${header.offsetHeight}px)`);
    for (const { name, responseStatus } of performance.getEntriesByType('resource')) if (responseStatus >= 400) issues.push(`HTTP ${responseStatus} ${name}`);
    for (const { message } of window.__pestBrowser?.jsErrors ?? []) issues.push(`lỗi JS ${message}`);

    return { status: performance.getEntriesByType('navigation')[0].responseStatus, issues: [...new Set(issues)] };
}
JS;

/** Tóm tắt lỗi trợ năng của axe mức nghiêm trọng trở lên: luật, chỗ đầu tiên, số chỗ. */
const ACCEPTANCE_AXE = <<<'JS'
async () => (await window.axe.run()).violations.filter(({ impact }) => ['critical', 'serious'].includes(impact))
    .flatMap(({ id, nodes }) => nodes.slice(0, 4).map(({ html, any }) => `axe ${id} (${nodes.length} chỗ): ${html.replace(/\s+/g, ' ').slice(0, 160)} — ${any[0]?.message ?? ''}`))
JS;

/**
 * Mở từng trang và gom lỗi theo đường dẫn; trang nghiệm thu đạt thì mảng rỗng.
 *
 * @param  array<int|string, int|string>  $paths  đường dẫn, hoặc đường dẫn => mã HTTP mong đợi
 * @return array<string, list<string>>
 */
function acceptanceIssues(mixed $page, array $paths): array
{
    // Không dùng assertNoAccessibilityIssues(): dừng ở trang lỗi đầu tiên và chụp ảnh cả trang dài.
    $axe = (string) file_get_contents(base_path('vendor/pestphp/pest-plugin-browser/resources/js/axe.min.js'));
    $found = [];
    foreach ($paths as $key => $value) {
        [$path, $status] = is_int($key) ? [$value, 200] : [$key, $value];
        $page->navigate($path);
        $result = $page->script(ACCEPTANCE_CHECK);
        $issues = $result['issues'];
        if ($result['status'] !== $status) {
            $issues[] = "HTTP {$result['status']}, mong {$status}";
        }
        $page->script($axe);
        $issues = [...$issues, ...$page->script(ACCEPTANCE_AXE)];
        if ($issues !== []) {
            $found[$path] = $issues;
        }
    }

    return $found;
}

function acceptanceProduct(string $code): string
{
    return '/san-pham/'.DB::table('products')->where('product_code', $code)->value('slug');
}

dataset('bề rộng', ['điện thoại' => [390, 844], 'máy tính bảng dọc' => [768, 1024], 'máy tính bảng ngang' => [1024, 768], 'máy tính' => [1440, 900]]);

it('trang bán hàng: mở được, không lỗi, không tràn, đọc được bằng trình đọc màn hình', function (int $width, int $height) {
    $page = visit('/')->resize($width, $height);

    expect(acceptanceIssues($page, [
        '/', '/danh-muc', '/danh-muc/ao', '/danh-muc/dam', '/bo-suu-tap', '/bo-suu-tap/mac-dep-mot-mon', '/thuong-hieu', '/thuong-hieu/vani-basic',
        '/tim-kiem', '/tim-kiem?q=dam', '/tim-kiem?q=khong-co-gi-het',
        acceptanceProduct('VS-A02'), acceptanceProduct('VS-S01'), acceptanceProduct('VS-V03'), acceptanceProduct('VS-D01'),
        acceptanceProduct(DemoProducts::MULTI_COLOR), acceptanceProduct(DemoProducts::THREE_AXIS), acceptanceProduct(DemoProducts::SINGLE_SKU),
        acceptanceProduct(DemoProducts::INCOMING), acceptanceProduct(DemoProducts::SOLD_OUT),
    ]))->toBe([]);
})->with('bề rộng');

it('trang nội dung, giỏ, tài khoản khách vãng lai và trang lỗi', function (int $width, int $height) {
    $page = visit('/')->resize($width, $height);
    $slugs = fn (string $table, string $prefix): array => DB::table($table)->where('status', 'published')->pluck('slug')->map(fn (string $slug): string => $prefix.$slug)->all();

    expect(acceptanceIssues($page, [
        '/uu-dai', '/combo', '/lookbook', '/lookbook/'.DB::table('plg_lookbooks')->value('slug'), '/tin-tuc', ...$slugs('plg_cms_posts', '/tin-tuc/'), ...$slugs('plg_cms_pages', '/trang/'),
        '/gio-hang', '/tra-cuu-don', '/yeu-thich', '/tai-khoan/dang-nhap', '/tai-khoan/dang-ky', '/tai-khoan/quen-mat-khau',
        '/dia-chi-la' => 404, '/san-pham/khong-co' => 404, acceptanceProduct(DemoProducts::ARCHIVED) => 410,
    ]))->toBe([]);
})->with('bề rộng');

it('trang tài khoản, giỏ có hàng và thanh toán của khách đã đăng nhập', function (int $width, int $height) {
    $page = visit('/tai-khoan/dang-nhap')->resize($width, $height)
        ->fill('#vani-page-login-email', DemoOrders::LAN)->fill('#vani-page-login-password', DemoPassword::LOCAL)
        ->click('form[data-vani-login]:has(#vani-page-login-email) button[type="submit"]')
        ->assertPathIs('/tai-khoan');
    $order = $page->navigate('/tai-khoan/don-hang')->script('() => new URL(document.querySelector(\'main a[href*="/tai-khoan/don-hang/"]\').href).pathname');

    expect(acceptanceIssues($page, [
        '/tai-khoan', '/tai-khoan/don-hang', $order, '/tai-khoan/dia-chi', '/tai-khoan/dia-chi/them', '/tai-khoan/ho-so', '/tai-khoan/xoa',
        '/tai-khoan/ma-giam-gia', '/tai-khoan/diem-thuong', '/tai-khoan/yeu-thich', '/tai-khoan/danh-gia', '/gio-hang', '/thanh-toan',
    ]))->toBe([]);
})->with('bề rộng');

it('bản tiếng Anh: các trang chính', function (int $width, int $height) {
    $page = visit('/')->resize($width, $height);
    $product = DB::table('products')->where('product_code', 'VS-A02')->value('slug');

    expect(acceptanceIssues($page, ['/en', '/en/search', "/en/products/{$product}", '/en/cart', '/en/account/login']))->toBe([]);
})->with('bề rộng');

it('một lượt mua từ trang chủ: dải trượt, thêm nhanh, đọc đánh giá, thêm từ trang sản phẩm, đặt COD, tra cứu đơn', function (int $width, int $height) {
    $rail = '[data-block="extras_product_rail"]';
    $page = visit('/')->resize($width, $height);
    $page->script("() => document.querySelector('{$rail}').scrollIntoView({ block: 'center', behavior: 'instant' })");

    // Dải trượt: chỉ cuộn ngang, trang không trượt theo chiều dọc.
    $before = $page->wait(0.5)->script('() => Math.round(scrollY)');
    // Điện thoại vuốt, không có nút.
    $width < 768 ? $page->script("() => document.querySelector('{$rail} .vani-rail-track').scrollBy({ left: 300 })") : $page->click("{$rail} [data-rail-next]");
    $page->wait(1)
        ->assertScript("document.querySelector('{$rail} .vani-rail-track').scrollLeft > 100", true);
    expect(abs($page->script('() => Math.round(scrollY)') - $before))->toBeLessThanOrEqual(2);

    // Thêm nhanh món một SKU (khăn 250.000 ₫) ngay tại danh mục.
    $scarf = basename(acceptanceProduct(DemoProducts::SINGLE_SKU));
    $page->navigate('/danh-muc/phu-kien')
        ->click("[data-vani-product=\"{$scarf}\"] [data-vani-quick-add]")
        ->click('#vani-quick-add form[data-variant-form] [data-pdp-purchase]')
        ->assertVisible('[data-vani-offcanvas-cart][open]')
        ->assertSeeIn('[data-vani-mini-cart-body] dl', '250.000');

    // Trang sản phẩm: có phần đánh giá; chọn màu, size và thêm vào giỏ.
    $page->navigate(acceptanceProduct('VS-A02'))
        ->assertVisible('[data-reviews-list]');
    $axes = $page->script('() => [...document.querySelectorAll("fieldset[data-option-axis]")].map((axis) => axis.dataset.optionAxis)');
    foreach ($axes as $axis) {
        $page->click("fieldset[data-option-axis=\"{$axis}\"] label:has(input:not(:disabled)) >> nth=0");
    }
    $page->click('[data-pdp-purchase]')
        ->assertVisible('[data-vani-offcanvas-cart][open]')
        ->navigate('/gio-hang')
        ->assertCount('[data-select-line]', 2)
        ->click('[data-cart-bottom] a[href$="/thanh-toan"]')
        ->assertPathIs('/thanh-toan')
        ->fill('#contact\\.full_name', 'Trần Minh Anh')
        ->fill('#contact\\.phone', '0987654321')
        ->select('#province_code', '29')
        ->type('[data-ward-filter]', 'ben thanh')
        ->assertValue('#ward_code', '70101065')
        ->fill('#shipping_address\\.street_line', '45 Nguyễn Huệ')
        ->click('label:has(input[name="payment_method"][value="cod"])')
        ->wait(0.8);
    $orders = Order::query()->count();
    $page->click('[data-checkout-submit]:visible')->assertPathBeginsWith('/don-hang/');

    $order = Order::query()->where('public_id', basename($page->script('() => location.pathname')))->sole();
    expect(Order::query()->count())->toBe($orders + 1)->and($order->payment_method)->toBe('cod');
    $page->assertSee($order->number)
        ->navigate('/tra-cuu-don')
        ->fill('#number', $order->number)
        ->fill('#track-phone', '0987654321')
        ->press('Tra cứu')
        ->assertSee($order->number)
        ->assertSee(number_format($order->total_amount, 0, ',', '.'))
        ->assertNoJavaScriptErrors();
})->with(['điện thoại' => [390, 844], 'máy tính' => [1440, 900]]);
