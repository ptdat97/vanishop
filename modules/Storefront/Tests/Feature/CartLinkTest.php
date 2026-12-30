<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Link giỏ dựng sẵn: nhân viên chọn món và mã giảm giá, khách mở link xem rồi tự thêm vào giỏ (ADR-033 mục 6). Link không mang
| giá và không giữ hàng; mở link không đổi giỏ.
*/

beforeEach(function () {
    ['s' => $this->s, 'm' => $this->m, 'brand' => $this->brand] = C::store();
    $this->items = "{$this->s->id}:2,{$this->m->id}";
});

it('mở link chỉ hiện món với giá hiện tại, không tạo giỏ và không cho lập chỉ mục', function () {
    $this->get("/gio-hang/link?items={$this->items}&voucher=GIAM10")->assertOk()
        ->assertSee('Đầm lụa')->assertSee('800.000 ₫')->assertSee('GIAM10')
        ->assertSee('<meta name="robots" content="noindex">', false);

    expect(DB::table('carts')->count())->toBe(0);
});

it('khách bấm thêm: đủ món và mã vào giỏ; bấm lại không nhân đôi; món có sẵn trong giỏ giữ nguyên', function () {
    C::promotion([], ['GIAM10' => null]);
    $this->postJson('/gio-hang', ['variant_id' => $this->m->id, 'quantity' => 3])->assertOk();

    foreach ([1, 2] as $attempt) {
        $this->post('/gio-hang/link', ['items' => $this->items, 'voucher' => 'GIAM10'])->assertRedirect('/gio-hang')
            ->assertSessionHas('status')->assertSessionMissing('error');
    }

    $this->getJson('/gio-hang')->assertJsonPath('cart.voucher_codes', ['GIAM10'])->assertJsonPath('count', 5)
        ->assertJsonPath('cart.lines.0.quantity', 3)->assertJsonPath('cart.lines.1.quantity', 2);
});

it('món hết hàng bị bỏ qua kèm tên và lý do, món còn lại vẫn vào giỏ; mã sai báo lý do mà không chặn', function () {
    $this->post('/gio-hang/link', ['items' => "{$this->s->id}:11,{$this->m->id}:1,999999:1", 'voucher' => 'KHONGCO'])
        ->assertRedirect('/gio-hang')->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'Đầm lụa') && str_contains($message, 'Không đủ hàng') && str_contains($message, 'hiện không bán') && str_contains($message, 'KHONGCO'));

    $this->getJson('/gio-hang')->assertJsonPath('count', 1)->assertJsonPath('cart.lines.0.variant_id', $this->m->id)->assertJsonPath('cart.voucher_codes', []);
});

it('không món nào còn bán: trang nói rõ và không có nút thêm', function () {
    $this->get('/gio-hang/link?items=999999:1')->assertOk()
        ->assertSee(__('theme::cart.link_none'))->assertDontSee(__('theme::cart.link_add'));
});

it('link hỏng hoặc quá nhiều món đưa về giỏ kèm câu báo', function (string $query) {
    $this->get("/gio-hang/link{$query}")->assertRedirect('/gio-hang')->assertSessionHas('error', __('storefront::messages.cart_link_invalid'));
})->with([
    'thiếu món' => [''],
    'bị cắt giữa chừng' => ['?items=12:'],
    'quá 10 món' => ['?items='.implode(',', range(1, 11))],
    'items là mảng' => ['?items[]=1'],
]);

it('Storefront API: xem rồi thêm vào giỏ, trả món bị bỏ qua; link hỏng → 422', function () {
    $this->getJson("/api/storefront/v1/cart-link?items={$this->s->id}:11,{$this->m->id}:2")->assertOk()
        ->assertJsonPath('data.items.0.issue', 'insufficient_stock')->assertJsonPath('data.items.1.issue', null)
        ->assertJsonPath('data.subtotal.amount', 400_000)->assertJsonPath('data.addable', true);

    $cart = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $this->postJson("/api/storefront/v1/carts/{$cart->json('data.id')}/link", ['items' => "{$this->s->id}:11,{$this->m->id}:2"], ['X-Vani-Cart-Token' => $cart->json('meta.token')])
        ->assertOk()->assertJsonPath('data.item_count', 2)
        ->assertJsonPath('meta.rejected_items.0.variant_id', $this->s->id)->assertJsonPath('meta.voucher_rejection', null);
    $this->postJson("/api/storefront/v1/carts/{$cart->json('data.id')}/link", ['items' => $this->items])->assertNotFound();
    $this->getJson('/api/storefront/v1/cart-link?items=abc')->assertUnprocessable()->assertJsonPath('error.code', 'validation.failed');
});

it('Admin: người có quyền tìm món, nhận link mở được và lý do mã chưa dùng được; thiếu quyền → 403', function () {
    C::promotion([], ['GIAM&10' => null]);
    $this->actingAs(T::staff(['admin.access', 'storefront.cart_links']), 'staff');
    $this->get('/admin/storefront/cart-links')->assertOk();
    $this->getJson('/admin/storefront/cart-links/variants?q=lụa')->assertOk()->assertJsonCount(2, 'data');

    $body = ['items' => [['variant_id' => $this->s->id, 'quantity' => 2]]];
    $url = $this->postJson('/admin/storefront/cart-links/preview', [...$body, 'voucher' => 'GIAM&10'])->assertOk()
        ->assertJsonPath('voucher_problem', null)->assertJsonPath('subtotal', '600.000 ₫')->json('url');
    $this->postJson('/admin/storefront/cart-links/preview', [...$body, 'voucher' => 'KHONGCO'])->assertOk()->assertJsonPath('voucher_problem', 'Mã KHONGCO không tồn tại.');
    expect($url)->toStartWith(url('/gio-hang/link').'?items='.$this->s->id.':2');
    $this->get($url)->assertOk()->assertSee('GIAM&10');

    $this->actingAs(T::staff(['admin.access', 'storefront.manage']), 'staff');
    $this->get('/admin/storefront/cart-links')->assertForbidden();
    $this->getJson('/admin/storefront/cart-links/variants?q=a')->assertForbidden();
    $this->postJson('/admin/storefront/cart-links/preview', $body)->assertForbidden();
});
