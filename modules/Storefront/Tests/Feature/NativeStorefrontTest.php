<?php

use Illuminate\Foundation\Vite;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite as ViteFacade;
use Illuminate\Support\HtmlString;
use Modules\Catalog\Application\Products\VariantImages;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Persistence\Models\OptionValue;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Hooks\HookManager;
use Modules\Extension\Contracts\Extensions;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Payment\Application\GatewayRegistry;
use Modules\Payment\Tests\Feature\Fixtures\FakeOnlineGateway;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\StoreClock;
use Modules\Storefront\Application\NativeCart;
use Modules\Storefront\Application\Theme\Themes;
use Modules\Storefront\Contracts\Data\SlotView;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    ['brand' => $this->brand, 's' => $this->s, 'm' => $this->m] = C::store();
    $this->product = $this->s->product;
    $this->urbanx = Brand::factory()->create(['slug' => 'urbanx', 'name' => 'Urbanx']);
    T::product($this->urbanx->id, ['name' => 'Áo thun Urbanx', 'slug' => 'ao-thun-urbanx']);
    $this->checkout = fn (array $overrides = []) => array_replace_recursive([
        'contact' => ['full_name' => 'Nguyễn Thị Lan', 'phone' => '0912345678', 'email' => 'lan@example.com'],
        'shipping_address' => ['region_code' => '29', 'city_code' => '70101065', 'street_line' => '12 Lê Lợi'],
        'shipping_method' => 'standard',
        'payment_method' => 'cod',
        'expected_total' => 330_000,
        'idempotency_key' => 'native-order-0001',
    ], $overrides);
});

it('render SSR: trang chủ, thương hiệu, tìm kiếm, PDP có giá và form thêm giỏ render sẵn ở server', function () {
    skipOnMysqlSearch();
    $this->get('/')->assertOk()->assertSee('Đầm lụa')->assertSee('Urbanx')
        ->assertSee('id="vani-cart-drawer"', false)
        ->assertSee('data-vani-drawer-close', false)
        ->assertSee('data-vani-mini-cart-body', false);
    $this->get('/thuong-hieu')->assertOk()->assertSee('Urbanx');
    $this->get('/tim-kiem?q=dam')->assertOk()->assertSee('Đầm lụa')->assertDontSee('Áo thun Urbanx');

    $this->get("/san-pham/{$this->product->slug}")->assertOk()
        ->assertSee('Đầm lụa')
        ->assertSee('200.000 ₫ – 300.000 ₫')
        ->assertSee('action="'.route('storefront.cart.add').'"', false)
        ->assertSee('name="pdp_product" value="'.e($this->product->slug).'"', false)
        ->assertSee('"@type":"Product"', false)
        ->assertDontSee('display:none', false);
});

it('renders reusable drawer content with escaped title and caller-provided attributes', function () {
    view()->addNamespace('theme', base_path('custom/theme/vani-base/views'));

    $html = Blade::render(
        '<x-theme::drawer id="fixture-drawer" :title="$title" :close-attributes="[\'data-fixture-close\' => true]" data-fixture-drawer>@include(\'theme::partials.cart-drawer-content\')</x-theme::drawer>',
        ['title' => 'Nội dung <an toàn>'],
    );

    expect($html)->toContain('id="fixture-drawer"')
        ->toContain('aria-labelledby="fixture-drawer-title"')
        ->toContain('Nội dung &lt;an toàn&gt;')
        ->toContain('data-vani-drawer-close')
        ->toContain('data-fixture-close')
        ->toContain('data-fixture-drawer')
        ->toContain('data-vani-mini-cart-body');
});

it('thông báo dùng chung hiển thị từ session flash và tin nhắn tùy chỉnh', function () {
    view()->addNamespace('theme', base_path('custom/theme/vani-base/views'));

    // Không có tin nhắn → khung rỗng (trang cache CDN: JS báo bằng toast từ /_vani/phien).
    $html = view('theme::partials.notification')->render();
    expect($html)->toContain('data-vani-notification-container')->not->toContain('data-vani-notification=');

    // Tin nhắn thành công từ session flash (`status`).
    session()->flash('status', 'Đã thêm sản phẩm vào giỏ.');
    $html = view('theme::partials.notification')->render();
    expect($html)->toContain('role="status"')
        ->toContain('Đã thêm sản phẩm vào giỏ.')
        ->toContain('data-vani-notification-close');
    expect($html)->not->toMatch('/(?<!aria-)hidden/'); // icon trang trí có aria-hidden

    // Tin nhắn lỗi từ session flash (`error`) — cùng lúc có cả status và error.
    session()->flash('error', 'Thanh toán không thành công.');
    $html = view('theme::partials.notification')->render();
    expect($html)->toContain('role="alert"')
        ->toContain('Thanh toán không thành công.')
        ->toContain('Đã thêm sản phẩm vào giỏ.');
    expect($html)->not->toMatch('/(?<!aria-)hidden/'); // icon trang trí có aria-hidden

    // Tin nhắn tùy chỉnh truyền vào, thoát HTML (chống XSS).
    $html = view('theme::partials.notification', [
        'messages' => [
            ['type' => 'warning', 'message' => '<script>alert("xss")</script>', 'dismissible' => false],
            ['type' => 'info', 'message' => 'Cảm ơn bạn đã mua hàng.', 'dismissible' => true],
        ],
    ])->render();
    expect($html)->toContain('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;')
        ->toContain('Cảm ơn bạn đã mua hàng.')
        ->toContain('role="status"')
        ->toContain('data-vani-notification-close');
});

it('toast là mẫu rỗng in một lần cuối trang, có đủ biểu tượng theo loại và nút đóng', function () {
    $html = (string) $this->get('/')->assertOk()->getContent();

    expect(substr_count($html, 'data-vani-toast-template'))->toBe(1)
        ->and($html)->toContain('popover="manual" data-vani-toast>')
        ->toContain('<p data-vani-toast-message></p>')
        ->toContain('data-vani-toast-close');
    foreach (['success', 'error', 'warning', 'info'] as $type) {
        expect($html)->toContain('data-vani-toast-icon="'.$type.'"');
    }
});

it('trang thương hiệu chỉ có sản phẩm của brand; brand ẩn, danh mục/sản phẩm không có → 404', function () {
    $this->get('/thuong-hieu/urbanx')->assertOk()->assertSee('Áo thun Urbanx')->assertDontSee('Đầm lụa');

    $this->urbanx->update(['status' => 'hidden']);
    $this->get('/thuong-hieu/urbanx')->assertNotFound();
    $this->get('/danh-muc/khong-co')->assertNotFound();
    $this->get('/san-pham/khong-co')->assertNotFound();
});

it('danh mục và bộ lọc là link thường, giữ tham số và nối giá trị bằng dấu phẩy', function () {
    $category = T::seed(fn () => Category::factory()->create(['slug' => 'dam']));
    T::seed(fn () => $this->product->categories()->attach($category->id));

    $this->get('/danh-muc/dam')->assertOk()->assertSee('Đầm lụa');
    $this->get('/tim-kiem?brand=lumiere')->assertOk()
        ->assertSee(e(url('/tim-kiem').'?brand=lumiere%2Curbanx'), false)
        ->assertDontSee('Áo thun Urbanx');
});

it('mua hàng bằng form: thêm giỏ → sửa số lượng → áp mã → đặt COD → trang cảm ơn; giỏ được làm mới', function () {
    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 2])->assertRedirect('/gio-hang');
    $this->get('/gio-hang')->assertOk()->assertSee('600.000 ₫');

    $line = (int) collect(app(NativeCart::class)->current()->lines)->first()->id;
    $this->post("/gio-hang/{$line}", ['quantity' => 1])->assertRedirect('/gio-hang');

    $this->get('/thanh-toan')->assertOk()->assertSee('330.000 ₫')->assertSee('name="idempotency_key"', false);

    C::promotion(['name' => 'Giảm 10%'], ['GIAM10' => null]);
    $this->post('/thanh-toan', [...($this->checkout)(), 'voucher_code' => 'GIAM10', 'action' => 'quote'])->assertRedirect('/thanh-toan');
    $this->get('/thanh-toan')->assertSee('300.000 ₫');

    $response = $this->post('/thanh-toan', ($this->checkout)(['voucher_code' => 'GIAM10', 'expected_total' => 300_000]));
    $order = Order::query()->withoutGlobalScopes()->sole();
    $response->assertRedirect("/don-hang/{$order->public_id}");

    expect($order->source)->toBe('web')->and((int) $order->total_amount)->toBe(300_000);
    $this->get("/don-hang/{$order->public_id}")->assertOk()->assertSee($order->number)->assertSee('300.000 ₫');
    $this->get('/gio-hang')->assertSee('Giỏ hàng trống');
});

it('lỗi checkout hiện theo trường; tổng thay đổi → quay lại để khách xác nhận', function () {
    $this->post('/gio-hang', ['variant_id' => $this->s->id]);

    $this->post('/thanh-toan', ($this->checkout)(['contact' => ['phone' => '12']]))
        ->assertRedirect('/thanh-toan')->assertSessionHasErrors('contact.phone');
    $this->post('/thanh-toan', ($this->checkout)(['expected_total' => 1]))
        ->assertRedirect('/thanh-toan')->assertSessionHasErrors('business');

    expect(Order::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('giá tăng sau khi khách xem tổng: bị từ chối, trang thanh toán hiện tổng mới để khách xác nhận', function () {
    $this->post('/gio-hang', ['variant_id' => $this->s->id]);
    $this->get('/thanh-toan')->assertSee('name="expected_total" value="330000"', false);
    T::seed(fn () => DB::table('prices')->where('variant_id', $this->s->id)->update(['amount' => 350_000]));

    $this->post('/thanh-toan', ($this->checkout)())->assertRedirect('/thanh-toan')->assertSessionHasErrors('business');
    // Như production (php-fpm: mỗi request dựng controller mới) — test dùng chung app nên bỏ controller đã nhớ trên route,
    // không thì bản dựng giỏ nhớ trong CheckoutController của request đầu (giá cũ) được dùng lại.
    foreach (app('router')->getRoutes() as $route) {
        $route->flushController();
    }
    $this->get('/thanh-toan')->assertOk()
        ->assertSee('name="expected_total" value="380000"', false)
        ->assertSee('380.000 ₫')
        ->assertDontSee('330.000 ₫');

    expect(Order::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('báo giá trong trang trả HTML rút gọn và giữ mã giảm giá đã áp dụng', function () {
    $this->post('/gio-hang', ['variant_id' => $this->s->id]);
    C::promotion(['name' => 'Giảm 10%'], ['GIAM10' => null]);
    $this->post('/thanh-toan', [...($this->checkout)(), 'voucher_code' => 'GIAM10', 'action' => 'quote'])
        ->assertRedirect('/thanh-toan');

    $this->post('/thanh-toan', [...($this->checkout)(), 'voucher_code' => 'CHUA-AP-DUNG', 'action' => 'quote'], ['X-Vani-Checkout-View' => 'quote'])
        ->assertOk()
        ->assertHeaderContains('Cache-Control', 'no-store')
        ->assertSee('name="expected_total" value="300000"', false)
        ->assertSee('value="GIAM10"', false)
        ->assertSee('data-checkout-payment', false)
        ->assertDontSee('data-checkout-form', false);

    $this->get('/thanh-toan')->assertSee('300.000 ₫')->assertSee('value="GIAM10"', false);
    expect(Order::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('áp / bỏ mã trong popup khi có JS (X-Vani-Checkout-View: voucher): đổi mã của giỏ, trả HTML rút gọn, không chuyển trang', function () {
    $this->post('/gio-hang', ['variant_id' => $this->s->id]);
    C::promotion(['name' => 'Giảm 10%'], ['GIAM10' => null]);
    $voucher = ['X-Vani-Checkout-View' => 'voucher'];

    $this->post('/thanh-toan', [...($this->checkout)(), 'voucher_code' => 'GIAM10', 'action' => 'quote'], $voucher)
        ->assertOk()
        ->assertHeaderContains('Cache-Control', 'no-store')
        ->assertSee('name="expected_total" value="300000"', false)
        ->assertSee('data-checkout-voucher="GIAM10"', false)
        // Câu cho toast, cùng câu với trang giỏ.
        ->assertSee('data-voucher-message="'.__('storefront::messages.voucher_applied', ['code' => 'GIAM10']).'"', false)
        ->assertDontSee('data-voucher-notice', false)
        ->assertDontSee('data-checkout-form', false);

    // Mã không dùng được: không gắn, dòng nhắc trong vùng tóm tắt (như form thường).
    $this->post('/thanh-toan', [...($this->checkout)(), 'voucher_code' => 'KHONG-CO', 'action' => 'quote'], $voucher)
        ->assertOk()
        ->assertSee('data-voucher-notice', false)
        ->assertSee('Đơn vẫn đặt được, không kèm mã.')
        ->assertDontSee('data-voucher-message', false)
        ->assertSee('name="expected_total" value="300000"', false);

    $this->post('/thanh-toan', [...($this->checkout)(), 'voucher_remove' => 'GIAM10', 'action' => 'quote'], $voucher)
        ->assertOk()
        ->assertSee('name="expected_total" value="330000"', false)
        ->assertSee('data-voucher-message="'.__('storefront::messages.voucher_code_removed', ['code' => 'GIAM10']).'"', false)
        ->assertDontSee('data-checkout-voucher="GIAM10"', false);

    // Gửi form thường (không JS): cùng câu báo, qua flash của trang.
    $this->post('/thanh-toan', [...($this->checkout)(), 'voucher_code' => 'GIAM10', 'action' => 'quote'])
        ->assertRedirect('/thanh-toan')->assertSessionHas('status', __('storefront::messages.voucher_applied', ['code' => 'GIAM10']));
    $this->post('/thanh-toan', [...($this->checkout)(), 'voucher_remove' => 'GIAM10'])
        ->assertRedirect('/thanh-toan')->assertSessionHas('status', __('storefront::messages.voucher_code_removed', ['code' => 'GIAM10']));
    $this->post('/thanh-toan', [...($this->checkout)(), 'voucher_code' => 'KHONG-CO', 'action' => 'quote'])
        ->assertSessionHas('voucher_notice')->assertSessionMissing('status');

    $this->get('/thanh-toan')->assertSee('330.000 ₫')->assertDontSee('data-checkout-voucher="GIAM10"', false);
    expect(Order::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('chuyển khoản: trang cảm ơn có hướng dẫn chuyển khoản; xem đơn cần token trong phiên', function () {
    config(['vani.bank-transfer.account' => ['bank' => 'Vietcombank', 'account_number' => '0123456789', 'account_name' => 'CONG TY VANI']]);
    $this->post('/gio-hang', ['variant_id' => $this->s->id]);
    $this->post('/thanh-toan', ($this->checkout)(['payment_method' => 'manual_bank_transfer']));
    $order = Order::query()->withoutGlobalScopes()->sole();

    $this->get("/don-hang/{$order->public_id}")->assertOk()->assertSee('0123456789')->assertSee($order->number)->assertDontSee('data-payment-qr', false)
        ->assertSee(__('theme::order.payment_deadline', ['time' => StoreClock::format(DB::table('payments')->where('order_id', $order->id)->value('expires_at'))]));

    $this->flushSession();
    $this->get("/don-hang/{$order->public_id}")->assertNotFound();
});

it('chuyển khoản có chọn ngân hàng: trang đơn có ảnh QR và link lưu ảnh; đã nhận tiền thì không còn QR', function () {
    config(['vani.bank-transfer.bank_code' => 'VCB', 'vani.bank-transfer.account' => ['bank' => '', 'account_number' => '0123456789', 'account_name' => 'CONG TY VANI']]);
    $this->post('/gio-hang', ['variant_id' => $this->s->id]);
    $this->post('/thanh-toan', ($this->checkout)(['payment_method' => 'manual_bank_transfer']));
    $order = Order::query()->withoutGlobalScopes()->sole();

    $this->get("/don-hang/{$order->public_id}")->assertOk()
        ->assertSee('data-payment-qr', false)->assertSee('src="data:image/png;base64,', false)
        ->assertSee("download=\"qr-{$order->number}.png\"", false)->assertSee('Vietcombank');

    DB::table('payments')->where('order_id', $order->id)->update(['status' => 'paid']);
    $this->get("/don-hang/{$order->public_id}")->assertOk()->assertDontSee('data-payment-qr', false);
});

it('không chọn size → lỗi form ở PDP; biến thể hết hàng không thêm được', function () {
    $this->from("/san-pham/{$this->product->slug}")->post('/gio-hang', [])->assertRedirect("/san-pham/{$this->product->slug}")->assertSessionHasErrors('variant_id');
    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 999])->assertSessionHasErrors('business');
});

it('cổng online: checkout chuyển khách sang trang của cổng; trang đơn có nút thanh toán lại tới khi cổng báo đã trả', function () {
    app(Extensions::class)->tag([FakeOnlineGateway::class], GatewayRegistry::TAG);
    $this->post('/gio-hang', ['variant_id' => $this->s->id]);
    $response = $this->post('/thanh-toan', ($this->checkout)(['payment_method' => 'fake_online']));
    $order = Order::query()->withoutGlobalScopes()->sole();
    $paymentId = (string) DB::table('payments')->where('order_id', $order->id)->value('public_id');
    $response->assertRedirect("https://pay.example/checkout/{$paymentId}");

    $this->get("/don-hang/{$order->public_id}")->assertOk()->assertSee('Thanh toán ngay');
    $this->postJson('/api/payments/fake_online/callback', FakeOnlineGateway::callbackPayload($paymentId, 'TXN-1', 'paid', 330_000))->assertOk();
    $this->get("/don-hang/{$order->public_id}")->assertOk()->assertSee('Đã nhận thanh toán')->assertDontSee('Thanh toán ngay');
});

it('thanh toán lại trên Blade truyền gateway từ RetryPaymentRequest sang Payments::retry như Storefront API', function () {
    config(['vani.bank-transfer.account' => ['bank' => 'Vietcombank', 'account_number' => '0123456789', 'account_name' => 'CONG TY VANI']]);
    $this->post('/gio-hang', ['variant_id' => $this->s->id]);
    $this->post('/thanh-toan', ($this->checkout)(['payment_method' => 'manual_bank_transfer']));
    $order = Order::query()->withoutGlobalScopes()->sole();

    $this->from("/don-hang/{$order->public_id}")
        ->post(route('storefront.order.pay', $order->public_id), ['gateway' => 'khong_ton_tai'])
        ->assertRedirect("/don-hang/{$order->public_id}")
        ->assertSessionHasErrors('business');
});

describe('theme', function () {
    beforeEach(function () {
        $this->themes = storage_path('framework/testing/themes-'.uniqid());
        File::ensureDirectoryExists($this->themes.'/shop/views/pages');
        File::link(base_path('custom/theme/vani-base'), $this->themes.'/vani-base');
        File::put($this->themes.'/shop/theme.json', json_encode(['label' => 'Shop', 'parent' => 'vani-base', 'tokens' => ['color-primary' => '#0f766e']]));
        File::put($this->themes.'/shop/views/pages/brands.blade.php', "@extends('theme::layouts.app')\n@section('content')<h1>Trang thương hiệu của theme con</h1>@endsection");
        config(['vanishop.storefront.themes_path' => $this->themes]);
        app()->forgetInstance(Themes::class);
    });

    afterEach(fn () => File::deleteDirectory($this->themes));

    it('theme con override vài view, view còn lại theo vani-base; theme cấu hình sai → vani-base', function () {
        T::seed(fn () => app(Settings::class)->set('core', 'theme', 'shop'));

        $this->get('/thuong-hieu')->assertOk()->assertSee('Trang thương hiệu của theme con')->assertSee('--vani-color-primary:#0f766e', false);
        $this->get("/san-pham/{$this->product->slug}")->assertOk()->assertSee('Thêm vào giỏ');

        T::seed(fn () => app(Settings::class)->set('core', 'theme', 'khong-co'));
        $this->get('/thuong-hieu')->assertOk()->assertDontSee('Trang thương hiệu của theme con');
    });

    it('ADR-049: chuỗi dịch theme:: theo theme đang hoạt động, tính lại khi đổi theme giữa các request', function () {
        File::ensureDirectoryExists($this->themes.'/shop/lang/vi');
        File::put($this->themes.'/shop/lang/vi/common.php', "<?php return ['greeting' => 'Chào từ theme con'];");
        File::put($this->themes.'/shop/views/pages/brands.blade.php', "@extends('theme::layouts.app')\n@section('content')<h1>{{ __('theme::common.greeting') }}</h1>@endsection");
        T::seed(fn () => app(Settings::class)->set('core', 'theme', 'shop'));

        $this->get('/thuong-hieu')->assertOk()->assertSee('Chào từ theme con');

        T::seed(fn () => app(Settings::class)->set('core', 'theme', 'vani-base'));
        expect(app(Themes::class)->active()->name)->toBe('vani-base');
        $this->get('/thuong-hieu')->assertOk();
        expect(__('theme::common.greeting'))->toBe('theme::common.greeting');
    });

    it('token giao diện cấu hình trong Admin ghi đè theme; giá trị không an toàn bị bỏ', function () {
        T::seed(fn () => app(Settings::class)->set('core', 'theme.tokens', json_encode(['color-accent' => '#be123c', 'radius' => '1rem;}</style><script>'])));

        $this->get('/thuong-hieu')->assertSee('--vani-color-accent:#be123c', false)->assertDontSee('<script>x', false)->assertDontSee('--vani-radius:1rem;}', false);
    });

    it('in nguyên dấu nháy trong token font và nạp đúng font theo cấu hình theme', function () {
        // withoutVite() của framework tắt cả `@fonts`; test này cần `@fonts` thật, chỉ tắt `@vite`.
        ViteFacade::clearResolvedInstance();
        $this->swap(Vite::class, new class extends Vite
        {
            public function __invoke($entrypoints, $buildDirectory = null)
            {
                return new HtmlString('');
            }
        });

        $this->get('/thuong-hieu')->assertOk()
            ->assertSee("--vani-font-sans:'Anivele', ui-sans-serif", false)
            ->assertSee('anivele-400-normal', false)
            ->assertDontSee('playfair-display-400-normal', false);

        T::seed(fn () => app(Settings::class)->set('core', 'theme.tokens', json_encode([
            'font-sans' => '"Be Vietnam Pro", sans-serif',
            'font-serif' => 'Georgia, serif',
        ])));
        $this->get('/thuong-hieu')->assertOk()
            ->assertSee('--vani-font-sans:"Be Vietnam Pro", sans-serif', false)
            ->assertSee('--vani-font-serif:Georgia, serif', false)
            ->assertDontSee('anivele-400-normal', false)
            ->assertDontSee('playfair-display-400-normal', false);
    });
});

describe('slot storefront', function () {
    it('chỉ nối thêm theo priority; listener lỗi hoặc trả chuỗi thô bị bỏ; plugin tắt thì không hiện', function () {
        $hooks = app(HookManager::class);
        File::ensureDirectoryExists($views = storage_path('framework/testing/slot-views'));
        File::put("{$views}/installment.blade.php", '<p>Trả góp 0% cho {{ $name }}</p>');
        view()->addNamespace('fixture-slot', $views);

        $hooks->onSlot('vani.storefront.pdp.after_price', fn (array $product) => new SlotView('fixture-slot::installment', ['name' => $product['name']]), 20);
        $hooks->onSlot('vani.storefront.pdp.after_price', fn () => new HtmlString('<p>Điểm thưởng dự kiến</p>'), 10);
        $hooks->onSlot('vani.storefront.pdp.after_price', fn () => throw new RuntimeException('plugin hỏng'));
        $hooks->onSlot('vani.storefront.pdp.after_price', fn () => '<script>alert(1)</script>');
        $hooks->onSlot('vani.storefront.pdp.after_price', fn () => new HtmlString('<p>Của plugin đã tắt</p>'), 10, 'vani.not-enabled');

        $html = $this->get("/san-pham/{$this->product->slug}")->assertOk()->getContent();

        expect($html)->toContain('Trả góp 0% cho Đầm lụa')->toContain('Điểm thưởng dự kiến')
            ->not->toContain('alert(1)')->not->toContain('Của plugin đã tắt')
            ->and(strpos($html, 'Điểm thưởng dự kiến'))->toBeLessThan(strpos($html, 'Trả góp 0%'));

        File::deleteDirectory($views);
    });
});

it('slot header/footer/checkout mới hiện ở đúng trang', function () {
    $hooks = app(HookManager::class);
    $hooks->onSlot('vani.storefront.header.actions', fn () => new HtmlString('<a href="/p/wishlist">Yêu thích</a>'));
    $hooks->onSlot('vani.storefront.header.nav', fn () => new HtmlString('<a href="/new">Mới</a>'));
    $hooks->onSlot('vani.storefront.footer.columns', fn () => new HtmlString('<p>Đăng ký nhận tin</p>'));
    $hooks->onSlot('vani.storefront.checkout.address_after', fn () => new HtmlString('<input name="extra[vani.gift][message]">'));
    $hooks->onSlot('vani.storefront.footer.before_bottom', fn () => new HtmlString('<p>PLUGIN-FOOTER-BOTTOM</p>'));
    $hooks->onSlot('vani.storefront.layout.footer.after', fn () => new HtmlString('<p>PLUGIN-FOOTER-AFTER</p>'));

    $this->get('/')
        ->assertSee('Yêu thích')
        ->assertSee('data-slot="vani.storefront.header.nav"', false)
        ->assertSee('Mới')
        ->assertSee('Đăng ký nhận tin');
    $this->post('/gio-hang', ['variant_id' => $this->s->id]);
    $this->get('/thanh-toan')->assertSee('name="extra[vani.gift][message]"', false)
        ->assertDontSee('PLUGIN-FOOTER-BOTTOM')->assertDontSee('PLUGIN-FOOTER-AFTER');
});

it('theme slots mở rộng layout, trang chủ, trang thương hiệu và danh sách sản phẩm', function () {
    skipOnMysqlSearch();
    $hooks = app(HookManager::class);
    $hooks->onSlot('vani.storefront.layout.head', fn () => new HtmlString('<meta name="plugin-verification" content="verified">'));
    $hooks->onSlot('vani.storefront.layout.header.before', fn () => new HtmlString('<p>PLUGIN-HEADER-BEFORE</p>'));
    $hooks->onSlot('vani.storefront.layout.header.after', fn () => new HtmlString('<p>PLUGIN-HEADER-AFTER</p>'));
    $hooks->onSlot('vani.storefront.layout.main.before', fn () => new HtmlString('<p>PLUGIN-MAIN-BEFORE</p>'));
    $hooks->onSlot('vani.storefront.layout.main.after', fn () => new HtmlString('<p>PLUGIN-MAIN-AFTER</p>'));
    $hooks->onSlot('vani.storefront.footer.before_bottom', fn () => new HtmlString('<p>PLUGIN-FOOTER-BOTTOM</p>'));
    $hooks->onSlot('vani.storefront.layout.footer.after', fn () => new HtmlString('<p>PLUGIN-FOOTER-AFTER</p>'));
    $hooks->onSlot('vani.storefront.home.before_blocks', fn () => new HtmlString('<p>PLUGIN-HOME-BEFORE</p>'));
    $hooks->onSlot('vani.storefront.home.after_blocks', fn () => new HtmlString('<p>PLUGIN-HOME-AFTER</p>'));
    $hooks->onSlot('vani.storefront.brands.after_list', fn (array $groups) => new HtmlString('<p>BRAND-GROUPS:'.count($groups).'</p>'));
    $hooks->onSlot('vani.storefront.plp.card.actions', fn (array $product) => new HtmlString('<button>WISHLIST:'.$product['slug'].'</button>'));
    $hooks->onSlot('vani.storefront.plp.after_listing', fn (array $context, array $listing) => new HtmlString('<p>LISTING-END:'.$context['type'].':'.$listing['total'].'</p>'));

    $home = $this->get('/')->assertOk()->getContent();
    $head = substr($home, 0, strpos($home, '</head>'));

    expect($head)->toContain('<meta name="plugin-verification" content="verified">')
        ->not->toContain('data-slot="vani.storefront.layout.head"')
        ->and(strpos($home, 'PLUGIN-HEADER-BEFORE'))->toBeLessThan(strpos($home, '<header'))
        ->and(strpos($home, 'PLUGIN-HEADER-AFTER'))->toBeGreaterThan(strpos($home, '</header>'))
        ->and(strpos($home, 'PLUGIN-MAIN-BEFORE'))->toBeLessThan(strpos($home, 'PLUGIN-HOME-BEFORE'))
        ->and(strpos($home, 'PLUGIN-HOME-AFTER'))->toBeLessThan(strpos($home, 'PLUGIN-MAIN-AFTER'))
        ->and(strpos($home, 'PLUGIN-FOOTER-BOTTOM'))->toBeGreaterThan(strpos($home, '<footer'))
        ->and(strpos($home, 'PLUGIN-FOOTER-BOTTOM'))->toBeLessThan(strpos($home, '</footer>'))
        ->and(strpos($home, 'PLUGIN-FOOTER-AFTER'))->toBeGreaterThan(strpos($home, '</footer>'));

    $this->get('/thuong-hieu')->assertSee('BRAND-GROUPS:', false);
    $listing = $this->get('/tim-kiem?q=dam')->assertSee('WISHLIST:'.$this->product->slug, false)
        ->assertSee('LISTING-END:search:', false)->getContent();
    $card = substr($listing, strpos($listing, '<article'), strpos($listing, '</article>') - strpos($listing, '<article'));

    expect(strpos($card, 'WISHLIST:'.$this->product->slug))->toBeGreaterThan(strpos($card, '</a>'));
});

it('trang tất cả thương hiệu: phần đầu mặc định, slot đầu trang thay phần đầu, sản phẩm gợi ý sau danh sách', function () {
    skipOnMysqlSearch();
    $this->get('/thuong-hieu')->assertOk()
        ->assertSeeInOrder(['data-page-header', '<h1 id="brands-title"', __('theme::catalog.brands_intro'), 'id="brand-list"', $this->urbanx->name, 'data-suggested-products', 'data-vani-product="'.$this->product->slug.'"'], false);

    app(HookManager::class)->onSlot('vani.storefront.brands.header', fn (array $groups) => new HtmlString('<p>BANNER-TH:'.count($groups).'</p>'));
    $this->get('/thuong-hieu')->assertOk()->assertSee('BANNER-TH:', false)->assertDontSee('data-page-header', false);
});

it('thẻ sản phẩm hiển thị số màu, nhãn hết hàng và nhãn plugin theo độ ưu tiên của hook', function () {
    skipOnMysqlSearch();
    $product = T::product($this->urbanx->id, ['name' => 'Áo khoác thử nhãn', 'slug' => 'ao-khoac-thu-nhan']);
    $color = T::seed(fn () => OptionValue::factory()->color()->create());
    T::optionValues($product, $color);

    $hooks = app(HookManager::class);
    $hooks->onSlot('vani.storefront.plp.card_badges', fn () => new HtmlString(Blade::render(
        '<x-vani::product-card-label :text="$text" :accent-color="$color" />',
        ['text' => 'Chỉ bán <online>', 'color' => '#a02245'],
    )), 20);
    $hooks->onSlot('vani.storefront.plp.card_badges', fn () => new HtmlString('<span>Nhãn ưu tiên</span>'), 10);

    $this->get('/tim-kiem?q=ao+khoac+thu+nhan')->assertOk()
        ->assertSeeInOrder([
            'data-vani-stock-label="out-of-stock"',
            'Hết hàng',
            'data-slot="vani.storefront.plp.card_badges"',
            'Nhãn ưu tiên',
            'Chỉ bán &lt;online&gt;',
            'class="vani-product-card-link"',
            '1 màu',
        ], false)
        ->assertSee('style="background-color: #a02245"', false)
        ->assertDontSee('Chỉ bán <online>', false);
});

it('trang sản phẩm hết hàng có badge trong cột thông tin trước giá', function () {
    $product = T::product($this->urbanx->id, ['name' => 'Áo khoác hết hàng']);

    $this->get(route('storefront.product', $product->slug))->assertOk()
        ->assertSeeInOrder(['data-vani-product-details', 'data-vani-stock-label="out-of-stock"', 'Hết hàng', 'data-product-price'], false);
});

it('trang sản phẩm: trường plugin nằm ngay dưới bộ chọn, trước nút mua; thông tin chi tiết sau khối mua và thu gọn sẵn', function () {
    app(HookManager::class)->onSlot('vani.storefront.pdp.add_to_cart_fields', fn () => new HtmlString('<p>PDP-FIELDS</p>'));
    app(HookManager::class)->onSlot('vani.storefront.pdp.after_details', fn () => new HtmlString('<p>PDP-AFTER-DETAILS</p>'));
    $this->product->syncTranslations(['vi' => ['name' => 'Đầm lụa', 'description' => '<p>Mô tả chi tiết</p>']]);

    $html = $this->get(route('storefront.product', $this->product->slug))->assertOk()
        ->assertSeeInOrder(['data-product-gallery', 'data-vani-product-details', 'data-variant-picker', 'PDP-FIELDS', 'id="quantity"', 'data-pdp-purchase', 'data-vani-product-info', 'Mô tả chi tiết', 'PDP-AFTER-DETAILS'], false)
        ->getContent();
    $info = substr($html, (int) strpos($html, 'data-vani-product-info'));

    expect($info)->toContain('<details')->not->toContain('<details open');
});

it('theme slots xuất hiện đúng vị trí trên PDP, danh sách rỗng, danh sách thương hiệu và giỏ rỗng', function () {
    $hooks = app(HookManager::class);
    $hooks->onSlot('vani.storefront.brands.before_list', fn (array $groups) => new HtmlString('<p>BRANDS-BEFORE:'.count($groups).'</p>'));
    $hooks->onSlot('vani.storefront.plp.empty', fn (array $context, array $listing) => new HtmlString('<p>PLP-EMPTY:'.$context['type'].':'.$listing['total'].'</p>'));
    $hooks->onSlot('vani.storefront.cart.empty', fn () => new HtmlString('<p>CART-EMPTY-RECOMMENDATIONS</p>'));
    $hooks->onSlot('vani.storefront.pdp.before_gallery', fn (array $product) => new HtmlString('<p>PDP-BEFORE-GALLERY:'.$product['slug'].'</p>'));
    $hooks->onSlot('vani.storefront.pdp.before_add_to_cart', fn (array $product) => new HtmlString('<p>PDP-BEFORE-PURCHASE:'.$product['slug'].'</p>'));
    $hooks->onSlot('vani.storefront.pdp.after_videos', fn (array $product) => new HtmlString('<p>PDP-AFTER-VIDEOS:'.$product['slug'].'</p>'));
    $hooks->onSlot('vani.storefront.pdp.after_related_products', fn (array $product) => new HtmlString('<p>PDP-AFTER-RELATED:'.$product['slug'].'</p>'));

    $brands = $this->get('/thuong-hieu')->assertSee('BRANDS-BEFORE:')->getContent();
    $listing = $this->get('/tim-kiem?q=no-such-vani-product')->assertSee('PLP-EMPTY:search:0', false)->getContent();
    $cart = $this->get('/gio-hang')->assertSee('CART-EMPTY-RECOMMENDATIONS', false)->getContent();
    $product = $this->get("/san-pham/{$this->product->slug}")
        ->assertSee('PDP-BEFORE-GALLERY:'.$this->product->slug, false)
        ->assertSee('PDP-BEFORE-PURCHASE:'.$this->product->slug, false)
        ->assertSee('PDP-AFTER-VIDEOS:'.$this->product->slug, false)
        ->assertSee('PDP-AFTER-RELATED:'.$this->product->slug, false)
        ->getContent();

    expect(strpos($brands, 'BRANDS-BEFORE:'))->toBeLessThan(strpos($brands, 'data-brand-letters'))
        ->and($listing)->toContain('Không có sản phẩm phù hợp.')
        ->and($cart)->toContain('Giỏ hàng trống.')
        ->and(strpos($product, 'PDP-BEFORE-GALLERY'))->toBeLessThan(strpos($product, 'data-product-gallery'))
        ->and(strpos($product, 'PDP-BEFORE-PURCHASE'))->toBeLessThan(strpos($product, 'data-variant-form'))
        ->and(strpos($product, 'PDP-AFTER-VIDEOS'))->toBeLessThan(strpos($product, 'PDP-AFTER-RELATED'));
});

it('order.before_summary nhận đơn và xuất hiện trước tóm tắt ở trang cảm ơn', function () {
    app(HookManager::class)->onSlot(
        'vani.storefront.order.before_summary',
        fn (array $order) => new HtmlString('<p>ORDER-BEFORE-SUMMARY:'.$order['number'].'</p>'),
    );
    $this->post('/gio-hang', ['variant_id' => $this->s->id]);
    $this->post('/thanh-toan', ($this->checkout)())->assertRedirect();
    $order = Order::query()->withoutGlobalScopes()->sole();

    $html = $this->get("/don-hang/{$order->public_id}")
        ->assertSee('ORDER-BEFORE-SUMMARY:'.$order->number, false)
        ->getContent();

    expect(strpos($html, 'ORDER-BEFORE-SUMMARY'))->toBeLessThan(strpos($html, '330.000 ₫'));
});

it('giỏ và checkout cho phép plugin chèn nội dung quanh các tóm tắt', function () {
    $hooks = app(HookManager::class);
    $hooks->onSlot('vani.storefront.cart.before_lines', fn (array $cart) => new HtmlString('<p>CART-LINES:'.count($cart['lines']).'</p>'));
    $hooks->onSlot('vani.storefront.cart.after_summary', fn () => new HtmlString('<p>CART-SUMMARY-END</p>'));
    $hooks->onSlot('vani.storefront.checkout.order_summary', fn (array $quote) => new HtmlString('<p>CHECKOUT-LINES:'.count($quote['lines']).'</p>'));
    $hooks->onSlot('vani.storefront.checkout.after_summary', fn (array $quote) => new HtmlString('<p>CHECKOUT-SUMMARY:'.$quote['total']['amount'].'</p>'));

    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);
    $this->get('/gio-hang')->assertSee('CART-LINES:1')->assertSee('CART-SUMMARY-END');
    $this->get('/thanh-toan')->assertSee('CHECKOUT-LINES:1')->assertSee('CHECKOUT-SUMMARY:330000');
});

it('robots.txt chặn trang riêng tư, không lộ đường dẫn Admin; sitemap gồm danh mục, thương hiệu, sản phẩm đang hiển thị', function () {
    $robots = $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->getContent();
    expect($robots)->toContain('Disallow: /tai-khoan')->toContain('Sitemap: '.url('/sitemap.xml'))->not->toContain('/admin');

    T::product($this->urbanx->id, ['name' => 'Nháp', 'slug' => 'ban-nhap', 'status' => 'draft']);
    $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
    expect($xml)->toContain(route('storefront.product', $this->product->slug))
        ->toContain(route('storefront.brand', 'urbanx'))
        ->not->toContain('ban-nhap')
        ->and(simplexml_load_string($xml))->not->toBeFalse();
});

it('sitemap quá 1 giờ: lượt đó vẫn trả bản cũ (không dựng lại đồng loạt), dựng lại sau khi trả response', function () {
    $this->get('/sitemap.xml')->assertOk();
    T::product($this->urbanx->id, ['name' => 'Áo mới', 'slug' => 'ao-moi-ve']);

    $this->travel(61)->minutes();
    $this->get('/sitemap.xml')->assertOk()->assertDontSee('ao-moi-ve');

    $this->get('/sitemap.xml')->assertOk()->assertSee('ao-moi-ve');
});

it('PDP có ảnh đầu ưu tiên và ảnh sau tải lười, PhotoSwipe mở ảnh gốc theo SKU', function () {
    Storage::fake('public');
    $productColor = $this->s; // ảnh theo SKU (ADR-045)
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(VariantImages::class)->addFiles($this->product, $productColor, [
        UploadedFile::fake()->image('truoc.jpg', 2400, 2000),
        UploadedFile::fake()->image('sau.jpg', 310, 410),
    ]));
    $media = $productColor->gallery()->with('media')->get()->pluck('media');
    T::seed(fn () => $this->product->commonImages()->create(['media_id' => $media[0]->id, 'role' => 'gallery', 'position' => 0]));
    $urls = $media->map(fn (mixed $image) => $image->url(800, 'product'))->all();
    $original = $media[0]->url();
    expect($original)->not->toBe($urls[0]);

    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        $response = $this->get("/san-pham/{$this->product->slug}?sku={$productColor->sku}");
        $mediaQueries = collect(DB::getQueryLog())->filter(fn (array $entry): bool => preg_match('/\bfrom\s+[\x60"]?media[\x60"]?(?=\s|$)/i', $entry['query']) === 1);
    } finally {
        DB::disableQueryLog();
    }
    expect($mediaQueries)->toHaveCount(1);

    $html = $response->assertOk()
        ->assertSee('data-gallery-main src="'.e($urls[0]).'"', false)
        ->getContent();
    $document = new DOMDocument;
    @$document->loadHTML($html);
    $dom = new DOMXPath($document);
    $zoom = $dom->query('//a[img[@data-gallery-main]]')->item(0);

    expect($dom->query('//*[@data-gallery-thumb]')->length)->toBe(2)
        ->and($dom->query('//*[@data-gallery-slide]')->length)->toBe(2)
        ->and($zoom->getAttribute('href'))->toBe($original)
        ->and($zoom->getAttribute('data-pswp-width'))->toBe('2400')
        ->and($zoom->getAttribute('data-pswp-height'))->toBe('2000')
        ->and($html)->not->toContain('data-images=')
        ->and($html)->toContain('"images":[0,1]')
        ->toContain('data-gallery-image src="'.e($urls[1]).'"')
        // Chỉ ảnh đầu ưu tiên cao; HTML render sẵn dải cuộn và liên kết mở ảnh lớn.
        ->and(substr_count($html, 'fetchpriority="high"'))->toBe(1);
});

it('slot đầu trang và đầu danh sách (0.3.43): body_start trước header, before_listing nhận ngữ cảnh danh mục/thương hiệu/tìm kiếm', function () {
    skipOnMysqlSearch();
    $hooks = app(HookManager::class);
    $hooks->onSlot('vani.storefront.layout.body_start', fn () => new HtmlString('<div>THÔNG-BÁO</div>'));
    $hooks->onSlot('vani.storefront.plp.before_listing', fn (array $context, array $listing) => new HtmlString('<p>NGỮ-CẢNH:'.$context['type'].':'.($context['category']['slug'] ?? $context['brand']['slug'] ?? '-').':'.$listing['total'].'</p>'));

    $home = $this->get('/')->assertOk()->getContent();
    expect(strpos($home, 'THÔNG-BÁO'))->toBeLessThan(strpos($home, '<header'));

    $category = T::seed(fn () => Category::factory()->create(['slug' => 'dam-test']));
    $this->get('/danh-muc/dam-test')->assertOk()->assertSee('NGỮ-CẢNH:category:dam-test:0', false);
    $this->get("/thuong-hieu/{$this->urbanx->slug}")->assertOk()->assertSee("NGỮ-CẢNH:brand:{$this->urbanx->slug}:1", false);
    $this->get('/tim-kiem?q=thun')->assertOk()->assertSee('NGỮ-CẢNH:search:-:1', false);
});

it('thay đổi giỏ → trang kế tiếp có dữ liệu cho sự kiện vani:cart-updated, chỉ một lần (0.3.43)', function () {
    $change = function (): ?array {
        $html = $this->get('/gio-hang')->assertOk()->getContent();

        return preg_match('/<script type="application\/json" data-vani-cart-change>(.*?)<\/script>/s', $html, $m) === 1 ? json_decode($m[1], true) : null;
    };

    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 2]);
    expect($change())->toMatchArray(['action' => 'add', 'variant_id' => $this->s->id, 'quantity' => 2, 'unit_amount' => 300_000, 'currency' => 'VND'])
        ->and($change())->toBeNull(); // flash một lần

    $line = (int) collect(app(NativeCart::class)->current()->lines)->first()->id;
    $this->post("/gio-hang/{$line}", ['quantity' => 5]);
    expect($change())->toMatchArray(['action' => 'add', 'quantity' => 3]);
    $this->post("/gio-hang/{$line}", ['quantity' => 1]);
    expect($change())->toMatchArray(['action' => 'remove', 'quantity' => 4]);
    $this->post("/gio-hang/{$line}", ['quantity' => 1]);
    expect($change())->toBeNull(); // không đổi số lượng

    $this->post("/gio-hang/{$line}/xoa");
    expect($this->getJson('/_vani/phien')->json('cart_change'))->toMatchArray(['action' => 'remove', 'variant_id' => $this->s->id, 'quantity' => 1]);
});
