<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Application\AccountLifecycle;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Returns\Contracts\ReturnRejected;
use Modules\Returns\Contracts\Returns;
use Modules\Returns\Persistence\Models\ReturnAttachment;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Tenancy\Contracts\Settings;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    C::freeShipping();
    C::autoConfirmCod();
    Storage::fake('local');
    ['s' => $this->s] = C::store();
    $this->api = '/api/storefront/v1';
    $created = $this->postJson("{$this->api}/carts")->assertCreated();
    $cartHeaders = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $cart = $created->json('data.id');
    $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 2], $cartHeaders)->assertOk();
    $placed = $this->postJson("{$this->api}/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 600_000]), [...$cartHeaders, 'Idempotency-Key' => "k-{$cart}"])->assertCreated();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        $shipment = Shipment::query()->latest('id')->first();
        $service = app(FulfillmentService::class);
        $service->book($shipment->id, 'T'.$shipment->id);
        foreach ([ShipmentStatus::PickedUp, ShipmentStatus::Delivered] as $status) {
            $service->updateStatus($shipment->id, $status, "test:{$status->value}", 'staff');
        }
    });
    $this->order = Order::query()->withoutGlobalScopes()->latest('id')->first();
    $this->headers = ['X-Vani-Order-Token' => $placed->json('data.access_token')];
    $returnSequence = 0;
    $this->request = function (array $photos) use (&$returnSequence) {
        $returnSequence++;

        return $this->post("{$this->api}/orders/{$this->order->public_id}/returns", [
            'lines' => [['order_line_id' => $this->order->lines()->value('id'), 'quantity' => 1]], 'reason_code' => 'defective', 'photos' => $photos,
        ], [...$this->headers, 'Accept' => 'application/json', 'Idempotency-Key' => 'return-photos-'.str_pad((string) $returnSequence, 4, '0', STR_PAD_LEFT)]);
    };
});

it('khách gửi ảnh cùng yêu cầu: lưu disk riêng tư, link có chữ ký mới xem được; quá 5 ảnh hoặc sai loại thì từ chối trước khi tạo yêu cầu', function () {
    ($this->request)(array_map(fn (int $i) => UploadedFile::fake()->image("anh{$i}.jpg"), range(1, 6)))->assertUnprocessable();
    ($this->request)([UploadedFile::fake()->create('virus.php', 10, 'application/x-php')])->assertUnprocessable();
    expect(ReturnRequest::query()->count())->toBe(0);

    $response = ($this->request)([UploadedFile::fake()->image('loi.jpg'), UploadedFile::fake()->image('loi2.png')])->assertCreated();
    $attachments = $response->json('data.returns.0.attachments');
    expect($attachments)->toHaveCount(2);
    Storage::disk('local')->assertExists(ReturnAttachment::query()->first()->path);

    $this->get($attachments[0]['url'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get(route('returns.attachment', ['attachment' => $attachments[0]['id']]))->assertForbidden();
});

it('không thêm ảnh khi yêu cầu đã xử lý; tổng ảnh không vượt 5', function () {
    ($this->request)([UploadedFile::fake()->image('a.jpg')])->assertCreated();
    $return = ReturnRequest::query()->sole();
    $returns = app(Returns::class);

    expect(fn () => $returns->attachPhotos($this->order->id, $return->public_id, array_map(fn (int $i) => UploadedFile::fake()->image("{$i}.jpg"), range(1, 5)), 'customer'))
        ->toThrow(ReturnRejected::class, '5');

    $return->update(['status' => 'cancelled']);
    expect(fn () => $returns->attachPhotos($this->order->id, $return->public_id, [UploadedFile::fake()->image('b.jpg')], 'customer'))
        ->toThrow(ReturnRejected::class);
});

it('L16: khách gửi thêm ảnh qua Storefront API khi yêu cầu còn mở; đủ 5 ảnh hoặc hàng đã gửi về thì hết nút và bị từ chối', function () {
    ($this->request)([UploadedFile::fake()->image('a.jpg')])->assertCreated();
    $return = ReturnRequest::query()->sole();
    $url = "{$this->api}/orders/{$this->order->public_id}/returns/{$return->public_id}/photos";
    $send = fn (int $count) => $this->post($url, ['photos' => array_map(fn (int $i) => UploadedFile::fake()->image("them{$i}.jpg"), range(1, $count))], [...$this->headers, 'Accept' => 'application/json']);

    $this->post($url, [], [...$this->headers, 'Accept' => 'application/json'])->assertUnprocessable();
    $after = $send(3)->assertOk()->json('data.returns.0');
    expect($after['attachments'])->toHaveCount(4)->and($after['can_add_photos'])->toBeTrue();
    expect($send(1)->assertOk()->json('data.returns.0.can_add_photos'))->toBeFalse();
    $send(1)->assertUnprocessable();

    $return->update(['status' => 'in_transit']);
    expect(ReturnAttachment::query()->count())->toBe(5);
    $this->getJson("{$this->api}/orders/{$this->order->public_id}", $this->headers)->assertJsonPath('data.returns.0.can_add_photos', false);
});

it('L16: ảnh của yêu cầu đã đóng quá 90 ngày bị xoá hằng đêm (file + dòng); yêu cầu còn mở hoặc mới đóng giữ nguyên', function () {
    ($this->request)([UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')])->assertCreated();
    $old = ReturnRequest::query()->sole();
    $paths = ReturnAttachment::query()->pluck('path')->all();
    $old->update(['status' => 'rejected']);
    ReturnRequest::query()->whereKey($old->id)->update(['updated_at' => now()->subDays(91)]);
    // Admin đặt giữ 120 ngày → chưa xoá; về mặc định 90 ngày → xoá.
    app(Settings::class)->set('core', 'returns.attachments_retention_days', 120);
    $this->artisan('vani:returns:purge-attachments')->assertSuccessful();
    expect(ReturnAttachment::query()->count())->toBe(2);
    app(Settings::class)->forget('core', 'returns.attachments_retention_days');

    $this->artisan('vani:returns:purge-attachments')->expectsOutputToContain('Đã xoá 2 ảnh')->assertSuccessful();
    expect(ReturnAttachment::query()->count())->toBe(0)->and(ReturnRequest::query()->count())->toBe(1);
    foreach ($paths as $path) {
        Storage::disk('local')->assertMissing($path);
    }

    // Mới đóng (30 ngày) và còn mở: không xoá.
    ($this->request)([UploadedFile::fake()->image('c.jpg')])->assertCreated();
    ReturnRequest::query()->latest('id')->first()->update(['status' => 'resolved', 'resolved_at' => now()->subDays(30)]);
    $this->artisan('vani:returns:purge-attachments')->assertSuccessful();
    expect(ReturnAttachment::query()->count())->toBe(1);
});

it('L16: khách bị ẩn danh hoá → ảnh đổi trả của mọi đơn của khách bị xoá ngay', function () {
    ($this->request)([UploadedFile::fake()->image('a.jpg')])->assertCreated();
    $path = ReturnAttachment::query()->value('path');
    expect($this->order->customer_id)->not->toBeNull();

    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(AccountLifecycle::class)->anonymize((int) $this->order->customer_id, 'staff'));

    expect(ReturnAttachment::query()->count())->toBe(0)->and(ReturnRequest::query()->count())->toBe(1);
    Storage::disk('local')->assertMissing($path);
});
