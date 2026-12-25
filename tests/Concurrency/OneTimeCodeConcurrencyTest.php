<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Modules\Customer\Application\AuthService;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Customer\Tests\Feature\Fixtures\FakeOtpSender;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\BusinessRuleViolation;
use Modules\Shared\Persistence\Models\OtpChallenge;
use Tests\Support\KeepsReferenceData;

/*
| Mã một lần khi bấm nhiều lần cùng lúc: một mã chỉ mở một phiên; nhiều yêu cầu xin mã chỉ gửi một tin.
*/

uses(DatabaseTruncation::class, KeepsReferenceData::class)->group('concurrency');

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Concurrency test cần MySQL (SQLite in-memory không chia sẻ giữa tiến trình).');
    }
    // Khoá chờ giữa hai lần xin mã nằm ở cache: phải dùng kho mà các tiến trình cùng thấy.
    config(['cache.default' => 'database']);
    H::fakeOtp();
    app(Settings::class)->set('core', AuthService::PHONE_LOGIN_SETTING, true);
});

/**
 * Bốn lần xin mã (`$challenge` = null) hoặc nhập mã. Tạo ngoài test để closure không gắn lớp test của Pest.
 *
 * @return list<Closure>
 */
function oneTimeCodeTasks(?string $challenge = null, string $code = ''): array
{
    return array_fill(0, 4, static function () use ($challenge, $code): string {
        config(['cache.default' => 'database']);
        H::fakeOtp();
        try {
            $auth = app(AuthService::class);
            $challenge === null ? $auth->requestLoginCode('0912345678', '203.0.113.7') : $auth->loginWithCode($challenge, $code);

            return 'ok';
        } catch (BusinessRuleViolation $exception) {
            return $exception->errorCode();
        } catch (Throwable $error) {
            return 'error: '.$error::class.' '.mb_substr($error->getMessage(), 0, 160);
        }
    });
}

it('nhập đúng mã 4 lần cùng lúc → một phiên, một tài khoản', function () {
    $challenge = app(AuthService::class)->requestLoginCode('0912345678', '203.0.113.7')->challengeId;
    $code = FakeOtpSender::$codes['+84912345678|login'];

    $results = Concurrency::driver('process')->run(oneTimeCodeTasks($challenge, $code));

    expect(array_count_values($results))->toEqual(['ok' => 1, 'customer.otp_invalid' => 3])
        ->and(Customer::query()->count())->toBe(1)
        ->and(DB::table('personal_access_tokens')->count())->toBe(1);
});

it('xin mã 4 lần cùng lúc cho một số → gửi một tin', function () {
    $results = Concurrency::driver('process')->run(oneTimeCodeTasks());

    expect(array_count_values($results))->toEqual(['ok' => 1, 'customer.otp_rate_limited' => 3])
        ->and(OtpChallenge::query()->count())->toBe(1);
});
