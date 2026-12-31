<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Contracts\Notifier;
use Modules\Notification\Persistence\Models\NotificationLog;
use Modules\Ordering\Tests\Feature\OrderEditHelpers as H;
use Modules\Returns\Contracts\Returns;
use Symfony\Component\Mime\Email;

require_once __DIR__.'/../../../Ordering/Tests/Feature/OrderEditHelpers.php';

/*
| Email về đơn hiện ảnh món lúc đặt cạnh tên món (notification §2); mẫu tin và bản chữ không có ảnh.
*/

beforeEach(function () {
    Storage::fake('public');
    H::prepare($this);
    $this->photo = function (): void {
        T::seed(function (): void {
            $media = app(MediaLibrary::class)->store(UploadedFile::fake()->image('dam.jpg', 800, 1200));
            $this->s->product->commonImages()->create(['media_id' => $media->id, 'role' => 'gallery', 'position' => 1]);
        });
    };
    $this->last = fn (): Email => collect(Mail::mailer('array')->getSymfonyTransport()->messages()->all())->last()->getOriginalMessage();
    $this->thumbnail = '/<img src="(https?:\/\/[^"]+)" alt="" width="56"/';
});

it('đặt đơn: ảnh nằm cạnh đúng món, món không ảnh để trống ô ảnh; bản chữ không có link ảnh', function () {
    ($this->photo)();
    $order = ($this->place)();
    $image = (string) $order->lines()->value('image_url');
    expect($image)->not->toBe('')
        ->and(($this->last)()->getHtmlBody())->toMatch($this->thumbnail)->toContain('1 × Đầm lụa')
        ->and(($this->last)()->getTextBody())->toContain('- 1 × Đầm lụa')->not->toContain($image);

    $skirt = H::product($this, 'Chân váy', 200_000);
    ($this->add)($order, [$skirt->id => 1], 530_000)->assertSessionHasNoErrors();

    $html = ($this->last)()->getHtmlBody();
    expect(NotificationLog::query()->latest('id')->value('type'))->toBe('order_updated')
        ->and(preg_match_all($this->thumbnail, $html))->toBe(1)
        ->and(substr_count($html, '<td width="68"'))->toBe(2)
        ->and(strpos($html, 'width="56"'))->toBeLessThan(strpos($html, '1 × Đầm lụa'));
});

it('kiện hàng và yêu cầu trả hàng cũng có ảnh của món', function () {
    ($this->photo)();
    $order = ($this->place)([], 2);
    ($this->system)(fn () => app(FulfillmentService::class)->split(($this->shipment)($order)->id, [$order->lines()->value('id') => 1]));
    ($this->system)(function () use ($order): void {
        foreach (Shipment::query()->where('order_id', $order->id)->pluck('id') as $id) {
            app(FulfillmentService::class)->book($id, "T{$id}");
            foreach (['picked_up', 'delivered'] as $status) {
                app(FulfillmentService::class)->updateStatus($id, ShipmentStatus::from($status), "{$id}:{$status}", 'staff');
                if ($status === 'picked_up') {
                    expect(($this->last)()->getHtmlBody())->toMatch($this->thumbnail)->toContain('1 × Đầm lụa');
                }
            }
        }
        app(Returns::class)->request($order->id, [(int) $order->lines()->value('id') => 1], 'wrong_size', null, 'customer');
    });

    expect(NotificationLog::query()->latest('id')->value('type'))->toBe('return_requested')
        ->and(($this->last)()->getHtmlBody())->toMatch($this->thumbnail);
});

it('sản phẩm không có ảnh: danh sách không chừa ô ảnh', function () {
    ($this->place)();

    expect(($this->last)()->getHtmlBody())->toContain('1 × Đầm lụa')->not->toContain('<img')->not->toContain('<td width="68"');
});

it('URL ảnh do bên gửi tin đưa vào được escape và chỉ gắn vào dòng trùng nội dung', function () {
    app(Notifier::class)->notify(new NotificationRequest('order_placed', 'images:1', new Recipient(email: 'lan@example.com'), ['items' => '- 1 × Áo'],
        itemImages: ['1 × Áo' => 'https://cdn.test/a.jpg"onerror="x', '1 × Quần' => 'https://cdn.test/b.jpg']));

    expect(($this->last)()->getHtmlBody())->toContain('https://cdn.test/a.jpg&quot;onerror=&quot;x')->not->toContain('b.jpg');
});
