<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Ordering\Persistence\Models\Order;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Giỏ mini offcanvas + window.vani (0.3.93): cùng route web của native storefront, `Accept: application/json` trả trạng thái
| giỏ (cart, count, voucher, html của partial mini-cart, change). Form POST thường vẫn chuyển hướng.
*/

beforeEach(function () {
    ['s' => $this->s, 'm' => $this->m] = C::store();
});

it('thêm nhiều món một lần bằng items[]: thêm tất cả hoặc không món nào', function () {
    $this->postJson('/gio-hang', ['items' => [['variant_id' => $this->s->id], ['variant_id' => $this->m->id, 'quantity' => 2]]])->assertOk()
        ->assertJsonPath('count', 3)->assertJsonPath('message', 'Đã thêm 2 sản phẩm vào giỏ.')
        ->assertJsonPath('change.variant_id', $this->s->id)
        ->assertJsonCount(2, 'changes')
        ->assertJsonPath('changes.0.variant_id', $this->s->id)->assertJsonPath('changes.0.quantity', 1)
        ->assertJsonPath('changes.1.variant_id', $this->m->id)->assertJsonPath('changes.1.quantity', 2);
    $this->postJson('/gio-hang', ['items' => [['variant_id' => $this->s->id], ['variant_id' => 999_999]]])->assertUnprocessable();
    $this->getJson('/gio-hang')->assertJsonPath('count', 3);
    $this->postJson('/gio-hang', ['items' => [['quantity' => 1]]])->assertUnprocessable()->assertJsonValidationErrors('items.0.variant_id');
});

it('gửi form thêm nhiều món chuyển tiếp cả thay đổi giỏ qua phiên', function () {
    $this->post('/gio-hang', ['items' => [
        ['variant_id' => $this->s->id], ['variant_id' => $this->m->id], ['variant_id' => $this->s->id, 'quantity' => 2],
    ]])->assertRedirect('/gio-hang');

    $this->getJson('/_vani/phien')->assertJsonCount(2, 'cart_changes')
        ->assertJsonPath('cart_change.variant_id', $this->s->id)
        ->assertJsonPath('cart_changes.0.variant_id', $this->s->id)->assertJsonPath('cart_changes.0.quantity', 3)
        ->assertJsonPath('cart_changes.1.variant_id', $this->m->id)->assertJsonPath('cart_changes.1.quantity', 1);
});

it('thêm / sửa số lượng / xoá dòng bằng JSON: trả số món, HTML giỏ mini và thay đổi cho sự kiện vani:cart-updated', function () {
    $added = $this->postJson('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 2])->assertOk()
        ->assertJsonPath('count', 2)
        ->assertJsonPath('change.action', 'add')
        ->assertJsonPath('change.quantity', 2)
        ->assertJsonPath('message', 'Đã thêm vào giỏ hàng.')
        ->assertJsonPath('redirect', null)
        ->assertHeader('Cache-Control', 'no-store, private')
        ->json();
    $line = $added['cart']['lines'][0]['id'];
    expect($added['html'])->toContain('data-cart-quantity data-line="'.$line.'" data-quantity="3"')->toContain('600.000 ₫');

    $this->postJson("/gio-hang/{$line}", ['quantity' => 1])->assertOk()->assertJsonPath('count', 1)->assertJsonPath('change.action', 'remove')->assertJsonPath('change.quantity', 1);
    $this->getJson('/gio-hang')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('cart.lines.0.quantity', 1);

    $removed = $this->postJson("/gio-hang/{$line}/xoa")->assertOk()->assertJsonPath('count', 0)->json();
    expect($removed['html'])->toContain('Giỏ hàng trống.');

    $this->postJson('/gio-hang', [])->assertUnprocessable()->assertJsonValidationErrors(['variant_id' => __('storefront::messages.choose_variant')]);
    // Không gửi Accept JSON: form chuyển hướng.
    $this->post('/gio-hang', ['variant_id' => $this->s->id])->assertRedirect('/gio-hang');
});

it('Mua ngay bằng JSON trả đường dẫn checkout', function () {
    $this->postJson('/gio-hang', ['variant_id' => $this->s->id, 'buy_now' => 1])->assertOk()->assertJsonPath('redirect', url('/thanh-toan'));
});

it('mã giảm giá ở giỏ: mã sai báo lý do; mã đúng hiện mức giảm, lưu trên giỏ (cùng mô hình với API), checkout điền sẵn; đặt hàng xong thì đơn có mã', function () {
    C::promotion(['name' => 'Giảm 10%'], ['GIAM10' => null]);
    $this->postJson('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 2])->assertOk();

    $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'KHONGCO'])->assertUnprocessable()->assertJsonValidationErrors(['code' => 'Mã KHONGCO không tồn tại.']);
    expect(DB::table('carts')->value('voucher_codes'))->toBeNull();

    $applied = $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'GIAM10'])->assertOk()
        ->assertJsonPath('cart.voucher_codes', ['GIAM10'])
        ->assertJsonPath('voucher.code', 'GIAM10')
        ->assertJsonPath('voucher.discount.amount', 60_000)
        ->assertJsonPath('voucher.total.amount', 540_000)
        ->assertJsonPath('voucher.rejection', null)
        ->assertJsonPath('message', 'Đã áp dụng mã GIAM10.')
        ->json();
    // Giỏ mini vani-base không có ô/popup mã giảm giá (chỉ trang giỏ và checkout), vẫn hiện mức giảm và tổng tạm tính.
    expect($applied['html'])->not->toContain('data-voucher-trigger')->not->toContain('voucher-dialog-mini_cart')->not->toContain('data-cart-voucher-form')
        ->toContain('−60.000 ₫')->toContain('540.000 ₫')->toContain('Mã giảm giá dùng ở trang giỏ hàng và bước thanh toán.');

    $this->get('/gio-hang')->assertOk()->assertSee('data-voucher-chip="GIAM10"', false)->assertSee('data-vani-modal-open="voucher-dialog-cart"', false)->assertSee('540.000 ₫');
    $this->get('/thanh-toan')->assertOk()->assertSee('value="GIAM10"', false);

    $this->postJson('/gio-hang/ma-giam-gia', ['code' => ''])->assertOk()->assertJsonPath('voucher', null);
    $this->get('/thanh-toan')->assertOk()->assertDontSee('value="GIAM10"', false);

    // Form POST thường (không Accept JSON) ở trang giỏ.
    $this->post('/gio-hang/ma-giam-gia', ['code' => 'GIAM10'])->assertRedirect('/gio-hang')->assertSessionHas('status', 'Đã áp dụng mã GIAM10.');
    $this->post('/thanh-toan', [
        'contact' => ['full_name' => 'Nguyễn Thị Lan', 'phone' => '0912345678', 'email' => 'lan@example.com'],
        'shipping_address' => ['province_code' => '29', 'ward_code' => '70101065', 'street_line' => '12 Lê Lợi'],
        'shipping_method' => 'standard', 'payment_method' => 'cod', 'voucher_code' => 'GIAM10',
        'expected_total' => 570_000, 'idempotency_key' => 'json-cart-voucher-01',
    ])->assertSessionHasNoErrors();
    $order = Order::query()->withoutGlobalScopes()->sole();
    expect((int) $order->total_amount)->toBe(570_000)->and((int) $order->discount_amount)->toBe(60_000);
});

it('đăng nhập email + mật khẩu bằng JSON: trả đường dẫn quay lại và token CSRF mới', function () {
    $email = H::account()->email;

    // Lỗi nghiệp vụ trong request web JSON: mã trạng thái + câu báo lỗi, không phải trang lỗi 500.
    $this->postJson('/tai-khoan/dang-nhap', ['email' => $email, 'password' => 'sai-mat-khau'])->assertUnauthorized()
        ->assertJsonPath('errors.business.0', 'Email hoặc mật khẩu không đúng.');
    $result = $this->postJson('/tai-khoan/dang-nhap', ['email' => $email, 'password' => H::PASSWORD])->assertOk()
        ->assertJsonPath('signed_in', true)->assertJsonPath('redirect', url('/tai-khoan'))->json();
    expect($result['csrf_token'])->toBeString()->not->toBe('');

    $this->postJson('/tai-khoan/dang-xuat')->assertOk()->assertJsonPath('signed_in', false);
});

it('layout: biểu tượng giỏ mở offcanvas, khung dialog, URL cho window.vani theo ngôn ngữ; danh sách có vùng thay được', function () {
    $html = $this->get('/tim-kiem')->assertOk()->getContent();

    expect($html)->toContain('data-vani-cart-open aria-haspopup="dialog"')
        ->toContain('data-lucide="shopping-bag"')
        ->toContain('aria-label="Giỏ hàng"')
        ->toContain('<dialog id="vani-cart-drawer" class="vani-drawer vani-offcanvas"')
        ->toContain('data-vani-offcanvas-cart')
        ->toContain('data-vani-listing')
        ->and(preg_match('#<script type="application/json" data-vani-urls>(.*?)</script>#s', $html, $match))->toBe(1);
    $urls = json_decode($match[1], true);
    expect($urls['cart_line'])->toBe(url('/gio-hang/987654321'))
        ->and($urls['cart_voucher'])->toBe(url('/gio-hang/ma-giam-gia'))
        ->and($urls['login_authenticate'])->toBe(url('/tai-khoan/dang-nhap'));

    $english = json_decode(preg_match('#data-vani-urls>(.*?)</script>#s', $this->get('/en/search')->getContent(), $en) ? $en[1] : '{}', true);
    expect($english['cart_voucher'] ?? null)->toBe(url('/en/cart/voucher'));
});

it('trang giỏ đầy đủ (0.3.94): vùng thay được; JSON kèm X-Vani-Cart-View: page trả page_html sau sửa số lượng / chọn dòng / mã giảm giá', function () {
    $line = $this->postJson('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 2])->assertOk()->assertJsonPath('page_html', null)->json('cart.lines.0.id');
    $this->postJson('/gio-hang', ['variant_id' => $this->m->id])->assertOk();

    $this->get('/gio-hang')->assertOk()
        ->assertSee('<div data-vani-cart-page aria-live="polite">', false)
        ->assertSee('data-autosubmit="data-autosubmit" data-line="'.$line.'"', false)
        ->assertSee('data-cart-remove-form data-line="'.$line.'"', false)
        ->assertDontSee('data-no-js', false);

    $page = ['X-Vani-Cart-View' => 'page'];
    $updated = $this->postJson("/gio-hang/{$line}", ['quantity' => 3], $page)->assertOk()->assertJsonPath('count', 4)->json('page_html');
    expect($updated)->toContain('id="qty-'.$line.'" name="quantity" type="number" min="0" max="20" value="3"')->toContain('data-vani-cart-error');

    // Bỏ chọn dòng thứ hai: tạm tính chỉ còn dòng đã chọn.
    $selected = $this->postJson('/gio-hang/chon', ['lines' => [$line]], $page)->assertOk()->assertJsonPath('cart.selected_count', 3)->json('page_html');
    expect($selected)->toContain('Tạm tính (3 sản phẩm đã chọn):')->toContain('900.000 ₫');

    C::promotion(['name' => 'Giảm 10%'], ['GIAM10' => null]);
    expect($this->postJson('/gio-hang/ma-giam-gia', ['code' => 'GIAM10'], $page)->assertOk()->json('page_html'))->toContain('data-voucher-chip="GIAM10"')->toContain('810.000 ₫');
});

it('bỏ chọn hết ở trang giỏ: nút Thanh toán (giỏ mini, trang giỏ) vẫn bấm được — chọn lại dòng mua được rồi sang checkout (0.3.95)', function () {
    $first = $this->postJson('/gio-hang', ['variant_id' => $this->s->id])->json('cart.lines.0.id');
    $second = collect($this->postJson('/gio-hang', ['variant_id' => $this->m->id])->json('cart.lines'))->firstWhere('variant_id', $this->m->id)['id'];

    $state = $this->postJson('/gio-hang/chon', ['lines' => []], ['X-Vani-Cart-View' => 'page'])->assertOk()
        ->assertJsonPath('cart.checkout_ready', false)
        ->json();
    expect($state['cart']['payable_line_ids'])->toEqualCanonicalizing([$first, $second]);
    foreach ([$state['html'], $state['page_html']] as $html) {
        expect($html)->toContain('data-cart-checkout-form')->toContain('name="checkout" value="1"')
            ->toContain('name="lines[]" value="'.$first.'"')->not->toContain('aria-disabled="true">Thanh toán');
    }

    $this->post('/gio-hang/chon', ['lines' => [$first, $second], 'checkout' => 1])->assertRedirect('/thanh-toan');
    $this->getJson('/gio-hang')->assertJsonPath('cart.checkout_ready', true)->assertJsonPath('cart.selected_count', 2);
    // Giỏ đã sẵn sàng: link thường, giữ lựa chọn của khách.
    $this->postJson('/gio-hang/chon', ['lines' => [$first]])->assertOk()->assertJsonPath('cart.checkout_ready', true);
    expect($this->getJson('/gio-hang')->json('html'))->toContain('href="'.url('/thanh-toan').'"')->not->toContain('data-cart-checkout-form');
});

it('mã giảm giá hết hợp lệ: giỏ tự bỏ (0.3.104); checkout giữ mã kèm lý do, đặt hàng bị chặn tới khi khách bỏ mã (0.5.194); mã gõ sai không gắn', function () {
    C::promotion(['name' => 'Giảm 10%'], ['GIAM10' => null]);
    $this->postJson('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 2])->assertOk();
    $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'GIAM10'])->assertOk();

    // Mã hết hiệu lực sau khi đã lưu ở giỏ → giỏ mini và checkout bỏ lặng lẽ, không báo lỗi.
    DB::table('vouchers')->where('code', 'GIAM10')->update(['status' => 'disabled']);
    $this->getJson('/gio-hang')->assertOk()->assertJsonPath('voucher', null);
    $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'GIAM10'])->assertUnprocessable();
    // Mã đã lưu trên giỏ rồi mới hết hiệu lực: checkout giữ mã, hiện lý do; đặt hàng bị từ chối; khách bấm "Bỏ mã".
    DB::table('carts')->update(['voucher_codes' => json_encode(['GIAM10'])]);
    $this->get('/thanh-toan')->assertOk()->assertSee('data-checkout-voucher="GIAM10"', false)->assertSee('Mã GIAM10 chưa được kích hoạt.');

    $form = [
        'contact' => ['full_name' => 'Nguyễn Thị Lan', 'phone' => '0912345678', 'email' => 'lan@example.com'],
        'shipping_address' => ['province_code' => '29', 'ward_code' => '70101065', 'street_line' => '12 Lê Lợi'],
        'shipping_method' => 'standard', 'payment_method' => 'cod', 'expected_total' => 630_000, 'idempotency_key' => 'voucher-dropped-01',
    ];
    $this->post('/thanh-toan', $form)->assertSessionHasErrors(['voucher_code' => 'Mã GIAM10 chưa được kích hoạt.']);
    expect(Order::query()->withoutGlobalScopes()->count())->toBe(0);
    $this->post('/thanh-toan', [...$form, 'voucher_remove' => 'GIAM10'])->assertRedirect('/thanh-toan');
    expect(DB::table('carts')->value('voucher_codes'))->toBeNull();

    // Khách tự gõ mã sai rồi "Áp dụng": nhắc nhẹ kèm lý do, ô để trống.
    $this->post('/thanh-toan', [...$form, 'voucher_code' => 'MM', 'action' => 'quote'])->assertRedirect('/thanh-toan');
    $this->get('/thanh-toan')->assertOk()->assertSee('data-voucher-notice', false)->assertSee('Mã MM không tồn tại. Đơn vẫn đặt được, không kèm mã.')
        ->assertDontSee('value="MM"', false);

    // Gõ mã sai rồi bấm Đặt hàng luôn: đơn vẫn đặt, không kèm mã.
    $this->post('/thanh-toan', [...$form, 'voucher_code' => 'MM'])->assertSessionHasNoErrors();
    $order = Order::query()->withoutGlobalScopes()->sole();
    expect((int) $order->total_amount)->toBe(630_000)->and((int) $order->discount_amount)->toBe(0);
});

it('popup mã giảm giá (0.5.196): dòng gọn mở popup; lỗi mã thì popup tự mở và hiện lỗi; ví mã qua slot voucher.picker', function () {
    View::share('errors', (new ViewErrorBag)->put('default', new MessageBag(['code' => 'Mã SAI không tồn tại.'])));
    $html = view('theme::partials.cart-voucher', ['voucher' => null, 'context' => 'cart'])->render();
    expect($html)->toContain('data-vani-modal-open="voucher-dialog-cart"')
        ->toContain('<dialog id="voucher-dialog-cart"')->toContain('data-vani-modal-autoopen')->toContain('Mã SAI không tồn tại.');

    View::share('errors', new ViewErrorBag);
    expect(view('theme::partials.cart-voucher', ['voucher' => null, 'context' => 'mini_cart'])->render())
        ->toContain('<dialog id="voucher-dialog-mini_cart"')->not->toContain('data-vani-modal-autoopen');
});
