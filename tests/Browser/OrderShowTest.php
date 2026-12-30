<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Ordering\Application\OrderStatusChanger;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Tests\Feature\OrderEditHelpers;
use Modules\Pricing\Contracts\Data\DiscountCap;
use Modules\Pricing\Tests\Feature\PricingTestHelpers;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../modules/Ordering/Tests/Feature/OrderEditHelpers.php';

/*
| Trang đơn Admin trên trình duyệt thật: lỗi JS lúc render (vd. "Cannot access … before initialization") làm trang trắng
| mà test phía server (props Inertia) không bắt được.
*/

beforeEach(function () {
    ['s' => $this->s, 'm' => $this->m, 'brand' => $this->brand, 'location' => $this->location] = C::store();
    $this->place = function (): Order {
        $s = $this->s;
        $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $s->id, 'quantity' => 1], $headers)->assertOk();
        $this->postJson("/api/storefront/v1/checkout/{$created->json('data.id')}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'k-'.$created->json('data.id')])->assertCreated();

        return Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    };
});

it('trang đơn mở được: bước tiếp theo, nhãn rủi ro khách, không lỗi JS', function () {
    $s = $this->s;
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $s->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("/api/storefront/v1/checkout/{$created->json('data.id')}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'k-browser'])->assertCreated();
    $order = Order::query()->withoutGlobalScopes()->sole();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'fulfillment.view', 'payments.view']), 'staff');

    visit("/admin/orders/orders/{$order->id}")->assertSee("Đơn {$order->number}")->assertSee('Xác nhận đơn')->assertSee('Khách mới')->assertNoJavaScriptErrors();
});

it('đơn hoàn tất ngoài trình tự (vận đơn huỷ, COD chưa thu, có lịch sử đổi trạng thái): trang mở được, không lỗi JS', function () {
    C::autoConfirmCod();
    $order = ($this->place)();
    T::seed(fn () => app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(OrderStatusChanger::class)->change($order->fresh(), OrderStatus::Completed, 'khách nhận tại cửa hàng')));
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'orders.override_status', 'fulfillment.view', 'fulfillment.manage', 'payments.view', 'payments.confirm', 'payments.refund']), 'staff');

    visit("/admin/orders/orders/{$order->id}")->assertSee("Đơn {$order->number}")->assertSee('Đã thu tiền')->assertNoJavaScriptErrors();
});

it('cảnh báo khi rời đơn đang sửa địa chỉ và gửi được lý do huỷ có mã', function () {
    $order = ($this->place)();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'orders.cancel']), 'staff');
    $url = "/admin/orders/orders/{$order->id}";

    visit($url)->click('#order-edit-address')->type('#order-street-line', '22 Lê Lợi')
        ->click('[data-page-back]')->assertSee('Rời trang khi còn thay đổi chưa lưu?')
        ->press('Rời trang')->assertPathIs('/admin/orders/orders')->assertNoJavaScriptErrors();

    visit($url)->press('Huỷ đơn')
        ->click('[aria-label="Lý do huỷ đơn"]')->click('[role="option"] >> text=Hết hàng')
        ->click('[role="alertdialog"] button[type="submit"]')->assertSee('Đã huỷ đơn')->assertNoJavaScriptErrors();
    expect($order->fresh()->order_status)->toBe(OrderStatus::Cancelled);
});

it('đổi địa chỉ khi không được xem liên hệ: ô số nhà để trống và phải nhập lại', function () {
    $order = ($this->place)();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage']), 'staff');

    visit("/admin/orders/orders/{$order->id}")->click('#order-edit-address')
        ->assertValue('#order-street-line', '')->assertSee('Số nhà hiện tại đang ẩn')
        ->fill('#order-street-line', '99 Lê Lai')->fill('form:has(#order-street-line) input[maxlength="255"]', 'Khách gọi đổi')
        ->click('form:has(#order-street-line) button[type="submit"]')
        ->assertSee('Đã đổi địa chỉ giao hàng.')->assertNoJavaScriptErrors();
    expect($order->fresh()->shipping_address['street_line'])->toBe('99 Lê Lai');
});

it('sửa số điện thoại của đơn: số sai báo ngay dưới ô nhập, số đúng hiện trên thẻ Khách và lịch sử', function () {
    $order = ($this->place)();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'customers.pii']), 'staff');

    visit("/admin/orders/orders/{$order->id}")->click('#order-edit-phone')
        ->fill('#order-phone', '12345')->fill('#order-phone-reason', 'Khách ghi sai số')
        ->click('[data-phone-form] button[type="submit"]')->assertSee('Số điện thoại không đúng')
        ->fill('#order-phone', '0987654321')->click('[data-phone-form] button[type="submit"]')
        ->assertSee('Đã sửa số điện thoại của đơn.')
        ->assertSeeIn('[data-customer-phone]', '0987654321')
        ->assertSeeIn('[data-phone-history]', '091****678 → 098****321')
        ->assertMissing('[data-phone-form]')->assertNoJavaScriptErrors();
    expect($order->fresh()->customer_phone)->toBe('+84987654321');
});

it('đổi trạng thái riêng lẻ và hàng loạt tải đúng lý do theo trạng thái mới', function () {
    [$single, $bulk] = [($this->place)(), ($this->place)()];
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'orders.cancel']), 'staff');

    visit("/admin/orders/orders/{$single->id}")
        ->click('[data-status-change] [aria-label="Trạng thái mới"]')->click('[role="option"] >> text=Đã xác nhận')
        ->click('[data-status-change] [aria-label="Lý do"]')->click('[role="option"] >> text=Khách đã xác nhận')
        ->click('[data-status-change] [aria-label="Trạng thái mới"]')->click('[role="option"] >> text=Đã huỷ')
        ->assertSee('Chọn lý do')
        ->click('[data-status-change] [aria-label="Lý do"]')->click('[role="option"] >> text=Hết hàng')
        ->fill('#order-status-note', 'Kho đang kiểm kê')
        ->click('[data-status-change] button[type="submit"]')
        ->assertSee('Đã đổi trạng thái đơn.')->assertSee('Hết hàng')->assertSee('Kho đang kiểm kê')->assertNoJavaScriptErrors();

    visit('/admin/orders/orders')
        ->click('input[aria-label="Chọn '.$bulk->number.'"]')->click('[data-extension-action="status"]')
        ->click('[data-bulk-status] [aria-label="Trạng thái mới"]')->click('[role="option"] >> text=Đã huỷ')
        ->click('[data-bulk-status] [aria-label="Lý do"]')->click('[role="option"] >> text=Hết hàng')
        ->click('button[form="bulk-status-form"]')
        ->assertSee('Đã đổi trạng thái 1 đơn; bỏ qua 0 đơn.')->assertNoJavaScriptErrors();

    expect($single->fresh()->order_status)->toBe(OrderStatus::Cancelled)
        ->and($bulk->fresh()->order_status)->toBe(OrderStatus::Cancelled);
});

it('đổi trạng thái hàng loạt có đơn bị bỏ qua: hộp kết quả nêu số đơn và lý do, không báo thành công chung chung', function () {
    [$ok, $closed] = [($this->place)(), ($this->place)()];
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'orders.cancel']), 'staff');
    $this->post("/admin/orders/orders/{$closed->id}/status", ['status' => 'cancelled', 'reason' => 'Khách huỷ'])->assertRedirect();

    visit('/admin/orders/orders')
        ->click('input[aria-label="Chọn '.$ok->number.'"]')->click('input[aria-label="Chọn '.$closed->number.'"]')
        ->click('[data-extension-action="confirm"]')->click('[role="alertdialog"] button[type="submit"]')
        ->assertSee('1 mục bị bỏ qua')->assertSeeIn('[data-bulk-result]', 'Đã xác nhận 1 đơn; bỏ qua 1 đơn')
        ->assertSeeIn('[data-bulk-result] section', 'không còn chờ xác nhận')->assertSeeIn('[data-bulk-result] section a', $closed->number)
        ->assertMissing('[data-toast="success"]')
        ->press('Đóng')->assertMissing('[data-bulk-result]')->assertNoJavaScriptErrors();

    expect($ok->fresh()->order_status)->not->toBe(OrderStatus::Pending);
});

it('gắn nhãn, phân công và lọc đơn từ danh sách Admin', function () {
    [$first, $second] = [($this->place)(), ($this->place)()];
    $assignee = T::staff(['admin.access', 'orders.view']);
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage']), 'staff');

    visit('/admin/orders/orders')
        ->click('input[aria-label="Chọn '.$first->number.'"]')
        ->click('[data-bulk-order-work]')
        ->click('#order-work-assignee')->click('[role="option"] >> text='.$assignee->name)
        ->fill('#order-work-add-labels', "Ưu tiên\nĐóng gói riêng")
        ->click('button[form="order-work-form"]')
        ->assertSee('Đã cập nhật 1 đơn')
        ->assertSee('ưu tiên')
        ->click('button[aria-expanded="false"] >> text=Bộ lọc')
        ->click('[aria-label="Nhãn đơn"]')->click('[role="option"] >> text=ưu tiên')
        ->click('form button[type="submit"]')
        ->assertQueryStringHas('work_label', 'ưu tiên')
        ->assertSee($first->number)
        ->assertDontSee($second->number)
        ->assertNoJavaScriptErrors();

    expect($first->fresh()->assignee_id)->toBe($assignee->id);
});

it('khối "Vì sao ra giá này" (0.5.198): lý do chọn giá, bảng đã xét, khuyến mãi bị kẹp trần và bị thay thế', function () {
    T::seed(fn () => app(Settings::class)->set('core', DiscountCap::SETTING, 30));
    PricingTestHelpers::priceList(['code' => 'sale-he', 'name' => 'Sale hè', 'type' => 'sale', 'priority' => 10], [$this->s->id => [240_000]]);
    C::promotion(['name' => 'Tự động 10%', 'requires_voucher' => false]);
    C::promotion(['name' => 'VIP 30%', 'stacking' => 'exclusive', 'action_config' => ['basis_points' => 3000]], ['VIP30' => null]);
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $cart = $created->json('data.id');
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
    $this->putJson("/api/storefront/v1/carts/{$cart}/vouchers", ['voucher_codes' => ['VIP30']], $headers)->assertOk();
    // 240.000: VIP30 đề xuất 72.000, trần 30% còn 30.000 dưới giá niêm yết 300.000 → áp 30.000 (> tự động 24.000 → thay thế).
    $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 240_000]), [...$headers, 'Idempotency-Key' => "k-trace-{$cart}"])->assertCreated();
    $order = Order::query()->withoutGlobalScopes()->sole();
    $this->actingAs(T::staff(['admin.access', 'orders.view']), 'staff');

    visit("/admin/orders/orders/{$order->id}")
        ->click('[data-pricing-trace] summary')
        ->assertSeeIn('[data-pricing-trace-reason]', 'Giá theo bảng Sale hè — thấp nhất trong các bảng giá khách được hưởng')
        ->assertSeeIn('[data-pricing-trace]', 'Đắt hơn')
        ->assertSeeIn('[data-pricing-trace]', 'Đề xuất giảm 72.000')
        ->assertSeeIn('[data-pricing-trace]', 'Tự động 10% (−24.000')
        ->assertNoJavaScriptErrors();
});

it('phím "n" vào ô ghi chú nội bộ và thêm ghi chú; huỷ một phần: cảnh báo khi rời, huỷ được một sản phẩm', function () {
    C::freeShipping();
    C::autoConfirmCod();
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $cart = $created->json('data.id');
    foreach ([$this->s, $this->m] as $variant) {
        $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $variant->id, 'quantity' => 1], $headers)->assertOk();
    }
    $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 500_000]), [...$headers, 'Idempotency-Key' => "k-{$cart}"])->assertCreated();
    $order = Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    $line = $order->lines()->where('variant_id', $this->s->id)->sole();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'orders.cancel']), 'staff');
    $url = "/admin/orders/orders/{$order->id}";
    $quantity = "[aria-label=\"Số lượng huỷ {$this->s->sku}\"]";
    $reason = 'input[placeholder="Vd. hết hàng size M"]';

    visit($url)->keys('[data-status-card]', 'n')
        ->assertScript("document.activeElement?.getAttribute('aria-label')", 'Ghi chú nội bộ')
        ->type('[aria-label="Ghi chú nội bộ"]', 'khách hẹn giao sau 18h')->press('Thêm')
        ->assertSee('Đã thêm ghi chú.')->assertSeeIn('[data-order-history]', 'khách hẹn giao sau 18h')
        ->press('Huỷ một phần')->type($quantity, '1')->type($reason, 'hết hàng size S')
        ->click('[data-page-back]')->assertSee('Rời trang khi còn thay đổi chưa lưu?')
        ->assertNoJavaScriptErrors();

    visit($url)->press('Huỷ một phần')->type($quantity, '1')->type($reason, 'hết hàng size S')
        ->press('Huỷ 1 sản phẩm')->assertSee('Đã huỷ một phần đơn.')->assertSee('đã huỷ 1')
        ->assertNoJavaScriptErrors();

    expect($line->fresh()->cancelled_quantity)->toBe(1);
});

it('đổi size/màu một dòng: chọn size còn hàng, nhập lý do, dòng đơn hiện SKU mới (L41)', function () {
    $order = ($this->place)();
    $line = $order->lines()->sole();
    $m = Variant::query()->where('product_id', $this->s->product_id)->whereKeyNot($this->s->id)->sole();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage']), 'staff');

    visit("/admin/orders/orders/{$order->id}")
        ->click("[data-change-variant=\"{$line->id}\"]")
        ->assertSee('Đổi sang')
        ->click('#change-variant-to')
        ->click("[role=\"option\"]:has-text(\"{$m->sku}\")")
        ->type('[data-variant-reason]', 'khách đổi size')
        ->click('[data-variant-submit]')
        ->assertSee('Đã đổi size/màu.')
        ->assertSeeIn('[data-variant-change-history]', "{$this->s->sku}")
        ->assertSeeIn('[data-variant-change-history]', "{$m->sku}")
        ->assertNoJavaScriptErrors();

    expect($line->fresh()->variant_id)->toBe($m->id);
});

it('đơn USD: trang đơn, danh sách và trang thanh toán hiện và nhập tiền bằng USD, không lỗi JS (ADR-061)', function () {
    $order = ($this->place)();
    DB::table('orders')->where('id', $order->id)->update(['currency_code' => 'USD', 'total_amount' => 6_650]);
    DB::table('payments')->where('order_id', $order->id)->update(['currency_code' => 'USD', 'amount' => 6_650, 'status' => 'paid']);
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'payments.view', 'payments.refund']), 'staff');

    visit('/admin/orders/orders')->assertSee('66,50 $')->assertNoJavaScriptErrors();
    visit("/admin/orders/orders/{$order->id}")->assertSee('66,50 $')->assertDontSee('6.650 ₫')->assertNoJavaScriptErrors();
    $page = visit('/admin/payment/payments')->assertSee('66,50 $');
    $page->click('Hoàn tiền');
    expect($page->script("() => { const box = document.querySelector('[data-refund-form] [data-money-input]'); return [box.querySelector('input').value, box.querySelector('span').textContent.trim()]; }"))->toBe(['66,50', '$']);
    $page->assertNoJavaScriptErrors();
});

it('sửa phí giao: thấy tổng mới và phần thu thêm trước khi lưu, tổng tăng phải đánh dấu khách đã đồng ý', function () {
    C::autoConfirmCod();
    $order = ($this->place)();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage']), 'staff');

    visit("/admin/orders/orders/{$order->id}")
        ->click('[data-change-shipping-fee]')
        ->assertButtonDisabled('[data-shipping-fee-submit]')
        ->fill('[data-shipping-fee-amount]', '50000')->fill('[data-shipping-fee-reason]', 'Giao ra đảo')
        ->assertSeeIn('[data-new-total]', '350.000')->assertSeeIn('[data-difference]', '20.000')
        ->assertButtonDisabled('[data-shipping-fee-submit]')
        ->click('[data-customer-agreed]')->click('[data-shipping-fee-submit]')
        ->assertSee('Đã sửa phí giao.')->assertSeeIn('[data-shipping-fee-history]', '30.000')->assertSeeIn('[data-shipping-fee-history]', '50.000')
        ->assertNoJavaScriptErrors();

    expect($order->fresh()->total_amount)->toBe(350_000);
});

it('sửa phí giao trên điện thoại: hộp vừa màn hình, không tràn ngang', function () {
    $order = ($this->place)();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage']), 'staff');

    $page = visit("/admin/orders/orders/{$order->id}")->resize(390, 844)
        ->click('[data-change-shipping-fee]')->fill('[data-shipping-fee-amount]', '10000')
        ->assertSeeIn('[data-difference]', '20.000')->assertMissing('[data-customer-agreed]');
    expect($page->script('document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
    $page->screenshot(filename: 'shipping-fee-mobile');
});

it('ô tìm SKU đổi từ kết quả trống sang lựa chọn được bằng bàn phím', function () {
    C::autoConfirmCod();
    $order = ($this->place)();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage']), 'staff');
    $search = '[data-add-lines-form] [role=combobox]';

    visit("/admin/orders/orders/{$order->id}")->click('[data-add-lines]')
        ->type($search, 'KHONG-CO-SKU')->assertSee(__('ordering::admin.orders_show.add_lines_none_found'))
        ->clear($search)->type($search, $this->m->sku)
        ->assertSeeIn('[role="option"]', $this->m->sku)
        ->keys($search, ['ArrowDown', 'Enter'])
        ->assertPresent("[data-added-line=\"{$this->m->sku}\"]")
        ->assertNoJavaScriptErrors();
});

it('thêm hàng: tìm SKU, thấy giá, tồn, tổng mới rồi lưu; tăng số lượng từ dòng đang có', function () {
    C::autoConfirmCod();
    $order = ($this->place)();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage']), 'staff');

    $page = visit("/admin/orders/orders/{$order->id}")
        ->click('[data-add-lines]')
        ->assertButtonDisabled('[data-add-lines-submit]')
        ->type('[data-add-lines-form] [role=combobox]', $this->m->sku)
        ->click("[role=option]:has-text(\"{$this->m->sku}\")")
        ->assertSeeIn('[data-new-total]', '530.000')->assertSeeIn('[data-difference]', '200.000')
        ->assertValue('[data-add-lines-form] [role=combobox]', '')
        ->fill('[data-add-lines-reason]', 'Khách nhắn thêm')
        ->assertButtonDisabled('[data-add-lines-submit]')
        ->click('[data-customer-agreed]')->click('[data-add-lines-submit]')
        ->assertSee('Đã thêm hàng vào đơn.')->assertSeeIn('[data-lines-added-history]', "{$this->m->sku} × 1");
    expect($order->fresh()->total_amount)->toBe(530_000);

    $line = $order->lines()->where('variant_id', $this->s->id)->sole();
    $page->click("[data-add-more=\"{$line->id}\"]")
        ->assertSeeIn("[data-added-line=\"{$this->s->sku}\"]", 'Còn 9')->assertSeeIn('[data-new-total]', '830.000')
        ->fill("[data-added-line=\"{$this->s->sku}\"] input", '10')
        ->assertSeeIn("[data-added-line=\"{$this->s->sku}\"]", 'Không đủ hàng')->assertButtonDisabled('[data-add-lines-submit]')
        ->assertNoJavaScriptErrors();
});

it('thêm hàng trên điện thoại: hộp vừa màn hình, không tràn ngang', function () {
    $order = ($this->place)();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage']), 'staff');
    $line = $order->lines()->first();

    $page = visit("/admin/orders/orders/{$order->id}")->resize(390, 844)
        ->click("[data-add-more=\"{$line->id}\"]")->assertSeeIn('[data-new-total]', '630.000');
    expect($page->script('document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
    $page->screenshot(filename: 'add-lines-mobile');
});

it('đổi mẫu khác: tìm mẫu mới, thấy phần chênh rồi lưu; cùng mẫu thì được chỉ sang đổi size/màu', function () {
    C::autoConfirmCod();
    $dress = OrderEditHelpers::product($this, 'Váy xếp ly', 400_000);
    $order = ($this->place)();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage']), 'staff');
    $line = $order->lines()->sole();

    visit("/admin/orders/orders/{$order->id}")
        ->click("[data-replace-line=\"{$line->id}\"]")
        ->type('[data-replace-line-form] [role=combobox]', $this->m->sku)
        ->click("[role=option]:has-text(\"{$this->m->sku}\")")
        ->assertSee('Đây là cùng mẫu.')->assertButtonDisabled('[data-replace-submit]')
        ->assertNotPresent('[role=listbox]')->assertValue('[data-replace-line-form] [role=combobox]', '')
        ->type('[data-replace-line-form] [role=combobox]', $dress->sku)
        ->click("[role=option]:has-text(\"{$dress->sku}\")")
        ->assertSeeIn('[data-replace-target]', 'Còn 10')->assertSeeIn('[data-new-total]', '430.000')->assertSeeIn('[data-difference]', '100.000')
        ->fill('[data-replace-reason]', 'Khách đổi ý')
        ->assertButtonDisabled('[data-replace-submit]')
        ->click('[data-customer-agreed]')->click('[data-replace-submit]')
        ->assertSee('Đã đổi sang mẫu khác.')->assertSeeIn('[data-line-replaced-history]', "{$this->s->sku} (Đầm lụa) → {$dress->sku} (Váy xếp ly) × 1")
        ->assertNoJavaScriptErrors();
    expect($order->fresh()->total_amount)->toBe(430_000);
});

it('đổi mẫu khác trên điện thoại: hộp vừa màn hình, không tràn ngang', function () {
    $dress = OrderEditHelpers::product($this, 'Váy xếp ly', 400_000);
    $order = ($this->place)();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage']), 'staff');

    $page = visit("/admin/orders/orders/{$order->id}")->resize(390, 844)
        ->click("[data-replace-line=\"{$order->lines()->value('id')}\"]")
        ->type('[data-replace-line-form] [role=combobox]', $dress->sku)
        ->click("[role=option]:has-text(\"{$dress->sku}\")")->assertSeeIn('[data-new-total]', '430.000');
    expect($page->script('document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
    $page->screenshot(filename: 'replace-line-mobile');
});
