<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Contracts\Notifier;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Application\Theme\ThemeSettings;
use Symfony\Component\Mime\Email;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Email chỉ có chữ được thêm bản HTML theo giao diện cửa hàng lúc gửi (notification §2); bản chữ giữ nguyên.
*/

beforeEach(function () {
    $this->last = fn (): Email => collect(Mail::mailer('array')->getSymfonyTransport()->messages()->all())->last()->getOriginalMessage();
    $this->send = function (string $text): Email {
        Mail::raw($text, fn (Message $mail) => $mail->to('khach@example.com')->subject('Xin chào'));

        return ($this->last)();
    };
});

it('email có đủ hai bản: chữ như cũ, HTML có tên cửa hàng, nút theo màu của cửa hàng và liên hệ ở cuối', function () {
    config(['app.name' => 'Cửa hàng Lan']);
    app(Settings::class)->set('core', 'theme.tokens', json_encode(['color-primary' => '#0f766e', 'radius' => '4px']));
    app(ThemeSettings::class)->save(['footer' => ['contact_phone' => '0901 234 567', 'contact_address' => ['vi' => "12 Lê Lợi\nQuận 1"]]]);
    $text = "Chào Lan,\n- 1 × Đầm lụa\nXem đơn: ".url('/tra-cuu-don');

    $mail = ($this->send)($text);

    expect($mail->getTextBody())->toBe($text)
        ->and($mail->getHtmlBody())->toContain('Cửa hàng Lan', '>Xem đơn</a>', 'href="'.url('/tra-cuu-don').'"', 'background-color:#0f766e', 'border-radius:4px', '0901 234 567', "12 Lê Lợi<br />\nQuận 1", '1 × Đầm lụa')
        ->not->toContain('<img');
});

it('logo cửa hàng: URL tuyệt đối, tên cửa hàng là chữ thay ảnh', function () {
    Storage::fake('public');
    $logo = T::seed(fn () => app(MediaLibrary::class)->store(UploadedFile::fake()->image('logo.png', 600, 180)));
    app(Settings::class)->set('core', 'storefront.logo', $logo->id);

    expect(($this->send)('Chào')->getHtmlBody())->toMatch('/<img src="https?:\/\/[^"]+" alt="'.preg_quote((string) config('app.name'), '/').'"/');
});

it('màu chính sáng thì chữ trên nút tối; token không phải mã hex thì dùng màu mặc định', function (string $color, string $background, string $foreground) {
    app(Settings::class)->set('core', 'theme.tokens', json_encode(['color-primary' => $color]));

    expect(($this->send)('Xem: '.url('/'))->getHtmlBody())->toContain("background-color:{$background}", "text-decoration:none;color:{$foreground}");
})->with([['#fde68a', '#fde68a', '#181816'], ['#123', '#123', '#ffffff'], ['rgb(1 2 3)', '#181816', '#ffffff']]);

it('chữ khách nhập được escape', function () {
    expect(($this->send)("Khách: <img src=x onerror=alert(1)>\n- <b>Đầm</b>")->getHtmlBody())
        ->not->toContain('<img src=x')->not->toContain('<b>')->toContain('&lt;b&gt;Đầm');
});

it('email đã có HTML thì giữ nguyên', function () {
    Mail::html('<p>Của tôi</p>', fn (Message $mail) => $mail->to('khach@example.com')->subject('Xin chào'));

    expect(($this->last)()->getHtmlBody())->toBe('<p>Của tôi</p>');
});

it('dựng HTML lỗi vẫn gửi bản chữ và báo lỗi', function () {
    Exceptions::fake();
    view()->replaceNamespace('storefront', [base_path('khong-ton-tai')]);

    $mail = ($this->send)('Mã xác thực của bạn là 123456');

    expect($mail->getTextBody())->toContain('123456')->and($mail->getHtmlBody())->toBeNull();
    Exceptions::assertReported(InvalidArgumentException::class);
});

it('tin gửi khách qua hàng đợi: khung email theo ngôn ngữ người nhận, xong trả lại ngôn ngữ của worker', function () {
    C::store();
    app(ThemeSettings::class)->save(['footer' => ['contact_address' => ['vi' => '12 Lê Lợi, Quận 1', 'en' => '12 Le Loi, District 1']]]);

    app(Notifier::class)->notify(new NotificationRequest('order_cancelled', 'mail-theme-en', new Recipient(email: 'lan@example.com', locale: 'en'), ['order_number' => 'VN1', 'order_url' => url('/en/track')]));

    expect(($this->last)()->getHtmlBody())->toContain('<html lang="en">', '12 Le Loi, District 1')->not->toContain('12 Lê Lợi')
        ->and(app()->getLocale())->toBe('vi');
});
