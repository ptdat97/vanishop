<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Tests\Support\JsonSchemaSubset;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| GET /me/returns: yêu cầu đổi/trả gộp từ mọi đơn của khách đăng nhập.
*/

beforeEach(function () {
    C::freeShipping();
    C::autoConfirmCod();
    Storage::fake('local');
    H::fakeOtp();
    ['s' => $this->s] = C::store();
    $sequence = 0;

    // Đơn 2 × S đã giao của khách đang giữ `$auth`.
    $this->deliveredOrder = function (array $auth) use (&$sequence): Order {
        $cart = $this->getJson(H::API.'/me/cart', $auth)->assertOk()->json('data.id');
        $this->postJson(H::API."/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 2], $auth)->assertOk();
        $this->postJson(H::API."/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 600_000]), [...$auth, 'Idempotency-Key' => 'me-returns-order-'.(++$sequence)])->assertCreated();
        app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
            $shipment = Shipment::query()->latest('id')->first();
            $service = app(FulfillmentService::class);
            $service->book($shipment->id, 'T'.$shipment->id);
            foreach ([ShipmentStatus::PickedUp, ShipmentStatus::Delivered] as $status) {
                $service->updateStatus($shipment->id, $status, "test:{$status->value}", 'staff');
            }
        });

        return Order::query()->latest('id')->firstOrFail();
    };
    $this->requestReturn = function (Order $order, array $auth) use (&$sequence): TestResponse {
        return $this->post(H::API."/orders/{$order->public_id}/returns", [
            'lines' => [['order_line_id' => $order->lines()->value('id'), 'quantity' => 1]], 'reason_code' => 'defective', 'photos' => [UploadedFile::fake()->image('loi.jpg')],
        ], [...$auth, 'Accept' => 'application/json', 'Idempotency-Key' => 'me-returns-request-'.(++$sequence)])->assertCreated();
    };
});

it('khách thấy yêu cầu đổi trả của mọi đơn, mới nhất trước, cùng dữ liệu với chi tiết đơn', function () {
    $auth = H::auth(H::login($this));
    $first = ($this->deliveredOrder)($auth);
    ($this->requestReturn)($first, $auth);
    $second = ($this->deliveredOrder)($auth);
    ($this->requestReturn)($second, $auth);

    $response = $this->getJson(H::API.'/me/returns', $auth)->assertOk()->assertJsonPath('meta', ['page' => 1, 'per_page' => 10, 'total' => 2]);

    expect(JsonSchemaSubset::validate($response->json(), base_path('docs/api/schemas/storefront/responses/returns-page.json'), closed: true))->toBe([])
        ->and($response->json('data.*.order'))->toBe([
            ['id' => $second->public_id, 'number' => $second->number],
            ['id' => $first->public_id, 'number' => $first->number],
        ])
        ->and($response->json('data.0.id'))->toBe(ReturnRequest::query()->where('order_id', $second->id)->value('public_id'))
        ->and($response->json('data.0.refund.amount'))->toBe(300_000)
        ->and($response->json('data.0.attachments'))->toHaveCount(1);

    $this->freezeTime();
    expect($this->getJson(H::API.'/me/returns', $auth)->json('data.0'))->toBe($this->getJson(H::API."/me/orders/{$second->public_id}", $auth)->json('data.returns.0'));
});

it('phân trang theo per_page; tham số sai bị từ chối', function () {
    $auth = H::auth(H::login($this));
    $order = ($this->deliveredOrder)($auth);
    ($this->requestReturn)($order, $auth);
    ($this->requestReturn)($order, $auth);

    $this->getJson(H::API.'/me/returns?per_page=1&page=2', $auth)->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.number', "{$order->number}-R1")->assertJsonPath('meta', ['page' => 2, 'per_page' => 1, 'total' => 2]);
    $this->getJson(H::API.'/me/returns?page=0', $auth)->assertUnprocessable()->assertJsonPath('error.code', 'validation.failed');
    $this->getJson(H::API.'/me/returns?per_page=51', $auth)->assertUnprocessable();
});

it('không đăng nhập thì 401; khách khác không thấy yêu cầu của người này', function () {
    $auth = H::auth(H::login($this));
    ($this->requestReturn)(($this->deliveredOrder)($auth), $auth);
    app('auth')->forgetGuards();

    $this->getJson(H::API.'/me/returns')->assertUnauthorized();
    $other = H::auth(H::login($this, '0987654321'));
    $this->getJson(H::API.'/me/returns', $other)->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.total', 0);
});

it('số truy vấn không tăng theo số yêu cầu đổi trả', function () {
    $auth = H::auth(H::login($this));
    $count = function () use ($auth): int {
        app()->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(H::API.'/me/returns', $auth)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    ($this->requestReturn)(($this->deliveredOrder)($auth), $auth);
    $count();
    $one = $count();
    $order = ($this->deliveredOrder)($auth);
    ($this->requestReturn)($order, $auth);
    ($this->requestReturn)($order, $auth);

    expect($count())->toBe($one);
});
