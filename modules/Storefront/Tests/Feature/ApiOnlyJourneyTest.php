<?php

use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as Cu;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Support\ApiOnlyShopper;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Luồng mua hàng chỉ bằng HTTP (ADR-065 §5). Khách chỉ gửi định danh đã nhận từ response trước; `ApiOnlyShopper` kiểm điều đó. DB chỉ
| dùng để dựng cửa hàng và làm phần việc của nhân viên (giao hàng).
*/

beforeEach(function () {
    C::autoConfirmCod();
    C::store();
    $this->shopper = new ApiOnlyShopper($this);

    /** Xem hàng → giỏ → báo giá; trả id giỏ và phần thân đặt hàng lấy từ báo giá. */
    $this->fillCart = function (): array {
        $slug = $this->shopper->get('/products')->assertOk()->json('data.0.slug');
        $variant = $this->shopper->get('/products/{slug}', ['slug' => $slug])->assertOk()->collect('data.variants')->firstWhere('availability', '!=', 'out_of_stock');
        $created = $this->shopper->send('POST', '/carts')->assertCreated();
        $cart = $created->json('data.id');
        $this->shopper->withToken('X-Vani-Cart-Token', $created->json('meta.token'));
        $line = $this->shopper->send('POST', '/carts/{cart}/lines', ['cart' => $cart], ['variant_id' => $variant['id'], 'quantity' => 1])->assertOk()->json('data.lines.0.id');
        $this->shopper->send('PATCH', '/carts/{cart}/lines/{line}', ['cart' => $cart, 'line' => $line], ['quantity' => 2])->assertOk();

        return [$cart];
    };
    $this->address = function (): array {
        $country = $this->shopper->get('/store')->assertOk()->json('data.market.options.0.country');
        $region = $this->shopper->get('/address/{country}/regions', ['country' => $country])->assertOk()->json('data.0');
        $city = $this->shopper->get('/address/{country}/regions/{region}/cities', ['country' => $country, 'region' => $region['code']])->assertOk()->json('data.0');

        return ['country_code' => $country, 'region_code' => $region['code'], 'city_code' => $city['code'], 'street_line' => '12 Lê Lợi'];
    };
    $this->placeOrder = function (string $cart, string $key): string {
        $address = ($this->address)();
        $quote = $this->shopper->send('POST', '/checkout/{cart}/quote', ['cart' => $cart], ['shipping_address' => $address])->assertOk();
        $choice = [
            'shipping_address' => $address,
            'shipping_method' => $quote->json('data.shipping_options.0.code'),
            'payment_method' => $quote->collect('data.payment_methods')->firstWhere('code', 'cod')['code'],
        ];
        $total = $this->shopper->send('POST', '/checkout/{cart}/quote', ['cart' => $cart], $choice)->assertOk()->json('data.total.amount');
        $placed = $this->shopper->send('POST', '/checkout/{cart}/orders', ['cart' => $cart], [
            ...$choice, 'contact' => ['full_name' => 'Nguyễn Thị Lan', 'phone' => '0912345678', 'email' => 'lan@example.test'], 'expected_total' => $total,
        ], headers: ['Idempotency-Key' => $key])->assertCreated();
        $this->accessToken = $placed->json('data.access_token');

        return $placed->json('data.id');
    };
    /** Việc của nhân viên: giao đơn mới nhất. */
    $this->deliver = fn () => app(CurrentContext::class)->runAs(ContextScope::system('test'), function (): void {
        $shipment = Shipment::query()->latest('id')->firstOrFail();
        app(FulfillmentService::class)->book($shipment->id, 'T'.$shipment->id);
        foreach ([ShipmentStatus::PickedUp, ShipmentStatus::Delivered] as $status) {
            app(FulfillmentService::class)->updateStatus($shipment->id, $status, "test:{$status->value}", 'staff');
        }
    });
    /** Gửi rồi huỷ một yêu cầu đổi trả, chỉ bằng dữ liệu của trang đơn. */
    $this->requestReturn = function (string $order, string $key): void {
        $form = $this->shopper->get('/orders/{order}/returns/form', ['order' => $order])->assertOk();
        $return = $this->shopper->send('POST', '/orders/{order}/returns', ['order' => $order], [
            'lines' => [['order_line_id' => $form->json('data.lines.0.id'), 'quantity' => 1]], 'reason_code' => $form->json('data.reasons.0.code'),
        ], headers: ['Idempotency-Key' => $key])->assertCreated()->json('data.returns.0.id');
        $this->shopper->send('POST', '/orders/{order}/returns/{return}/cancel', ['order' => $order, 'return' => $return])->assertOk();
    };
});

it('khách vãng lai: xem hàng → giỏ → đặt → trang đơn → xác nhận đã nhận → đổi trả → tra cứu', function () {
    [$cart] = ($this->fillCart)();
    $order = ($this->placeOrder)($cart, 'api-only-guest-1');
    $this->shopper->withToken('X-Vani-Order-Token', $this->accessToken);

    // Tải lại trang đơn vẫn có khoản thanh toán (G21).
    $shown = $this->shopper->get('/orders/{order}', ['order' => $order])->assertOk();
    $this->shopper->get('/payments/{payment}', ['payment' => $shown->json('data.payment.id')])->assertOk();

    ($this->deliver)();
    ($this->requestReturn)($order, 'api-only-guest-return');
    $this->shopper->send('POST', '/orders/{order}/received', ['order' => $order])->assertOk();
    $this->shopper->get('/orders/track', query: ['number' => $shown->json('data.number'), 'phone' => '0912345678'])->assertOk();
});

it('khách vãng lai huỷ đơn bằng lý do lấy từ trang đơn', function () {
    [$cart] = ($this->fillCart)();
    $order = ($this->placeOrder)($cart, 'api-only-cancel-1');
    $this->shopper->withToken('X-Vani-Order-Token', $this->accessToken);
    $reason = $this->shopper->get('/orders/{order}', ['order' => $order])->assertOk()->json('data.cancellation_reasons.0.code');

    $this->shopper->send('POST', '/orders/{order}/cancel', ['order' => $order], ['reason_code' => $reason])->assertOk()->assertJsonPath('data.can_cancel', false);
});

it('khách đăng nhập: gộp giỏ vãng lai, đặt hàng, đổi trả bằng Bearer không cần token của đơn (G38)', function () {
    [$cart] = ($this->fillCart)();
    $customer = Cu::account();
    $login = $this->shopper->send('POST', '/auth/login', body: ['email' => $customer->email, 'password' => Cu::PASSWORD, 'cart_id' => $cart])->assertOk();
    $this->shopper->withToken('Authorization', $login->json('meta.token'))->withoutToken('X-Vani-Cart-Token');
    $merged = $this->shopper->get('/me/cart')->assertOk();
    expect($merged->json('data.item_count'))->toBe(2);

    ($this->placeOrder)($merged->json('data.id'), 'api-only-member-1');
    ($this->deliver)();
    // Khách quay lại sau vài ngày: chỉ có phiên đăng nhập, tìm đơn trong tài khoản.
    $order = $this->shopper->get('/me/orders')->assertOk()->json('data.0.id');
    ($this->requestReturn)($order, 'api-only-member-return');
    $this->shopper->get('/me/returns')->assertOk()->assertJsonPath('data.0.order.id', $order);
});

it('ApiOnlyShopper chặn định danh không đến từ response nào', function () {
    expect(fn () => $this->shopper->send('POST', '/products/views', body: ['product_id' => 1]))
        ->toThrow(AssertionFailedError::class, 'product_id');
});
