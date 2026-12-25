<?php

use App\Observability\AlertManager;
use App\Observability\AlertRules;
use App\Observability\MetricsSnapshot;
use App\Observability\OpenAlertsWidget;
use App\Observability\RecentCounters;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Data\ReportPeriod;
use Modules\Extension\Contracts\Extensions;
use Modules\Shared\Contracts\AlertChannel;
use Modules\Shared\Contracts\AlertNotification;
use Modules\Shared\Contracts\Data\Alert;
use Modules\Shared\Testing\AlertChannelContract;

require_once __DIR__.'/../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Phase 6: cảnh báo tự động — vani:alerts:check đánh giá điều kiện, báo qua AlertChannel, không gửi lặp, nhắc lại, báo hết.
*/

final class RecordingAlertChannel implements AlertChannel
{
    /** @var list<Alert> */
    public static array $sent = [];

    public function code(): string
    {
        return 'recording';
    }

    public function send(object $notifiable, AlertNotification $notification): void
    {
        self::$sent[] = $notification->alert;
    }
}

final class BrokenAlertChannel implements AlertChannel
{
    public function code(): string
    {
        return 'broken';
    }

    public function send(object $notifiable, AlertNotification $notification): void
    {
        throw new RuntimeException('kênh hỏng');
    }
}

AlertChannelContract::define('kênh plugin mẫu', fn () => new RecordingAlertChannel, fn () => new Alert('queue.stuck', Alert::CRITICAL, Alert::FIRING, 'Hàng đợi kẹt', 'Có job chờ quá 10 phút.', new DateTimeImmutable));

function deadOrderMessage(): void
{
    DB::table('integration_outbox')->insert([
        'message_id' => (string) Str::uuid(), 'target' => 'webhook:1', 'message_type' => 'order.created', 'schema_version' => '1',
        'aggregate_type' => 'order', 'aggregate_id' => 'VN0001', 'payload' => '{}', 'status' => 'dead', 'attempts' => 10, 'created_at' => now(),
    ]);
}

/** @return list<string> */
function sentStates(string $key): array
{
    return array_values(array_map(fn (Alert $alert): string => $alert->state, array_filter(RecordingAlertChannel::$sent, fn (Alert $alert): bool => $alert->key === $key)));
}

beforeEach(function () {
    RecordingAlertChannel::$sent = [];
    app(Extensions::class)->tag([BrokenAlertChannel::class, RecordingAlertChannel::class], AlertChannel::TAG);
    config(['mail.default' => 'array', 'vanishop.alerts.mail_to' => ['ops@vanishop.test', 'owner@vanishop.test']]);
});

it('sự cố mới → báo ngay (kênh lỗi không chặn kênh khác); còn → không gửi lặp, nhắc lại theo mức độ; hết → báo đã ổn', function () {
    $this->freezeTime();
    deadOrderMessage();

    $this->artisan('vani:alerts:check')->expectsOutputToContain('[KHẨN] Message order.* vào dead')->assertSuccessful();
    expect(sentStates('integration.order_event_dead'))->toBe([Alert::FIRING]);

    $this->travel(5)->minutes();
    $this->artisan('vani:alerts:check')->expectsOutputToContain('Không có cảnh báo cần gửi.')->assertSuccessful();
    expect(sentStates('integration.order_event_dead'))->toBe([Alert::FIRING]);

    $this->travel(26)->minutes(); // khẩn: nhắc lại sau 30 phút
    $this->artisan('vani:alerts:check')->assertSuccessful();
    expect(sentStates('integration.order_event_dead'))->toBe([Alert::FIRING, Alert::REMINDER])
        ->and(DB::table('alert_states')->where('key', 'integration.order_event_dead')->value('notify_count'))->toBe(2);

    DB::table('integration_outbox')->update(['status' => 'sent']);
    $this->artisan('vani:alerts:check')->expectsOutputToContain('[ĐÃ ỔN] [KHẨN]')->assertSuccessful();
    $this->artisan('vani:alerts:check')->assertSuccessful();
    expect(sentStates('integration.order_event_dead'))->toBe([Alert::FIRING, Alert::REMINDER, Alert::RESOLVED]);

    // Phát sinh lại sau khi đã ổn → báo như sự cố mới.
    deadOrderMessage();
    $this->artisan('vani:alerts:check')->assertSuccessful();
    expect(sentStates('integration.order_event_dead'))->toBe([Alert::FIRING, Alert::REMINDER, Alert::RESOLVED, Alert::FIRING]);
});

it('kênh email của Core gửi ngay tới VANI_ALERT_EMAILS; --dry-run không gửi, không lưu trạng thái', function () {
    deadOrderMessage();

    $this->artisan('vani:alerts:check --dry-run')->expectsOutputToContain('Message order.* vào dead')->assertSuccessful();
    expect(DB::table('alert_states')->count())->toBe(0)
        ->and(RecordingAlertChannel::$sent)->toBe([])
        ->and(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(0);

    $this->artisan('vani:alerts:check')->assertSuccessful();
    $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(1);
    $email = $messages->first()->getOriginalMessage();
    expect($email->getSubject())->toContain('[KHẨN] Message order.* vào dead')
        ->and(array_map(fn ($address) => $address->getAddress(), $email->getTo()))->toBe(['ops@vanishop.test', 'owner@vanishop.test'])
        ->and($email->getTextBody())->toContain('Admin → Tích hợp');
});

it('tỷ lệ thanh toán online thất bại: bỏ COD/chuyển khoản tay, cần đủ mẫu 60 phút gần nhất', function () {
    ['s' => $variant] = C::store(stock: 2);
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $variant->id, 'quantity' => 1], $headers);
    $orderNumber = $this->postJson("/api/storefront/v1/checkout/{$created->json('data.id')}/orders", C::orderPayload(['payment_method' => 'cod', 'expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'alerts-order-0001'])
        ->assertCreated()->json('data.number');
    $orderId = DB::table('orders')->where('number', $orderNumber)->value('id');
    $payments = function (string $gateway, string $status, int $count, int $minutesAgo = 0) use ($orderId): void {
        foreach (range(1, $count) as $_) {
            DB::table('payments')->insert([
                'public_id' => (string) Str::ulid(), 'order_id' => $orderId, 'gateway_code' => $gateway, 'amount' => 330_000, 'currency_code' => 'VND',
                'status' => $status, 'created_at' => now()->subMinutes($minutesAgo), 'updated_at' => now()->subMinutes($minutesAgo),
            ]);
        }
    };
    $rule = fn () => app(AlertRules::class)->evaluate()['payments.failure_rate'];

    $payments('fake_online', 'failed', 4);
    $payments('fake_online', 'paid', 5);
    $payments('cod', 'failed', 20);
    $payments('fake_online', 'failed', 20, minutesAgo: 90);
    expect($rule())->toBeNull(); // 9 khoản online trong 60 phút < mẫu tối thiểu 10

    $payments('fake_online', 'paid', 1);
    expect($rule())->toMatchArray(['severity' => Alert::CRITICAL])->and($rule()['detail'])->toContain('4/10');

    $payments('fake_online', 'paid', 4); // 4/14 ≈ 29% ≤ 30%
    expect($rule())->toBeNull();
});

it('checkout lỗi hệ thống > 2% trong 5 phút → khẩn; từ chối nghiệp vụ (hết hàng…) không tính; cần đủ mẫu', function () {
    ['s' => $variant] = C::store(stock: 1);
    $rule = fn () => app(AlertRules::class)->evaluate()['checkout.error_rate'];
    $counters = app(RecentCounters::class);

    $counters->record('checkout.attempts', 19);
    $counters->record('checkout.errors', 5);
    expect($rule())->toBeNull(); // 19 < 20 lượt: chưa đủ mẫu

    // Từ chối nghiệp vụ qua checkout thật: tính lượt, không tính lỗi.
    $cart = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $cart->json('meta.token'), 'Idempotency-Key' => 'alert-checkout-1'];
    $this->postJson("/api/storefront/v1/checkout/{$cart->json('data.id')}/orders", C::orderPayload(['expected_total' => 1]), $headers)->assertStatus(422);
    expect($counters->sum('checkout.attempts', 5))->toBe(20)
        ->and($counters->sum('checkout.errors', 5))->toBe(5)
        ->and($rule())->toMatchArray(['severity' => Alert::CRITICAL])
        ->and($rule()['detail'])->toContain('5/20');

    $counters->record('checkout.attempts', 230);
    expect($rule())->toBeNull(); // 5/250 = 2% — không vượt ngưỡng
});

it('queue database (một web node): job sẵn sàng chờ quá ngưỡng → khẩn, gợi ý queue:work; job đang chạy hoặc hẹn giờ không tính', function () {
    $this->freezeSecond();
    config(['queue.default' => 'database']);
    $rule = fn () => app(AlertRules::class)->evaluate()['queue.wait'];
    $job = fn (string $queue, int $availableAt, ?int $reservedAt = null) => DB::table('jobs')->insert([
        'queue' => $queue, 'payload' => '{}', 'attempts' => 0, 'reserved_at' => $reservedAt, 'available_at' => $availableAt, 'created_at' => $availableAt,
    ]);

    $job('default', now()->subSeconds(60)->getTimestamp());
    $job('fulfillment', now()->subMinutes(10)->getTimestamp(), reservedAt: now()->getTimestamp());
    $job('search', now()->addHour()->getTimestamp());
    expect($rule())->toBeNull();

    $job('notifications', now()->subMinutes(5)->getTimestamp());
    expect($rule())->toMatchArray(['severity' => Alert::CRITICAL, 'title' => 'Queue chờ quá lâu'])
        ->and($rule()['detail'])->toContain('notifications ~300s')->toContain('queue:work')->not->toContain('default');
});

it('cảnh báo job database bị giữ quá hạn và bỏ qua job dài còn trong thời gian xử lý', function () {
    $this->freezeSecond();
    config(['queue.default' => 'database', 'vanishop.alerts.queue_wait_seconds' => 120]);
    $job = function (string $queue, int $age, ?int $timeout = null): void {
        $reservedAt = now()->getTimestamp() - $age;
        DB::table('jobs')->insert([
            'queue' => $queue, 'payload' => json_encode(['timeout' => $timeout], JSON_THROW_ON_ERROR),
            'attempts' => 1, 'reserved_at' => $reservedAt, 'available_at' => $reservedAt, 'created_at' => $reservedAt,
        ]);
    };
    $job('notifications', 120);
    $job('bulk', 640);
    $job('default', 500, 600);
    $rule = fn () => app(AlertRules::class)->evaluate()['queue.reservation_overdue'];
    expect($rule())->toBeNull();

    $job('notifications', 127);
    $job('notifications', 124);
    $result = $rule();

    expect($result)->toMatchArray(['severity' => Alert::HIGH, 'title' => 'Job đã nhận chạy quá hạn']);
    expect($result['detail'])->toContain('notifications ~127s')
        ->not->toContain('bulk')->not->toContain('default')->not->toContain('~124s');
});

it('lệch đối soát tồn: chỉ tính phiên mới nhất của mỗi nguồn; lần chạy sau đã khớp thì hết cảnh báo', function () {
    $run = fn (string $source, int $discrepancies): int => (int) DB::table('inventory_reconciliations')->insertGetId([
        'source' => $source, 'checked' => 5, 'discrepancies' => $discrepancies, 'started_at' => now(), 'finished_at' => now(),
    ]);
    $rule = fn () => app(AlertRules::class)->evaluate()['reconciliation.open'];
    $gauge = fn (): int => app(MetricsSnapshot::class)->capture()['inventory.reconciliation_open'];

    $run('internal_verify', 4);
    $run('internal_verify', 4);
    $run('orphan_holds', 1);
    expect($rule()['detail'])->toContain('Tồn kho 5 dòng')->and($gauge())->toBe(5);

    $run('internal_verify', 0);
    $run('orphan_holds', 0);
    expect($rule())->toBeNull()->and($gauge())->toBe(0);
});

it('ô "Cảnh báo vận hành" liệt kê cảnh báo đang mở, mức nặng trước', function () {
    deadOrderMessage();
    app(AlertManager::class)->run();

    $table = app(OpenAlertsWidget::class)->render(ReportPeriod::fromPreset('today'))->toArray();
    expect($table['rows'])->toHaveCount(1)
        ->and($table['rows'][0])->toMatchArray(['level' => 'Khẩn', 'title' => 'Message order.* vào dead']);
});
