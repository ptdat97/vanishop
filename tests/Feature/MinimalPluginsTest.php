<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Persistence\Models\CustomerAddress;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Extension\Persistence\Models\PluginRecord;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Persistence\Models\Order;
use Tests\OnlyShippingAndCodPlugins;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Bộ plugin tối thiểu để bán hàng: chỉ `vani.shipping-flat-rate` và `vani.cod` được nạp. Không danh mục tỉnh/phường, không luật số
| điện thoại riêng, không VAT: khách vẫn nhập số trong nước, gõ tên tỉnh/phường và đặt được đơn; nhân viên xử lý được đơn.
*/

uses(OnlyShippingAndCodPlugins::class);

beforeEach(function () {
    ['s' => $this->s] = C::store(stock: 5);
    $this->address = ['province_name' => 'Thành phố Hồ Chí Minh', 'ward_name' => 'Phường Bến Thành', 'street_line' => '12 Lê Lợi'];
    $this->buy = function (array $overrides = []) {
        $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1])->assertSessionHasNoErrors();

        return $this->post('/thanh-toan', array_replace([
            'idempotency_key' => 'toi-thieu-0001', 'expected_total' => 330_000, 'shipping_method' => 'standard', 'payment_method' => 'cod',
            'contact' => ['full_name' => 'Nguyễn Thị Lan', 'phone' => '0912 345 678', 'email' => 'lan@example.test'], 'shipping_address' => $this->address,
        ], $overrides));
    };
    $this->staff = fn () => $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'orders.cancel', 'customers.view_contacts', 'fulfillment.view', 'fulfillment.manage']), 'staff');
});

it('chỉ hai plugin được nạp', function () {
    expect(PluginRecord::query()->pluck('id')->sort()->values()->all())->toBe(['vani.cod', 'vani.shipping-flat-rate']);
});

it('khách vãng lai xem hàng, đặt COD bằng form với số trong nước và địa chỉ tự nhập, rồi tra cứu đơn', function () {
    $this->get('/')->assertOk();
    $this->get('/san-pham/'.$this->s->product->slug)->assertOk();
    $response = ($this->buy)()->assertSessionHasNoErrors();
    $order = Order::query()->sole();

    $response->assertRedirectContains('/don-hang/'.$order->public_id);
    expect($order)->total_amount->toBe(330_000)->tax_amount->toBe(0)->payment_method->toBe('cod')->customer_phone->toBe('+84912345678')
        ->and($order->shipping_address)->toMatchArray([...$this->address, 'country_code' => 'VN']);
    $this->get('/don-hang/'.$order->public_id)->assertOk()->assertSee($order->number);
    $this->getJson('/api/storefront/v1/orders/track?'.http_build_query(['number' => $order->number, 'phone' => '0912345678']))->assertOk();
    expect(iterator_count(Mail::mailer('array')->getSymfonyTransport()->messages()->getIterator()))->toBeGreaterThan(0);
});

it('API: địa chỉ chỉ có tên tỉnh/phường đặt được đơn; thiếu tên thì báo đúng ô', function () {
    $cart = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $cart->json('meta.token')];
    $this->postJson("/api/storefront/v1/carts/{$cart->json('data.id')}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
    $place = fn (array $address, string $key) => $this->postJson("/api/storefront/v1/checkout/{$cart->json('data.id')}/orders",
        [...C::orderPayload(['expected_total' => 330_000]), 'shipping_address' => $address], [...$headers, 'Idempotency-Key' => $key]);

    $missing = $place(['street_line' => '12 Lê Lợi'], 'toi-thieu-api-1')->assertStatus(422);
    expect(array_column($missing->json('error.details.issues'), 'field'))->toBe(['shipping_address.province_name', 'shipping_address.ward_name']);
    $place($this->address, 'toi-thieu-api-2')->assertCreated();
});

it('khách có tài khoản lưu địa chỉ tự nhập và địa chỉ đó điền sẵn ở thanh toán', function () {
    H::webLogin($this);
    $this->post('/tai-khoan/dia-chi', ['full_name' => 'Lan', 'phone' => '0912345678', ...$this->address])->assertSessionHasNoErrors();
    expect(CustomerAddress::query()->sole())->phone->toBe('+84912345678')->ward_name->toBe('Phường Bến Thành');

    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);
    $this->get('/thanh-toan')->assertOk()->assertSee('value="0912345678"', false)->assertSee('value="Phường Bến Thành"', false);
    ($this->buy)(['expected_total' => 630_000])->assertSessionHasNoErrors();
    expect(Order::query()->sole()->customer_id)->not->toBeNull();
});

it('nhân viên xử lý đơn tới lúc thu tiền: xác nhận, đổi địa chỉ, giao, thu COD, hoàn tất', function () {
    ($this->buy)();
    $order = Order::query()->sole();
    ($this->staff)();
    $admin = "/admin/orders/orders/{$order->id}";
    $this->get('/admin/orders/orders')->assertOk();
    $this->get($admin)->assertOk();

    $change = [...$this->address, 'ward_name' => 'Phường Sài Gòn', 'reason' => 'Khách gọi đổi', 'lock_version' => $order->lock_version];
    $this->put("{$admin}/shipping-address", [...$change, 'ward_name' => ''])->assertSessionHasErrors('ward_name');
    $this->put("{$admin}/shipping-address", $change)->assertSessionHasNoErrors();
    expect($order->fresh()->shipping_address['ward_name'])->toBe('Phường Sài Gòn');

    $this->post("{$admin}/confirm")->assertSessionHasNoErrors();
    $shipment = Shipment::query()->sole();
    $ship = "/admin/fulfillment/shipments/{$shipment->id}";
    $this->post("{$ship}/book", ['tracking_number' => 'TAY-001'])->assertSessionHasNoErrors();
    foreach (['picked_up', 'delivered'] as $status) {
        $this->post("{$ship}/status", ['status' => $status])->assertSessionHasNoErrors();
    }

    expect($order->fresh())->fulfillment_status->toBe('delivered')->payment_status->toBe('cod_collected')
        ->and((int) DB::table('stock_levels')->where('variant_id', $this->s->id)->value('on_hand'))->toBe(4);
});

it('huỷ đơn trả lại hàng giữ', function () {
    ($this->buy)();
    ($this->staff)();
    $this->post('/admin/orders/orders/'.Order::query()->sole()->id.'/cancel', ['reason' => 'Khách đổi ý'])->assertSessionHasNoErrors();

    expect(Order::query()->sole()->order_status->value)->toBe('cancelled')
        ->and((int) DB::table('stock_levels')->where('variant_id', $this->s->id)->value('reserved'))->toBe(0);
});

it('nhân viên tạo đơn: màn không có danh mục thì nhập tên tỉnh/phường; thiếu tên thì báo', function () {
    ($this->staff)();
    expect($this->get('/admin/orders/new')->assertOk()->viewData('page')['props']['urls']['provinces'])->toBeNull();
    $form = ['lines' => [['variant_id' => $this->s->id, 'quantity' => 1]], 'full_name' => 'Chị Hoa', 'phone' => '0987 654 321', ...$this->address];
    $quote = $this->postJson('/admin/orders/new/quote', $form)->assertOk()->assertJsonPath('total_amount', 330_000)->json();
    $submit = [...$form, 'cart_id' => $quote['cart']['id'], 'cart_token' => $quote['cart']['token'], 'shipping_method' => 'standard', 'payment_method' => 'cod',
        'expected_total' => 330_000, 'idempotency_key' => '6f1c1d4e-1a2b-4c3d-9e8f-001122334455'];

    $this->post('/admin/orders/new', [...$submit, 'ward_name' => ''])->assertSessionHasErrors('ward_name');
    $this->post('/admin/orders/new', $submit)->assertSessionHasNoErrors();
    expect(Order::query()->sole())->source->toBe('admin')->customer_phone->toBe('+84987654321')
        ->and(Order::query()->sole()->shipping_address['province_name'])->toBe('Thành phố Hồ Chí Minh');
});
