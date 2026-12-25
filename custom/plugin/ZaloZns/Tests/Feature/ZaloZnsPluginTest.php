<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Contracts\Data\CustomerContact;
use Modules\Customer\Contracts\Data\OtpPurpose;
use Modules\Customer\Contracts\OtpDeliveryFailed;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Contracts\Data\HealthStatus;
use Modules\Notification\Contracts\Data\OutgoingMessage;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Shared\Contracts\Settings;
use Plugin\ZaloZns\Authentication\ZnsOtpSender;
use Plugin\ZaloZns\Connection\ZaloHealthCheck;
use Plugin\ZaloZns\Messaging\AccountSync;
use Plugin\ZaloZns\Messaging\ZnsChannel;
use Plugin\ZaloZns\Persistence\Connection;
use Plugin\ZaloZns\Persistence\Message;
use Plugin\ZaloZns\Persistence\Template;
use Plugin\ZaloZns\ZaloZnsServiceProvider;

require_once __DIR__.'/../../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| vani.zalo-zns: mọi câu trả lời của Zalo là giả lập, không gửi tin thật.
*/

beforeEach(function () {
    Http::preventStrayRequests();
    C::store();
    $this->set = fn (string $key, mixed $value) => T::seed(fn () => app(Settings::class)->set(ZaloZnsServiceProvider::ID, $key, $value));
    T::seed(function (): void {
        app(PluginManager::class)->install(ZaloZnsServiceProvider::ID);
        app(PluginManager::class)->enable(ZaloZnsServiceProvider::ID);
        app()->register(ZaloZnsServiceProvider::class);
    });
    foreach (['app_id' => 'app', 'app_secret' => 'app-secret', 'webhook_secret' => 'oa-secret'] as $key => $value) {
        ($this->set)($key, $value);
    }
    $this->connection = Connection::query()->create([
        'app_id' => 'app', 'access_token' => 'access-0', 'refresh_token' => 'refresh-0', 'access_expires_at' => now()->addDay(), 'refresh_expires_at' => now()->addDays(90),
    ]);
    $this->message = fn (array $meta = ['template_id' => 'TPL-1', 'params' => ['order_code' => 'LU-01', 'total' => 330000]], int $logId = 42) => new OutgoingMessage(
        $logId, 'order_placed:1:zns', 'order_placed', new Recipient(phone: '+84912345678'), null, null, $meta, 1,
    );
    $this->oauth = fn (int $n) => Http::response(['access_token' => "access-{$n}", 'refresh_token' => "refresh-{$n}", 'expires_in' => '90000']);
    $this->ok = fn (string $id) => ['error' => 0, 'message' => 'Success', 'data' => ['msg_id' => $id]];
    $this->webhook = function (array $event, string $secret = 'oa-secret', string $prefix = ''): TestResponse {
        $body = (string) json_encode($event);

        return $this->call('POST', '/api/integrations/vani-zalo-zns/webhook', server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ZEVENT_SIGNATURE' => $prefix.hash('sha256', 'app'.$body.($event['timestamp'] ?? '').$secret),
        ], content: $body);
    };
});

it('gửi mẫu tin với tham số đã render, ghi sổ tin không kèm số điện thoại; job chạy lại không gửi lần hai', function () {
    Http::fake(['business.openapi.zalo.me/*' => Http::response(($this->ok)('zns-1'))]);

    $first = app(ZnsChannel::class)->send(($this->message)());
    $again = app(ZnsChannel::class)->send(($this->message)());

    expect($first->providerMessageId)->toBe('zns-1')->and($again->providerMessageId)->toBe('zns-1');
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/message/template')
        && $request->header('access_token')[0] === 'access-0' && $request['phone'] === '84912345678'
        && (array) $request['template_data'] === ['order_code' => 'LU-01', 'total' => '330000'] && $request['tracking_id'] === 'vani42');
    expect((string) json_encode(DB::table('plg_zalo_zns_messages')->first()))->not->toContain('912345678')->not->toContain('LU-01');
});

it('token hết hạn thì làm mới một lần, lưu refresh token mới dạng mã hoá', function () {
    $this->connection->update(['access_expires_at' => now()->subMinute()]);
    Http::fake(['oauth.zaloapp.com/*' => ($this->oauth)(1), 'business.openapi.zalo.me/*' => Http::response(($this->ok)('zns-1'))]);

    app(ZnsChannel::class)->send(($this->message)());
    app(ZnsChannel::class)->send(($this->message)(logId: 43));

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://oauth.zaloapp.com/v4/oa/access_token'
        && $request['refresh_token'] === 'refresh-0' && $request['grant_type'] === 'refresh_token' && $request->header('secret_key')[0] === 'app-secret');
    Http::assertSentCount(3);
    expect($this->connection->refresh()->refresh_token)->toBe('refresh-1')
        ->and((string) json_encode(DB::table('plg_zalo_zns_connections')->first()))->not->toContain('refresh-1')->not->toContain('access-1');
});

it('Zalo từ chối token giữa chừng (-124) → làm mới và gửi lại đúng một lần', function () {
    Http::fake([
        'oauth.zaloapp.com/*' => ($this->oauth)(1),
        'business.openapi.zalo.me/*' => Http::sequence()->push(['error' => -124, 'message' => 'Access token is invalid'])->push(($this->ok)('zns-2')),
    ]);

    expect(app(ZnsChannel::class)->send(($this->message)())->providerMessageId)->toBe('zns-2');
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/message/template') && $request->header('access_token')[0] === 'access-1');
});

it('refresh token bị Zalo từ chối → không gửi, kiểm tra sức khoẻ báo lỗi', function () {
    $this->connection->update(['access_expires_at' => now()->subMinute()]);
    Http::fake(['oauth.zaloapp.com/*' => Http::response(['error' => -14014, 'error_name' => 'Invalid refresh token'])]);

    expect(app(ZnsChannel::class)->send(($this->message)())->isRetryable())->toBeTrue()
        ->and(app(ZaloHealthCheck::class)->check()->status)->toBe(HealthStatus::ERROR)
        ->and($this->connection->refresh()->refresh_token)->toBe('refresh-0');
});

it('phân loại lỗi: dữ liệu sai là vĩnh viễn, lỗi tạm thì thử lại', function (mixed $body, int $status, string $kind) {
    Http::fake(['business.openapi.zalo.me/*' => Http::response($body, $status)]);

    expect(app(ZnsChannel::class)->send(($this->message)())->kind)->toBe($kind);
})->with([
    'SĐT sai' => [['error' => -108, 'message' => 'Phone number is invalid'], 200, 'permanent'],
    'không có Zalo' => [['error' => -118, 'message' => 'Zalo account not existed'], 200, 'permanent'],
    'hết hạn mức ngày' => [['error' => -144, 'message' => 'Daily quota exceeded'], 200, 'permanent'],
    'ngoài giờ gửi' => [['error' => -133, 'message' => 'Not allowed at night'], 200, 'retryable'],
    'lỗi chưa rõ' => [['error' => -100, 'message' => 'Unknown exception'], 200, 'retryable'],
    'quá tải' => ['busy', 429, 'retryable'],
    'trả lời lạ' => ['<html>', 200, 'permanent'],
]);

it('chưa kết nối hoặc mẫu tin thiếu id → vĩnh viễn, không gọi Zalo', function () {
    Http::fake();
    expect(app(ZnsChannel::class)->send(($this->message)([]))->error)->toBe('zns.template_missing');
    $this->connection->delete();
    expect(app(ZnsChannel::class)->send(($this->message)())->error)->toBe('zns.not_connected');
    Http::assertNothingSent();
});

it('mã xác thực: chỉ gửi khi đã bật, không để mã hay số điện thoại lọt vào DB, log hay lỗi', function () {
    $contact = new CustomerContact('+84912345678', null, null);
    ($this->set)('otp_template_id', 'OTP-TPL');
    expect(app(ZnsOtpSender::class)->isAvailable($contact))->toBeFalse();
    ($this->set)('otp_enabled', true);
    expect(app(ZnsOtpSender::class)->isAvailable($contact))->toBeTrue()
        ->and(app(ZnsOtpSender::class)->isAvailable(new CustomerContact('', 'lan@example.com', null)))->toBeFalse();

    $logged = [];
    Log::listen(function (object $event) use (&$logged): void {
        $logged[] = json_encode([$event->message, $event->context]);
    });
    Http::fake(['business.openapi.zalo.me/*' => Http::sequence()->push(($this->ok)('otp-1'))->push(['error' => -118, 'message' => 'Zalo account not existed'])]);

    app(ZnsOtpSender::class)->send($contact, '739164', OtpPurpose::Register);
    $error = null;
    try {
        app(ZnsOtpSender::class)->send($contact, '739164', OtpPurpose::Register);
    } catch (OtpDeliveryFailed $exception) {
        $error = $exception;
    }

    Http::assertSent(fn (Request $request): bool => $request['template_id'] === 'OTP-TPL' && (array) $request['template_data'] === ['otp' => '739164'] && preg_match('/^otp[a-z0-9]{26}$/', $request['tracking_id']) === 1);
    expect($error)->not->toBeNull()
        ->and($error->getMessage())->not->toContain('739164')
        ->and(Message::query()->orderBy('id')->get()->map->state()->all())->toBe(['sent', 'failed'])
        ->and((string) json_encode([DB::table('plg_zalo_zns_messages')->get(), $logged]))->not->toContain('739164')->not->toContain('912345678');
});

it('chế độ thử gửi kèm mode development', function () {
    ($this->set)('mode', 'development');
    Http::fake(['business.openapi.zalo.me/*' => Http::response(($this->ok)('zns-1'))]);
    app(ZnsChannel::class)->send(($this->message)());
    Http::assertSent(fn (Request $request): bool => $request['mode'] === 'development');
});

it('webhook: chữ ký đúng mới nhận; ghi giờ tin tới máy khách một lần, đổi trạng thái mẫu và hạn mức', function () {
    Message::query()->create(['tracking_id' => 'vani42', 'purpose' => Message::NOTIFICATION, 'template_id' => 'TPL-1']);
    $delivered = ['event_name' => 'user_received_message', 'message' => ['delivery_time' => '1798178400000', 'msg_id' => 'zns-1', 'tracking_id' => 'vani42'], 'app_id' => 'app', 'timestamp' => '1798178401000'];

    ($this->webhook)($delivered, 'sai-khoa')->assertUnauthorized();
    expect(Message::query()->sole()->delivered_at)->toBeNull();

    ($this->webhook)($delivered)->assertOk();
    $at = Message::query()->sole()->delivered_at;
    expect($at?->getTimestamp())->toBe(1798178400);
    ($this->webhook)([...$delivered, 'message' => [...$delivered['message'], 'delivery_time' => '1798179999000']], prefix: 'mac=')->assertOk();
    expect(Message::query()->sole()->delivered_at?->equalTo($at))->toBeTrue();

    ($this->webhook)(['event_name' => 'change_template_status', 'template_id' => 231, 'status' => ['prev_status' => 'PENDING_REVIEW', 'new_status' => 'REJECT'], 'reason' => 'Sai logo', 'timestamp' => 1])->assertOk();
    ($this->webhook)(['event_name' => 'change_oa_daily_quota', 'quota' => ['prev_value' => 1000, 'new_value' => 5000], 'timestamp' => 2])->assertOk();
    ($this->webhook)(['event_name' => 'user_send_text', 'timestamp' => 3])->assertOk();
    expect(Template::query()->sole()->only(['template_id', 'status', 'reason']))->toBe(['template_id' => '231', 'status' => 'REJECT', 'reason' => 'Sai logo'])
        ->and($this->connection->refresh()->daily_quota)->toBe(5000);
});

it('webhook khi chưa nhập khoá bí mật thì luôn từ chối', function () {
    T::seed(fn () => app(Settings::class)->forget(ZaloZnsServiceProvider::ID, 'webhook_secret'));
    ($this->webhook)(['event_name' => 'change_oa_daily_quota', 'quota' => ['new_value' => 9], 'timestamp' => 1], '')->assertUnauthorized();
});

it('đồng bộ mẫu tin và hạn mức; mẫu không còn ở Zalo thì bỏ; Zalo lỗi thì giữ nguyên', function () {
    Template::query()->create(['template_id' => 'cu', 'status' => 'ENABLE']);
    Http::fake([
        '*/template/all*' => Http::sequence()->push(['error' => 0, 'data' => [['templateId' => 231, 'templateName' => 'Đặt hàng', 'status' => 'ENABLE']], 'metadata' => ['total' => 1]])->push(['error' => -100, 'message' => 'x']),
        '*/template/info/v2*' => Http::response(['error' => 0, 'data' => ['templateId' => 231, 'templateTag' => 'TRANSACTION', 'listParams' => [['name' => 'order_code', 'require' => true], ['name' => 'total']]]]),
        '*/message/quota*' => Http::response(['error' => 0, 'data' => ['dailyQuota' => '1000', 'remainingQuota' => '990']]),
    ]);

    expect(app(AccountSync::class)->run())->toBe(1)
        ->and(Template::query()->sole()->only(['template_id', 'params', 'tag']))->toBe(['template_id' => '231', 'params' => ['order_code', 'total'], 'tag' => 'TRANSACTION'])
        ->and($this->connection->refresh()->only(['daily_quota', 'remaining_quota']))->toBe(['daily_quota' => 1000, 'remaining_quota' => 990])
        ->and(app(AccountSync::class)->run())->toBeNull()
        ->and(Template::query()->count())->toBe(1);
});

it('kết nối: chuyển sang Zalo với state và PKCE; callback đúng state mới đổi mã; ngắt kết nối xoá token', function () {
    $this->connection->delete();
    Http::fake(['oauth.zaloapp.com/*' => ($this->oauth)(1), 'business.openapi.zalo.me/*' => Http::response(['error' => 0, 'data' => []])]);
    $url = fn (string $path = ''): string => route('admin.plugins.vani-zalo-zns.index').$path;

    $this->actingAs(T::staff(['admin.access']), 'staff')->get($url())->assertForbidden();
    $this->actingAs(T::staff(['admin.access', 'zalo_zns.manage']), 'staff');

    $location = (string) $this->post($url('/connect'))->assertRedirect()->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
    expect($location)->toStartWith('https://oauth.zaloapp.com/v4/oa/permission?')->and($query['redirect_uri'])->toBe($url('/callback'));

    $this->get($url('/callback?code=c1&state=gia-mao&oa_id=oa1'))->assertRedirect($url())->assertSessionHas('error');
    // State chỉ dùng một lần: sai một lần là phải bắt đầu lại.
    $this->get($url('/callback?code=c1&oa_id=oa1&state='.$query['state']))->assertSessionHas('error');
    Http::assertNothingSent();

    parse_str((string) parse_url((string) $this->post($url('/connect'))->headers->get('Location'), PHP_URL_QUERY), $query);
    $this->get($url('/callback?code=c1&oa_id=oa1&state='.$query['state']))->assertRedirect($url())->assertSessionHas('success');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'access_token') && $request['grant_type'] === 'authorization_code'
        && rtrim(strtr(base64_encode(hash('sha256', (string) $request['code_verifier'], true)), '+/', '-_'), '=') === $query['code_challenge']);
    $connection = Connection::query()->sole();
    expect($connection->oa_id)->toBe('oa1')->and($connection->refresh_token)->toBe('refresh-1');

    $response = $this->get($url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('ZaloZns::Index', false)->where('account.connected', true)->where('account.oa_id', 'oa1'));
    expect($response->getContent())->not->toContain('refresh-1')->not->toContain('access-1')->not->toContain('app-secret');

    $this->delete($url('/connection'))->assertSessionHas('success');
    expect($connection->refresh()->refresh_token)->toBeNull()
        ->and(DB::table('audit_logs')->whereIn('action', ['zalo_zns.connected', 'zalo_zns.disconnected'])->count())->toBe(2);
});
