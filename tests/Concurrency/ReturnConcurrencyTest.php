<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Cart\Contracts\Carts;
use Modules\Checkout\Contracts\Checkout;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Returns\Contracts\ReturnRejected;
use Modules\Returns\Contracts\Returns;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Tests\Support\KeepsReferenceData;

/*
| Khách bấm gửi yêu cầu trả nhiều lần/nhiều thiết bị cùng lúc → tổng trả không vượt số đã giao (khoá dòng đơn).
| Gửi thêm ảnh từ nhiều thiết bị cùng lúc → không vượt số ảnh tối đa của yêu cầu (khoá dòng yêu cầu, L81).
*/

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

uses(DatabaseTruncation::class, KeepsReferenceData::class)->group('concurrency');

beforeEach(function () {
    C::autoConfirmCod();
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Concurrency test cần MySQL (SQLite in-memory không chia sẻ giữa tiến trình).');
    }
});

/**
 * @return list<Closure>
 */
function returnTasks(int $count, int $orderId, int $lineId): array
{
    $tasks = [];
    for ($i = 0; $i < $count; $i++) {
        $tasks[] = static function () use ($orderId, $lineId): string {
            try {
                app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(Returns::class)->request($orderId, [$lineId => 2], 'wrong_size', null, 'customer'));

                return 'ok';
            } catch (ReturnRejected $exception) {
                return $exception->errorCode();
            }
        };
    }

    return $tasks;
}

function deliveredOrderForReturn(): void
{
    C::freeShipping();
    ['s' => $variant] = C::store();
    app(CurrentContext::class)->set(new ContextScope(Actor::guest(), 'vi'));
    $key = app(Carts::class)->create('VND')->key;
    app(Carts::class)->addLine($key, $variant->id, 2);
    $payload = C::orderPayload();
    app(Checkout::class)->placeOrder(new CheckoutRequest($key, $payload['contact'], $payload['shipping_address'], 'standard', 'cod', [], null, 600_000), 'return-concurrency-key');

    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        $shipment = Shipment::query()->sole();
        $service = app(FulfillmentService::class);
        $service->book($shipment->id, 'T1');
        $service->updateStatus($shipment->id, ShipmentStatus::PickedUp, 'e1', 'staff');
        $service->updateStatus($shipment->id, ShipmentStatus::Delivered, 'e2', 'staff');
    });
}

it('4 yêu cầu trả toàn bộ gửi cùng lúc → chỉ một được tạo', function () {
    deliveredOrderForReturn();

    $results = Concurrency::driver('process')->run(returnTasks(4, (int) DB::table('orders')->value('id'), (int) DB::table('order_lines')->value('id')));

    expect(array_count_values($results))->toEqualCanonicalizing(['ok' => 1, 'return.quantity_exceeded' => 3])
        ->and((int) DB::table('return_lines')->sum('quantity'))->toBe(2);
});

/**
 * Đĩa giả do tiến trình cha dựng một lần: `Storage::fake` dọn thư mục dùng chung, gọi ở nhiều tiến trình cùng lúc thì lỗi.
 *
 * @return list<Closure>
 */
function returnPhotoTasks(int $count, int $orderId, string $returnPublicId, string $diskRoot): array
{
    $tasks = [];
    for ($i = 0; $i < $count; $i++) {
        $tasks[] = static function () use ($orderId, $returnPublicId, $diskRoot): string {
            config(['filesystems.disks.local.root' => $diskRoot]);
            $photos = [];
            foreach ([1, 2] as $n) {
                $path = tempnam(sys_get_temp_dir(), 'vani-photo');
                file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
                $photos[] = new UploadedFile($path, "photo-{$n}.png", 'image/png', null, true);
            }
            try {
                app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(Returns::class)->attachPhotos($orderId, $returnPublicId, $photos, 'customer'));

                return 'ok';
            } catch (ReturnRejected $exception) {
                return $exception->errorCode();
            }
        };
    }

    return $tasks;
}

it('4 thiết bị cùng gửi thêm 2 ảnh cho một yêu cầu → tổng ảnh không vượt tối đa (L81)', function () {
    $disk = Storage::fake('local');
    deliveredOrderForReturn();
    $orderId = (int) DB::table('orders')->value('id');
    $return = app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(Returns::class)->request($orderId, [(int) DB::table('order_lines')->value('id') => 1], 'wrong_size', null, 'customer'));

    $results = Concurrency::driver('process')->run(returnPhotoTasks(4, $orderId, $return->publicId, $disk->path('')));

    expect(array_count_values($results)['ok'] ?? 0)->toBe(2)
        ->and((int) DB::table('return_attachments')->count())->toBe(4)
        ->and((int) DB::table('return_attachments')->count())->toBeLessThanOrEqual(Returns::MAX_ATTACHMENTS)
        // Ảnh của lượt bị từ chối không nằm lại trên đĩa.
        ->and($disk->allFiles('returns'))->toHaveCount(4);
});
