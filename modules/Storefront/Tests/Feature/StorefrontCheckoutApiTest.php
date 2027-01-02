<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Cart\Contracts\Data\CartKey;
use Modules\Checkout\Contracts\CheckoutFields;
use Modules\Checkout\Contracts\Data\CheckoutFieldContext;
use Modules\Checkout\Events\OrderPlacing;
use Modules\Checkout\Testing\Samples;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Contracts\Customers;
use Modules\Extension\Application\Checkout\CheckoutFieldRegistry;
use Modules\Extension\Application\Plugins\PluginEventListeners;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Extension\Facades\Hook;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Ordering\Events\OrderPlaced;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Application\IdempotencyStore;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Http\Requests\CheckoutRequestForm;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    ['brand' => $this->brand, 's' => $this->s, 'm' => $this->m, 'location' => $this->location] = C::store();
    $this->api = '/api/storefront/v1';
    $this->headers = [];

    $created = $this->postJson("{$this->api}/carts", [], $this->headers)->assertCreated();
    $this->cart = $created->json('data.id');
    $this->cartHeaders = [...$this->headers, 'X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->add = fn (mixed $variant, int $quantity) => $this->postJson("{$this->api}/carts/{$this->cart}/lines", ['variant_id' => $variant->id, 'quantity' => $quantity], $this->cartHeaders)->assertOk();
    $this->quote = fn (array $body = []) => $this->postJson("{$this->api}/checkout/{$this->cart}/quote", $body, $this->cartHeaders);
    $this->vouchers = fn (array $codes) => $this->putJson("{$this->api}/carts/{$this->cart}/vouchers", ['voucher_codes' => $codes], $this->cartHeaders);
    $this->place = fn (array $body, string $key = 'order-key-0001') => $this->postJson("{$this->api}/checkout/{$this->cart}/orders", $body, [...$this->cartHeaders, 'Idempotency-Key' => $key]);
});

it('quote: tạm tính, phí giao cố định (miễn phí theo ngưỡng là khuyến mãi — 0.5.193), VAT gồm trong giá, phương thức khả dụng', function () {
    ($this->add)($this->s, 1);
    ($this->add)($this->m, 2);

    ($this->quote)()->assertOk()
        ->assertJsonPath('data.subtotal.amount', 700_000)
        ->assertJsonPath('data.shipping.code', 'standard')
        ->assertJsonPath('data.shipping_fee.amount', 30_000)
        ->assertJsonPath('data.tax_included.amount', 27_273 + 36_364 + 2_727) // hàng + phí giao 30.000 × 10/110
        ->assertJsonPath('data.total.amount', 730_000)
        ->assertJsonPath('data.total.formatted', '730.000 ₫')
        ->assertJsonPath('data.promotion_hints', [])
        ->assertJsonPath('data.shipping_discount.amount', 0)
        ->assertJsonPath('data.payment_methods.0.code', 'cod')
        ->assertJsonPath('data.cart_ready', true);
});

it('mã giảm giá lưu theo giỏ: PUT /vouchers chỉ lưu mã dùng được, báo mã bị từ chối; quote tính trên mã của giỏ', function () {
    C::promotion(['name' => 'Giảm 10%'], ['GIAM10' => 100]);
    ($this->add)($this->s, 1);

    ($this->vouchers)(['giam10', 'KHONGCO', 'giam10'])->assertOk()
        ->assertJsonPath('data.voucher_codes', ['giam10'])
        ->assertJsonPath('meta.rejected_vouchers', [['code' => 'KHONGCO', 'reason' => 'not_found', 'message' => 'Mã KHONGCO không tồn tại.']]);
    ($this->quote)()
        ->assertJsonPath('data.discount.amount', 30_000)
        ->assertJsonPath('data.adjustments.0.code', 'GIAM10')
        ->assertJsonPath('data.adjustments.0.amount.amount', -30_000)
        ->assertJsonPath('data.shipping_fee.amount', 30_000)
        ->assertJsonPath('data.total.amount', 300_000)
        ->assertJsonPath('data.rejected_vouchers', []);
    $this->getJson("{$this->api}/carts/{$this->cart}", $this->cartHeaders)->assertJsonPath('data.voucher_codes', ['giam10']);

    // Body quote không còn nhận mã (một mô hình): mã truyền thẳng bị bỏ qua.
    ($this->quote)(['voucher_codes' => ['KHONGCO']])->assertJsonPath('data.rejected_vouchers', []);
    ($this->vouchers)([])->assertOk()->assertJsonPath('data.voucher_codes', []);
    ($this->quote)()->assertJsonPath('data.discount.amount', 0);
    ($this->vouchers)(['A', 'B', 'C', 'D', 'E', 'F'])->assertUnprocessable();
});

it('đặt hàng COD thành công: snapshot, số đơn, giữ hàng không hết hạn, đóng giỏ, ghi lượt voucher', function () {
    C::freeShipping();
    Event::fake([OrderPlaced::class]);
    C::promotion(['name' => 'Giảm 10%'], ['GIAM10' => 100]);
    ($this->add)($this->s, 1);
    ($this->add)($this->m, 2);

    ($this->vouchers)(['GIAM10'])->assertOk();
    $response = ($this->place)(C::orderPayload(['expected_total' => 630_000, 'note' => ' Giao giờ hành chính ']))
        ->assertCreated()
        ->assertJsonPath('data.order_status', 'pending')
        ->assertJsonPath('data.payment_status', 'cod_pending')
        ->assertJsonPath('data.total.amount', 630_000);

    $order = Order::query()->withoutGlobalScopes()->with(['lines', 'adjustments'])->sole();
    expect($response->json('data.number'))->toBe($order->number)
        ->and($order->number)->toMatch('/^VN\d{4}-000001$/')
        ->and($order->customer_snapshot)->toEqual(['full_name' => 'Nguyễn Thị Lan', 'phone' => '+84912345678', 'email' => 'lan@example.com'])
        ->and($order->shipping_address['city'])->toBe('Phường Bến Thành')
        ->and($order->note)->toBe('Giao giờ hành chính')
        ->and([$order->subtotal_amount, $order->discount_amount, $order->shipping_amount, $order->tax_amount, $order->total_amount])->toBe([700_000, 70_000, 0, 24_545 + 32_727, 630_000])
        ->and($order->lines->pluck('total_amount')->all())->toBe([270_000, 360_000])
        ->and($order->lines[0]->product_name)->toBe('Đầm lụa')
        ->and($order->adjustments->sole()->amount)->toBe(-70_000);

    expect(DB::table('stock_reservations')->where('reservation_key', "order:{$order->public_id}")->whereNull('expires_at')->sum('quantity'))->toEqual(3)
        ->and(DB::table('vouchers')->where('code', 'GIAM10')->value('used_count'))->toEqual(1)
        ->and(DB::table('promotion_usages')->where('order_id', $order->id)->value('discount_amount'))->toEqual(70_000)
        ->and(DB::table('order_events')->where('order_id', $order->id)->value('type'))->toBe('placed');
    Event::assertDispatched(OrderPlaced::class, fn (OrderPlaced $event) => $event->orderId === $order->id);

    $this->getJson("{$this->api}/carts/{$this->cart}", $this->cartHeaders)->assertJsonPath('data.status', 'converted');
    $this->postJson("{$this->api}/carts/{$this->cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $this->cartHeaders)
        ->assertStatus(409)->assertJsonPath('error.code', 'cart.closed');
});

it('G21, G22: GET /orders/{order} có khoản thanh toán mới nhất như phản hồi đặt hàng; tiền có formatted', function () {
    ($this->add)($this->s, 1);
    $total = ($this->quote)(['shipping_address' => C::orderPayload()['shipping_address'], 'shipping_method' => C::orderPayload()['shipping_method']])->json('data.total.amount');
    $placed = ($this->place)(C::orderPayload(['expected_total' => $total]))->assertCreated();

    expect($placed->json('data.payment.amount.formatted'))->toBe($placed->json('data.total.formatted'));
    $order = $this->getJson("{$this->api}/orders/{$placed->json('data.id')}", ['X-Vani-Order-Token' => $placed->json('data.access_token')])
        ->assertOk()->json('data');
    expect($order['payment'])->toBe($placed->json('data.payment'));
});

it('tiền tố mã đơn theo Admin → Cài đặt → Đơn hàng & đổi trả (đơn mới)', function () {
    app(Settings::class)->set('core', 'orders.number_prefix', 'LAN');
    ($this->add)($this->s, 1);

    ($this->place)(C::orderPayload(['expected_total' => 330_000]))->assertCreated()->assertJsonPath('data.number', fn (string $number): bool => preg_match('/^LAN\d{4}-000001$/', $number) === 1);
});

it('request trùng Idempotency-Key trả lại đúng kết quả cũ; khác nội dung thì 409', function () {
    ($this->add)($this->s, 1);
    $payload = C::orderPayload(['expected_total' => 330_000]);

    $first = ($this->place)($payload)->assertCreated();
    ($this->place)($payload)->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->assertJson(['data' => $first->json('data')]);
    ($this->place)([...$payload, 'note' => 'khác'])->assertStatus(409)->assertJsonPath('error.code', 'idempotency.conflict');
    ($this->place)($payload, 'order-key-0002')->assertStatus(409)->assertJsonPath('error.code', 'cart.closed');

    expect(Order::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('client không nhận được phản hồi dù đơn đã tạo: gửi lại cùng key, kể cả kèm báo giá mới → nhận đúng đơn đó', function () {
    ($this->add)($this->s, 1);
    $payload = C::orderPayload(['expected_total' => 330_000, 'cart_version' => ($this->quote)()->json('data.cart_version')]);
    // Lỗi sau khi đơn đã commit: phía client giống hệt hết giờ chờ.
    Event::listen(OrderPlaced::class, function (): void {
        throw new RuntimeException('mất kết nối sau commit');
    });
    ($this->place)($payload)->assertServerError();
    Event::forget(OrderPlaced::class);
    $order = Order::query()->withoutGlobalScopes()->sole();

    ($this->place)($payload)->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.id', $order->public_id);
    ($this->place)([...$payload, 'cart_version' => 99])->assertCreated()->assertJsonPath('data.id', $order->public_id);
    expect(Order::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('tiến trình chết trước khi tạo đơn: trong 5 phút báo đang xử lý, sau đó gửi lại cùng key thì đặt được', function () {
    ($this->add)($this->s, 1);
    $payload = C::orderPayload(['expected_total' => 330_000]);
    $request = CheckoutRequestForm::build($payload, new CartKey($this->cart, $this->cartHeaders['X-Vani-Cart-Token']));
    app(IdempotencyStore::class)->claim("checkout:{$this->cart}", 'order-key-0001', $request->fingerprint());

    ($this->place)($payload)->assertStatus(409)->assertJsonPath('error.code', 'idempotency.in_progress');
    $this->travel(6)->minutes();
    ($this->place)($payload)->assertCreated();
    expect(Order::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('giỏ đổi sau khi báo giá mà tổng tiền vẫn bằng nhau → 409 cart_changed, không đặt nhầm món', function () {
    DB::table('prices')->update(['amount' => 300_000]);
    ($this->add)($this->s, 1);
    $version = ($this->quote)()->assertJsonPath('data.total.amount', 330_000)->json('data.cart_version');
    // Tab khác đổi sang cỡ M cùng giá.
    $line = $this->getJson("{$this->api}/carts/{$this->cart}", $this->cartHeaders)->json('data.lines.0.id');
    $this->deleteJson("{$this->api}/carts/{$this->cart}/lines/{$line}", [], $this->cartHeaders)->assertOk();
    ($this->add)($this->m, 1);

    ($this->place)(C::orderPayload(['expected_total' => 330_000, 'cart_version' => $version]))->assertStatus(409)->assertJsonPath('error.code', 'checkout.cart_changed');
    expect(Order::query()->withoutGlobalScopes()->count())->toBe(0);

    $fresh = ($this->quote)()->json('data.cart_version');
    ($this->place)(C::orderPayload(['expected_total' => 330_000, 'cart_version' => $fresh]))->assertCreated();
});

it('tổng tiền đổi so với lúc xem → 409 kèm tổng mới, không tạo đơn', function () {
    ($this->add)($this->s, 1);
    P::priceList(['code' => 'sale', 'type' => 'sale', 'priority' => 10], [$this->s->id => [250_000]]);

    ($this->place)(C::orderPayload(['expected_total' => 330_000]))
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'checkout.totals_changed')
        ->assertJsonPath('error.details.total', 280_000);

    expect(Order::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(DB::table('idempotency_keys')->count())->toBe(0);
    ($this->place)(C::orderPayload(['expected_total' => 280_000]))->assertCreated();
});

it('giỏ có dòng thiếu hàng → 422 cart_not_ready, không tạo đơn (tranh chấp lúc giữ hàng: xem concurrency test)', function () {
    ($this->add)($this->s, 2);
    I::stock($this->location, $this->s->id, 1);

    ($this->place)(C::orderPayload(['expected_total' => 630_000]))->assertStatus(422)->assertJsonPath('error.details.issues.0.code', 'cart_not_ready');

    I::stock($this->location, $this->s->id, 2);
    DB::table('stock_levels')->where('variant_id', $this->s->id)->update(['reserved' => 1]);
    ($this->place)(C::orderPayload(['expected_total' => 600_000]))->assertStatus(422);

    expect(Order::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('báo giá theo điện thoại nhận ra mã đã hết lượt của khách vãng lai, số khác vẫn được giảm', function () {
    $promotion = C::promotion(['usage_limit_per_customer' => 1], ['LAN1' => null]);
    $customerId = app(Customers::class)->resolveForCheckout('0912345678', 'Lan', null);
    DB::table('promotion_customer_usages')->insert(['promotion_id' => $promotion->id, 'customer_id' => $customerId, 'used_count' => 1]);
    ($this->add)($this->s, 1);
    ($this->vouchers)(['LAN1'])->assertOk();

    ($this->quote)(['contact' => ['phone' => '0912 345 678']])->assertOk()
        ->assertJsonPath('data.rejected_vouchers.0.reason', 'customer_limit')->assertJsonPath('data.discount.amount', 0);
    ($this->quote)(['contact' => ['phone' => '0912 345 679']])->assertOk()
        ->assertJsonPath('data.rejected_vouchers', [])->assertJsonPath('data.discount.amount', 30000);
    $this->assertDatabaseCount('customers', 1);
});

it('voucher hết lượt sau khi khách xem tổng → 422 checkout.voucher_rejected kèm mã và lý do, không tạo đơn, không tự bỏ mã; bỏ mã rồi đặt lại → có đơn', function () {
    C::promotion([], ['CUOI' => 1]);
    ($this->add)($this->s, 1);
    ($this->vouchers)(['CUOI'])->assertOk()->assertJsonPath('data.voucher_codes', ['CUOI']);
    $quote = ($this->quote)()->json('data.total.amount');

    // Người khác vừa dùng lượt cuối sau khi khách xem tổng.
    DB::table('vouchers')->where('code', 'CUOI')->update(['used_count' => 1]);

    ($this->place)(C::orderPayload(['expected_total' => $quote]))
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'checkout.voucher_rejected')
        ->assertJsonPath('error.details.vouchers', [['code' => 'CUOI', 'reason' => 'exhausted', 'hint' => null]]);
    expect(Order::query()->withoutGlobalScopes()->count())->toBe(0);

    // Khách xem lại: báo giá báo mã bị từ chối; khách tự bỏ mã rồi đặt theo tổng mới (ADR-044 §6, 0.5.194).
    $quote = ($this->quote)();
    expect($quote->json('data.rejected_vouchers.0.code'))->toBe('CUOI');
    ($this->vouchers)([])->assertOk();
    ($this->place)(C::orderPayload(['expected_total' => $quote->json('data.total.amount')]), 'k-retry-12345')
        ->assertCreated()
        ->assertJsonMissingPath('meta');
    expect(Order::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('validate liên hệ, địa chỉ, thanh toán; plugin chặn qua hook', function () {
    ($this->add)($this->s, 1);

    $response = ($this->place)(C::orderPayload(['contact' => ['phone' => '123'], 'shipping_address' => ['city_code' => ''], 'payment_method' => 'bitcoin', 'expected_total' => 330_000]))
        ->assertStatus(422)->assertJsonPath('error.code', 'checkout.invalid');
    expect(collect($response->json('error.details.issues'))->pluck('field')->all())->toContain('contact.phone', 'shipping_address.city_code', 'payment_method');

    Hook::onValidate('vani.checkout.after_validate', fn (mixed $request, mixed $totals) => $totals->grandTotal->amount < 500_000 ? ['Đơn COD tối thiểu 500.000 ₫.'] : []);
    ($this->place)(C::orderPayload(['expected_total' => 330_000]), 'order-key-0003')
        ->assertStatus(422)->assertJsonPath('error.message', 'Đơn COD tối thiểu 500.000 ₫.');
});

it('bắt buộc Idempotency-Key và expected_total', function () {
    ($this->add)($this->s, 1);

    $this->postJson("{$this->api}/checkout/{$this->cart}/orders", C::orderPayload(['expected_total' => 330_000]), $this->cartHeaders)
        ->assertStatus(400)->assertJsonPath('error.code', 'http.400');
    ($this->place)(C::orderPayload())->assertStatus(422)->assertJsonPath('error.code', 'validation.failed');
});

it('lỗi sau khi đã giữ hàng (listener OrderPlacing của plugin hỏng) → huỷ cả lượt: không đơn, không thanh toán, tồn/giữ hàng như cũ, giỏ còn mở; thử lại cùng key thì thành công', function () {
    ($this->add)($this->s, 2);
    ($this->add)($this->m, 1);
    $total = ($this->quote)()->assertOk()->json('data.total.amount');
    $state = fn (): array => [
        'levels' => DB::table('stock_levels')->orderBy('id')->get(['variant_id', 'on_hand', 'reserved'])->map(fn (mixed $row): array => (array) $row)->all(),
        'reservations' => DB::table('stock_reservations')->count(),
        'movements' => DB::table('stock_movements')->count(),
        'orders' => Order::query()->withoutGlobalScopes()->count(),
        'payments' => DB::table('payments')->count(),
        'idempotency' => DB::table('idempotency_keys')->count(),
    ];
    $before = $state();
    $failing = true;
    // Listener của plugin cho event trong transaction (InTransactionEvent): lỗi không bị nuốt, đơn rollback.
    app(PluginEventListeners::class)->listen(OrderPlacing::class, function () use (&$failing): void {
        if ($failing) {
            throw new RuntimeException('plugin hỏng sau khi giữ hàng');
        }
    }, 'vani.cod');

    ($this->place)(C::orderPayload(['expected_total' => $total]))->assertServerError();
    expect($state())->toBe($before);
    $this->getJson("{$this->api}/carts/{$this->cart}", $this->cartHeaders)->assertOk()->assertJsonCount(2, 'data.lines');

    $failing = false;
    ($this->place)(C::orderPayload(['expected_total' => $total]))->assertCreated();
    $reserved = fn (mixed $variant): int => (int) DB::table('stock_levels')->where('variant_id', $variant->id)->value('reserved');
    expect(Order::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and($reserved($this->s))->toBe(2)
        ->and($reserved($this->m))->toBe(1);
    ($this->place)(C::orderPayload(['expected_total' => $total]), 'order-key-0002')->assertStatus(409)->assertJsonPath('error.code', 'cart.closed');
});

it('G25: plugin khai báo trường checkout → quote trả extra_fields, đặt hàng kiểm theo khai báo, Blade dựng ô nhập', function () {
    // Plugin hệ thống đang bật trong test; plugin chưa bật không có trường.
    app(CheckoutFieldRegistry::class)->register('vani.shipping-flat-rate', [
        FieldDefinition::string('gift_message', 'Lời nhắn quà tặng', required: true, max: 20),
        FieldDefinition::select('wrap', 'Gói quà', ['box' => 'Hộp', 'bag' => 'Túi']),
    ]);
    app(CheckoutFieldRegistry::class)->register('acme.disabled', [FieldDefinition::bool('x', 'X')]);
    ($this->add)($this->s, 1);

    $quote = ($this->quote)(['shipping_address' => C::orderPayload()['shipping_address'], 'shipping_method' => C::orderPayload()['shipping_method']])->assertOk();
    expect($quote->json('data.extra_fields'))->toBe([
        ['feature' => 'vani.shipping-flat-rate', 'key' => 'gift_message', 'label' => 'Lời nhắn quà tặng', 'type' => 'string', 'required' => true, 'max' => 20, 'min' => null, 'options' => null, 'help' => null, 'show_when' => null],
        ['feature' => 'vani.shipping-flat-rate', 'key' => 'wrap', 'label' => 'Gói quà', 'type' => 'select', 'required' => false, 'max' => null, 'min' => null, 'options' => [['value' => 'box', 'label' => 'Hộp'], ['value' => 'bag', 'label' => 'Túi']], 'help' => null, 'show_when' => null],
    ]);
    $total = $quote->json('data.total.amount');

    $issues = ($this->place)(C::orderPayload(['expected_total' => $total, 'extra' => ['vani.shipping-flat-rate' => ['wrap' => 'giay']]]))
        ->assertStatus(422)->assertJsonPath('error.code', 'checkout.invalid')->json('error.details.issues');
    expect(array_column($issues, 'field'))->toBe(['extra.vani.shipping-flat-rate.gift_message', 'extra.vani.shipping-flat-rate.wrap']);

    ($this->place)(C::orderPayload(['expected_total' => $total, 'extra' => ['vani.shipping-flat-rate' => ['gift_message' => 'Chúc mừng', 'wrap' => 'box']]]), 'order-key-0002')->assertCreated();
});

it('trường checkout theo ngữ cảnh (0.5.203): khách vãng lai không có trường, không bị kiểm; khách đăng nhập thấy gợi ý + giới hạn theo tổng tiền; plugin lỗi không làm hỏng checkout', function () {
    $seen = [];
    app(CheckoutFieldRegistry::class)->register('vani.shipping-flat-rate', function (CheckoutFieldContext $context) use (&$seen): array {
        $seen[] = $context->customerId;

        return $context->customerId === null ? [] : [FieldDefinition::int('points', 'Dùng điểm', help: 'Tối đa '.intdiv($context->totals->subtotal->amount, 2), min: 0, max: intdiv($context->totals->subtotal->amount, 2))];
    });
    app(CheckoutFieldRegistry::class)->register('vani.cod', fn (CheckoutFieldContext $context): array => throw new RuntimeException('plugin hỏng'));
    ($this->add)($this->s, 1);

    $quote = ($this->quote)(['shipping_address' => C::orderPayload()['shipping_address'], 'shipping_method' => C::orderPayload()['shipping_method']])->assertOk();
    expect($quote->json('data.extra_fields'))->toBe([])->and($seen)->toBe([null]);
    // Trường bị ẩn ở lần này: giá trị gửi lên không bị kiểm (plugin tự bỏ qua).
    ($this->place)(C::orderPayload(['expected_total' => $quote->json('data.total.amount'), 'extra' => ['vani.shipping-flat-rate' => ['points' => 'abc']]]))->assertCreated();

    $totals = Samples::totals();
    $fields = app(CurrentContext::class)->runAs(new ContextScope(new Actor(ActorType::Customer, 42)), fn (): array => app(CheckoutFields::class)->for($totals));
    $max = intdiv($totals->subtotal->amount, 2);
    expect(array_keys($fields))->toBe(['vani.shipping-flat-rate'])
        ->and($fields['vani.shipping-flat-rate'][0]->help)->toBe("Tối đa {$max}")
        ->and($fields['vani.shipping-flat-rate'][0]->rules())->toBe(['nullable', 'integer', 'min:0', "max:{$max}"])
        ->and(array_slice($seen, -1))->toBe([42]);
});

it('G25: trang checkout Blade dựng ô nhập từ cùng khai báo, lỗi gắn đúng ô', function () {
    app(CheckoutFieldRegistry::class)->register('vani.shipping-flat-rate', [FieldDefinition::string('gift_message', 'Lời nhắn quà tặng', required: true)]);
    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);

    $this->get('/thanh-toan')->assertOk()
        ->assertSee('name="extra[vani.shipping-flat-rate][gift_message]"', false)
        ->assertSee('Lời nhắn quà tặng');

    $this->post('/thanh-toan', [...C::orderPayload(), 'expected_total' => 1, 'idempotency_key' => 'blade-extra-0001', 'extra' => ['vani.shipping-flat-rate' => ['gift_message' => '']]])
        ->assertSessionHasErrors('extra.vani.shipping-flat-rate.gift_message');
});

it('trường checkout theo ô tích: API báo show_when, chưa tích thì ẩn và không bắt buộc, tích rồi thì kiểm đúng ô', function () {
    app(CheckoutFieldRegistry::class)->register('vani.shipping-flat-rate', [
        FieldDefinition::bool('gift', 'Gói quà'),
        FieldDefinition::string('gift_message', 'Lời nhắn', required: true, max: 20)->onlyWhen('gift'),
    ]);
    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);
    $wrapper = '/<div[^>]*data-show-when="extra\.vani\.shipping-flat-rate\.gift"[^>]*hidden/';
    expect($this->get('/thanh-toan')->assertOk()->getContent())->toMatch($wrapper);
    $extra = fn (array $values): array => ['extra' => ['vani.shipping-flat-rate' => $values]];
    $this->from('/thanh-toan')->post('/thanh-toan', [...C::orderPayload(), 'expected_total' => 1, 'idempotency_key' => 'blade-when-0001', ...$extra(['gift' => '1', 'gift_message' => ''])])
        ->assertSessionHasErrors('extra.vani.shipping-flat-rate.gift_message');
    expect($this->get('/thanh-toan')->assertOk()->assertSee('data-show-when', false)->getContent())->not->toMatch($wrapper);

    ($this->add)($this->s, 1);
    $quote = ($this->quote)(['shipping_address' => C::orderPayload()['shipping_address'], 'shipping_method' => C::orderPayload()['shipping_method']])->assertOk();
    expect($quote->json('data.extra_fields.*.show_when'))->toBe([null, 'gift']);
    $total = $quote->json('data.total.amount');
    $issues = ($this->place)(C::orderPayload(['expected_total' => $total, ...$extra(['gift' => true])]))->assertStatus(422)->json('error.details.issues');
    expect(array_column($issues, 'field'))->toBe(['extra.vani.shipping-flat-rate.gift_message']);
    ($this->place)(C::orderPayload(['expected_total' => $total, ...$extra(['gift' => false, 'gift_message' => str_repeat('x', 50)])]), 'order-key-0002')->assertCreated();
});
