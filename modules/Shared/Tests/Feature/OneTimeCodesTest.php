<?php

use Illuminate\Cache\RateLimiter;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter as RateLimiterFacade;
use Modules\Shared\Contracts\Data\OtpAudience;
use Modules\Shared\Contracts\Data\OtpIssued;
use Modules\Shared\Contracts\Data\OtpPurpose;
use Modules\Shared\Contracts\Data\OtpRecipient;
use Modules\Shared\Contracts\Data\OtpRequest;
use Modules\Shared\Contracts\OneTimeCodes;
use Modules\Shared\Contracts\OtpDeliveryFailed;
use Modules\Shared\Contracts\OtpRejected;
use Modules\Shared\Contracts\OtpSender;
use Modules\Shared\Contracts\OtpSenders;
use Modules\Shared\Persistence\Models\OtpChallenge;

/*
| Khung mã một lần dùng chung cho khách và nhân viên: mã gắn với đúng nhóm, việc, số và lần xác thực.
*/

beforeEach(function () {
    $this->sender = new class implements OtpSender
    {
        public string $code = '';

        public bool $fails = false;

        /** @var (Closure(string): void)|null */
        public ?Closure $whileSending = null;

        public function channel(): string
        {
            return 'fake';
        }

        public function priority(): int
        {
            return 1;
        }

        public function isAvailable(OtpRecipient $recipient): bool
        {
            return $recipient->phone !== '';
        }

        public function send(OtpRecipient $recipient, string $code, OtpPurpose $purpose): ?string
        {
            $this->code = $code;
            if ($this->fails) {
                throw new OtpDeliveryFailed('nhà cung cấp hết thời gian chờ');
            }
            ($this->whileSending ?? fn () => null)($code);

            return 'ref-1';
        }
    };
    $sender = $this->sender;
    app()->instance(OtpSenders::class, new class($sender) implements OtpSenders
    {
        public function __construct(private readonly OtpSender $sender) {}

        public function active(): array
        {
            return [$this->sender];
        }
    });
    $this->codes = app(OneTimeCodes::class);
    $this->issue = fn (string $phone = '+84912345678', OtpAudience $audience = OtpAudience::Customer, OtpPurpose $purpose = OtpPurpose::Login, string $ip = '203.0.113.7'): OtpIssued => $this->codes
        ->issue(new OtpRequest($audience, $purpose, $phone, new OtpRecipient($phone), $ip));
    $this->errorOf = function (Closure $call): ?string {
        try {
            $call();
        } catch (OtpRejected $rejected) {
            return $rejected->errorCode();
        }

        return null;
    };
});

it('mã chỉ dùng được cho đúng nhóm tài khoản, đúng việc, đúng lần xác thực và một lần', function () {
    $customer = ($this->issue)();
    $code = $this->sender->code;
    $other = ($this->issue)('+84987654321');

    expect(($this->errorOf)(fn () => $this->codes->verifyChallenge(OtpAudience::Staff, OtpPurpose::Login, $customer->challengeId, $code)))->toBe(OtpRejected::INVALID)
        ->and(($this->errorOf)(fn () => $this->codes->verifyChallenge(OtpAudience::Customer, OtpPurpose::VerifyPhone, $customer->challengeId, $code)))->toBe(OtpRejected::INVALID)
        ->and(($this->errorOf)(fn () => $this->codes->verify(OtpAudience::Staff, OtpPurpose::Login, '+84912345678', $code)))->toBe(OtpRejected::INVALID);
    if ($code !== $this->sender->code) {
        expect(($this->errorOf)(fn () => $this->codes->verifyChallenge(OtpAudience::Customer, OtpPurpose::Login, $other->challengeId, $code)))->toBe(OtpRejected::INVALID);
    }

    expect($this->codes->verifyChallenge(OtpAudience::Customer, OtpPurpose::Login, $customer->challengeId, $code))->toBe('+84912345678')
        ->and(($this->errorOf)(fn () => $this->codes->verifyChallenge(OtpAudience::Customer, OtpPurpose::Login, $customer->challengeId, $code)))->toBe(OtpRejected::INVALID)
        ->and(OtpChallenge::query()->where('public_id', $customer->challengeId)->sole()->status)->toBe(OtpChallenge::VERIFIED);
});

it('chép băm sang dòng của số khác cũng không dùng được mã', function () {
    ($this->issue)();
    $code = $this->sender->code;
    $stolen = OtpChallenge::query()->sole()->code_hash;
    $victim = ($this->issue)('+84987654321');
    OtpChallenge::query()->where('public_id', $victim->challengeId)->update(['code_hash' => $stolen]);

    expect(($this->errorOf)(fn () => $this->codes->verifyChallenge(OtpAudience::Customer, OtpPurpose::Login, $victim->challengeId, $code)))->toBe(OtpRejected::INVALID);
});

it('phải đợi 60 giây mới xin được mã mới; mã mới làm mã cũ hết dùng được', function () {
    $this->useArrayCache(); // travel() vượt TTL: Redis tính TTL theo đồng hồ thật
    $first = ($this->issue)();
    $oldCode = $this->sender->code;
    expect($first->resendIn)->toBe(60)
        ->and(($this->errorOf)($this->issue))->toBe(OtpRejected::RATE_LIMITED);

    $this->travel(61)->seconds();
    $second = ($this->issue)();
    expect(($this->errorOf)(fn () => $this->codes->verifyChallenge(OtpAudience::Customer, OtpPurpose::Login, $first->challengeId, $oldCode)))->toBe(OtpRejected::INVALID)
        ->and(OtpChallenge::query()->where('public_id', $second->challengeId)->sole()->resend_count)->toBe(1)
        ->and($this->codes->verifyChallenge(OtpAudience::Customer, OtpPurpose::Login, $second->challengeId, $this->sender->code))->toBe('+84912345678');
});

it('giới hạn theo IP dù đổi số; nhân viên bị giới hạn chặt hơn khách', function () {
    $this->useArrayCache(); // travel() vượt TTL: Redis tính TTL theo đồng hồ thật
    app()->forgetInstance(RateLimiter::class); // dựng lúc boot nên còn giữ store cũ
    RateLimiterFacade::clearResolvedInstance(RateLimiter::class);
    foreach (range(1, 10) as $n) {
        ($this->issue)('+8491234560'.$n % 10);
    }
    expect(($this->errorOf)(fn () => ($this->issue)('+84987654321')))->toBe(OtpRejected::RATE_LIMITED);

    foreach (range(1, 20) as $n) {
        ($this->issue)('+8491234560'.$n, OtpAudience::Staff);
    }
    expect(($this->errorOf)(fn () => ($this->issue)('+84987654321', OtpAudience::Staff)))->toBe(OtpRejected::RATE_LIMITED);

    $this->travel(2)->hours();
    $staff = ($this->issue)('+84912345678', OtpAudience::Staff);
    $code = $this->sender->code;
    foreach (range(1, 3) as $ignored) {
        ($this->errorOf)(fn () => $this->codes->verifyChallenge(OtpAudience::Staff, OtpPurpose::Login, $staff->challengeId, $code === '000000' ? '111111' : '000000'));
    }
    expect(OtpChallenge::query()->where('public_id', $staff->challengeId)->sole()->status)->toBe(OtpChallenge::LOCKED)
        ->and(($this->errorOf)(fn () => $this->codes->verifyChallenge(OtpAudience::Staff, OtpPurpose::Login, $staff->challengeId, $code)))->toBe(OtpRejected::INVALID);
});

it('mã hết hạn sau 5 phút', function () {
    $issued = ($this->issue)();
    $this->travel(301)->seconds();
    expect(($this->errorOf)(fn () => $this->codes->verifyChallenge(OtpAudience::Customer, OtpPurpose::Login, $issued->challengeId, $this->sender->code)))->toBe(OtpRejected::INVALID)
        ->and(OtpChallenge::query()->sole()->status)->toBe(OtpChallenge::EXPIRED);
    $this->artisan('model:prune')->assertSuccessful();
    expect(OtpChallenge::query()->count())->toBe(0);
});

it('không gửi được → báo lỗi, không phải đợi để thử lại; mã không nằm trong log hay database', function () {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message.json_encode($event->context);
    });
    $this->sender->fails = true;
    expect(($this->errorOf)($this->issue))->toBe(OtpRejected::UNAVAILABLE)
        ->and(OtpChallenge::query()->sole()->status)->toBe(OtpChallenge::FAILED);
    $failedCode = $this->sender->code;

    $this->sender->fails = false;
    ($this->issue)();
    expect($logged)->not->toBeEmpty()
        ->and(implode(' ', $logged))->not->toContain($failedCode)->not->toContain($this->sender->code)
        ->and(json_encode(OtpChallenge::query()->get()->map->getAttributes()))->not->toContain("\"{$this->sender->code}\"");
});

it('khách nhập mã trước khi kênh trả lời: trạng thái đã xác thực không bị kéo về đã gửi', function () {
    $this->sender->whileSending = fn (string $code) => $this->codes->verify(OtpAudience::Customer, OtpPurpose::Login, '+84912345678', $code);
    ($this->issue)();

    $challenge = OtpChallenge::query()->sole();
    expect($challenge->status)->toBe(OtpChallenge::VERIFIED)->and($challenge->provider_reference)->toBe('ref-1');
});
