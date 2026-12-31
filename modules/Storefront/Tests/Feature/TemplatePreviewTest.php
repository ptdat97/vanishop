<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Notification\Contracts\Data\NotificationType;
use Modules\Notification\Contracts\NotificationCatalog;
use Modules\Notification\Persistence\Models\NotificationLog;
use Modules\Notification\Persistence\Models\NotificationTemplate;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Admin → Thông báo → Mẫu tin → Xem trước: dựng mẫu đang soạn bằng dữ liệu mẫu trong khung email của cửa hàng.
*/

beforeEach(function () {
    Storage::fake('public');
    $this->s = C::store()['s'];
    T::seed(function (): void {
        $media = app(MediaLibrary::class)->store(UploadedFile::fake()->image('dam.jpg', 800, 1200));
        $this->s->product->commonImages()->create(['media_id' => $media->id, 'role' => 'gallery', 'position' => 1]);
    });
    $this->actingAs(T::staff(['admin.access', 'notifications.view', 'notifications.manage']), 'staff');
    $this->preview = fn (array $data) => $this->postJson('/admin/notifications/templates/preview', ['type' => 'order_placed', 'channel' => 'mail', 'locale' => 'vi', 'subject' => 'Đơn {{ order_number }}', ...$data]);
});

it('email: tiêu đề và nội dung điền dữ liệu mẫu, khung cửa hàng, ảnh sản phẩm đang bán; không gửi và không ghi nhật ký', function () {
    $preview = ($this->preview)(['body' => "Chào {{ customer_name }}\n{{ items }}\nXem đơn: {{ order_url }}"])->assertOk()
        ->assertJsonPath('subject', 'Đơn VN0000123')->assertJsonPath('unknown', []);

    expect($preview->json('text'))->toContain("Chào Nguyễn Thị Lan\n- 1 × Đầm lụa")
        ->and($preview->json('html'))->toContain('>Xem đơn</a>')->toMatch('/<img src="https?:[^"]+" alt="" width="56"/')
        ->and(NotificationLog::query()->count())->toBe(0)
        ->and(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(0);
});

it('mẫu mặc định của mọi loại tin Core: mọi biến có dữ liệu mẫu theo ngôn ngữ của mẫu', function (string $locale) {
    $templates = NotificationTemplate::query()->where('locale', $locale)->get();
    expect($templates)->toHaveCount(20);
    foreach ($templates as $template) {
        $preview = ($this->preview)($template->only(['type', 'channel', 'locale', 'subject', 'body']))->assertOk()->json();
        expect($preview['unknown'])->toBe([], $template->type)
            ->and($preview['subject'].$preview['text'])->not->toMatch('/\[[a-z_]+\]|\{\{/')
            ->and($preview['html'])->toContain("<html lang=\"{$locale}\">");
    }
    expect(app()->getLocale())->toBe('vi');
})->with(['vi', 'en']);

it('biến gõ sai để trống như khi gửi thật và được báo; biến của plugin chưa có dữ liệu mẫu hiện tên biến', function () {
    ($this->preview)(['body' => 'Đơn {{ ordr_number }}.'])->assertOk()->assertJsonPath('text', 'Đơn .')->assertJsonPath('unknown', ['ordr_number']);

    app(NotificationCatalog::class)->define(new NotificationType('plugin_points', 'Điểm', ['customer_name', 'points', 'points_url']));
    $preview = ($this->preview)(['type' => 'plugin_points', 'subject' => 'x', 'body' => "{{ points }}\nXem điểm: {{ points_url }}"])->assertOk()->assertJsonPath('unknown', []);
    expect($preview->json('text'))->toStartWith("[points]\nXem điểm: http");
});

it('email báo nhân viên không có ảnh món, đúng như tin gửi thật', function () {
    expect(($this->preview)(['type' => 'staff_order_placed', 'body' => '{{ items }}'])->json('html'))->toContain('1 × Đầm lụa')->not->toContain('width="56"');
});

it('kênh khác email: chữ và tham số của kênh, không có khung HTML', function () {
    ($this->preview)(['channel' => 'sms', 'body' => null, 'meta' => ['params' => ['code' => '{{ order_number }}', 'x' => '{{ la }}']]])->assertOk()
        ->assertJsonPath('html', null)->assertJsonPath('meta.params.code', 'VN0000123')->assertJsonPath('unknown', ['la']);
});

it('cửa hàng chưa có sản phẩm vẫn xem trước được; chữ trong mẫu được escape', function () {
    T::seed(fn () => $this->s->product->update(['status' => 'draft']));

    expect(($this->preview)(['body' => "{{ items }}\n<script>alert(1)</script>"])->assertOk()->json('html'))->toContain('1 × Đầm lụa (M)')->not->toContain('<script>');
});

it('chỉ người sửa được mẫu mới xem trước', function () {
    $this->actingAs(T::staff(['admin.access', 'notifications.view']), 'staff');

    ($this->preview)(['body' => 'x'])->assertForbidden();
});
