<?php

use Illuminate\Support\Facades\DB;
use Modules\Customer\Application\OtpService;
use Modules\Customer\Contracts\CustomerRejected;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Customer\Tests\Feature\Fixtures\FakeOtpSender;
use Modules\Extension\Contracts\Extensions;
use Modules\Shared\Contracts\Data\OtpPurpose;
use Modules\Shared\Contracts\Data\OtpRecipient;
use Modules\Shared\Contracts\OtpDeliveryFailed;
use Modules\Shared\Contracts\OtpSender;

require_once __DIR__.'/CustomerTestHelpers.php';

/*
| Khung OTP của Core (OtpSender): dùng cho xác minh đăng ký và mã xoá tài khoản; plugin chỉ thêm kênh gửi.
*/

beforeEach(function () {
    H::fakeOtp();
    $this->phone = '+84912345678';
    $this->request = fn () => app(OtpService::class)->requestToPhone($this->phone, OtpPurpose::Register, '203.0.113.7');
    $this->verify = fn (string $code) => app(OtpService::class)->verify($this->phone, OtpPurpose::Register, $code);
    $this->errorOf = function (Closure $call): ?string {
        try {
            $call();
        } catch (CustomerRejected $exception) {
            return $exception->errorCode();
        }

        return null;
    };
});

it('nhập sai 5 lần thì mã bị huỷ (chống dò mã); mã đúng chỉ dùng một lần', function () {
    $this->useArrayCache(); // travel() vượt TTL: Redis tính TTL theo đồng hồ thật
    ($this->request)();
    $code = FakeOtpSender::$codes[$this->phone.'|register'];
    foreach (range(1, 5) as $ignored) {
        expect(($this->errorOf)(fn () => ($this->verify)($code === '000000' ? '111111' : '000000')))->toBe('customer.otp_invalid');
    }
    expect(($this->errorOf)(fn () => ($this->verify)($code)))->toBe('customer.otp_invalid');

    $this->travel(61)->seconds();
    ($this->request)();
    $code = FakeOtpSender::$codes[$this->phone.'|register'];
    expect(($this->errorOf)(fn () => ($this->verify)($code)))->toBeNull()
        ->and(($this->errorOf)(fn () => ($this->verify)($code)))->toBe('customer.otp_invalid');
});

it('xin mã mới quá sớm hoặc quá 3 lần cho một SĐT → otp_rate_limited; không có kênh gửi → otp_unavailable', function () {
    $this->useArrayCache(); // travel() vượt TTL: Redis tính TTL theo đồng hồ thật
    ($this->request)();
    expect(($this->errorOf)($this->request))->toBe('customer.otp_rate_limited');
    foreach (range(1, 2) as $ignored) {
        $this->travel(61)->seconds();
        ($this->request)();
    }
    $this->travel(61)->seconds();
    expect(($this->errorOf)($this->request))->toBe('customer.otp_rate_limited');

    FakeOtpSender::$available = false;
    $this->phone = '+84987654321';
    expect(($this->errorOf)($this->request))->toBe('customer.otp_unavailable');
});

it('kênh ưu tiên gửi lỗi → chuyển sang kênh kế tiếp', function () {
    $failing = new class implements OtpSender
    {
        public function channel(): string
        {
            return 'loi';
        }

        public function priority(): int
        {
            return 200;
        }

        public function isAvailable(OtpRecipient $recipient): bool
        {
            return true;
        }

        public function send(OtpRecipient $recipient, string $code, OtpPurpose $purpose): ?string
        {
            throw new OtpDeliveryFailed('nhà cung cấp lỗi');
        }
    };
    app()->instance($failing::class, $failing);
    app(Extensions::class)->tag([$failing::class], OtpSender::TAG);

    expect(($this->request)()->channel)->toBe('sms')
        ->and(DB::table('otp_challenges')->value('channel'))->toBe('sms');
});
