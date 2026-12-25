<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as Catalog;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Contracts\CustomerAccounts;
use Modules\Customer\Contracts\CustomerSegments;
use Modules\Customer\Domain\CustomerStatus;
use Modules\Customer\Events\CustomerAnonymized;
use Modules\Customer\Events\CustomerMerged;
use Modules\Customer\Events\CustomerRegistered;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Testing\DemoContentContract;
use Modules\Extension\Testing\FakeDemoStore;
use Modules\Fulfillment\Events\ShipmentStatusChanged;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Notification\Contracts\NotificationCatalog;
use Modules\Notification\Persistence\Models\NotificationTemplate;
use Modules\Ordering\Contracts\OrderActions;
use Modules\Ordering\Events\OrderDelivered;
use Modules\Promotion\Contracts\Vouchers;
use Plugin\Workflow\Application\RuleService;
use Plugin\Workflow\Console\RunDueCommand;
use Plugin\Workflow\Database\WorkflowDemoContent;
use Plugin\Workflow\Domain\Steps;
use Plugin\Workflow\Persistence\WorkflowRule;
use Plugin\Workflow\Persistence\WorkflowRun;
use Plugin\Workflow\Tests\Feature\WorkflowTestHelpers as W;
use Plugin\Workflow\WorkflowServiceProvider;

require_once dirname(__DIR__, 5).'/modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once dirname(__DIR__, 5).'/modules/Customer/Tests/Feature/CustomerTestHelpers.php';

/** Cài + bật plugin; provider đăng ký giữa chừng nên đăng ký lệnh trực tiếp với Artisan. */
function workflowEnable(): void
{
    Catalog::seed(function () {
        app(PluginManager::class)->install(WorkflowServiceProvider::ID);
        app(PluginManager::class)->enable(WorkflowServiceProvider::ID);
    });
    app()->register(WorkflowServiceProvider::class);
    app(PluginActivation::class)->flush();
    app(Kernel::class)->registerCommand(app(RunDueCommand::class));
}

/** Bật/tắt plugin (lịch của plugin chỉ chạy khi plugin bật). */
function workflowToggle(bool $enabled): void
{
    Catalog::seed(fn () => $enabled ? app(PluginManager::class)->enable(WorkflowServiceProvider::ID) : app(PluginManager::class)->disable(WorkflowServiceProvider::ID));
    app(PluginActivation::class)->flush();
}

/*
 * vani.workflow — tiêu chí chấp nhận của spec docs/05-plugin/specs/workflow.md §12.
 */
beforeEach(function () {
    workflowEnable();
    H::fakeOtp();
    ['s' => $this->s] = C::store(stock: 50);
    $this->freezeTime();
    $this->promotion = C::promotion(['name' => 'Chào mừng 50k', 'requires_voucher' => true, 'action_type' => 'amount_off', 'action_config' => ['amount' => 50_000]]);
    $this->runs = fn (?WorkflowRule $rule = null) => WorkflowRun::query()->when($rule, fn (mixed $query) => $query->where('rule_id', $rule->id))->orderBy('id')->get();
    $this->notes = fn (int $orderId) => DB::table('order_events')->where('order_id', $orderId)->where('type', 'note')->pluck('data')->map(fn (mixed $data) => json_decode((string) $data, true)['note'] ?? null)->all();
    $this->logs = fn (string $type) => DB::table('notification_logs')->where('type', $type)->orderBy('id')->get();
    $this->registered = fn (mixed $customer) => event(new CustomerRegistered($customer->id, $customer->public_id, false));
});

it('1. "Khách đăng ký → phát mã + gửi tin": đúng một mã mỗi khách; event phát lại hay gộp hồ sơ không tạo mã thứ hai', function () {
    $rule = W::rule('customer_registered', [
        ['type' => 'issue_voucher', 'config' => ['promotion_id' => $this->promotion->id, 'prefix' => 'WELCOME', 'valid_days' => 30]],
        ['type' => 'notify', 'config' => ['category' => 'transactional']],
    ], runLimit: WorkflowRule::PER_CUSTOMER);
    $type = Steps::notificationType($rule->actions[1]['id']);
    NotificationTemplate::query()->create(['type' => $type, 'channel' => 'mail', 'locale' => 'vi', 'subject' => 'Chào {{ customer_name }}', 'body' => 'Mã của bạn: {{ voucher_code }} (hết hạn {{ voucher_expires_at }})', 'active' => true]);
    $lan = H::account('0912345001');
    $mai = H::account('0912345002');

    ($this->registered)($lan);
    ($this->registered)($lan); // phát lại

    $vouchers = app(Vouchers::class)->forCustomer($lan->id);
    expect(($this->runs)($rule))->toHaveCount(1)
        ->and(($this->runs)($rule)[0]->status)->toBe(WorkflowRun::DONE)
        ->and($vouchers)->toHaveCount(1)
        ->and($vouchers[0]->code)->toStartWith('WELCOME')
        ->and($vouchers[0]->usageLimit)->toBe(1)
        ->and($vouchers[0]->expiresAt)->toBe(now()->addDays(30)->getTimestamp())
        ->and(($this->logs)($type))->toHaveCount(1)
        ->and(($this->logs)($type)[0]->body)->toContain($vouchers[0]->code);

    // Gộp Lan vào Mai: khoá "mỗi khách một lần" chuyển sang Mai — Mai đăng ký sau đó không nhận mã thứ hai.
    event(new CustomerMerged($lan->id, $mai->id, 0));
    ($this->registered)($mai);

    expect(($this->runs)($rule))->toHaveCount(1)
        ->and(($this->runs)($rule)[0]->customer_id)->toBe($mai->id)
        ->and(($this->runs)($rule)[0]->dedupe_key)->toBe("rule:{$rule->id}|customer:{$mai->id}")
        ->and(DB::table('vouchers')->where('promotion_id', $this->promotion->id)->count())->toBe(1);
});

it('mất sự kiện gộp hồ sơ: vani:customers:replay chuyển khoá "mỗi khách một lần", khách không nhận mã thứ hai (L125)', function () {
    $rule = W::rule('customer_registered', [['type' => 'issue_voucher', 'config' => ['promotion_id' => $this->promotion->id, 'prefix' => 'WELCOME', 'valid_days' => 30]]], runLimit: WorkflowRule::PER_CUSTOMER);
    $lan = H::account('0912345001');
    $mai = H::account('0912345002');
    ($this->registered)($lan);
    $lan->update(['status' => CustomerStatus::Merged, 'merged_into_id' => $mai->id]);
    $this->travel(11)->minutes();

    $this->artisan('vani:customers:replay')->assertSuccessful();
    ($this->registered)($mai);

    expect(($this->runs)($rule)->pluck('customer_id')->all())->toBe([$mai->id])
        ->and(DB::table('vouchers')->where('promotion_id', $this->promotion->id)->pluck('customer_id')->all())->toBe([$mai->id]);
});

it('loại tin của bước "Gửi tin" có trong danh mục của Core (màn Mẫu tin) với biến của plugin', function () {
    $rule = W::rule('customer_registered', [['type' => 'notify', 'config' => ['category' => 'marketing']]], name: 'Chào khách');
    $type = Steps::notificationType($rule->actions[0]['id']);

    expect($type)->toMatch('/^[a-z0-9_]+$/')->and(strlen($type))->toBeLessThanOrEqual(64)
        ->and(app(NotificationCatalog::class)->types())->toHaveKey($type)
        ->and(app(NotificationCatalog::class)->types()[$type]->variables)->toContain('voucher_code')
        ->and(app(NotificationCatalog::class)->types()[$type]->label)->toBe('Tự động hoá: Chào khách · bước 1');

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'notifications.view'])->create(), 'staff')
        ->get('/admin/notifications/templates')->assertOk()
        ->assertInertia(fn (mixed $page) => $page->has("types.{$type}"));
});

it('2. bước Chờ 7 ngày: hết hạn chờ kiểm lại điều kiện — đơn đã trả hết thì "Bỏ qua", đơn còn nguyên thì chạy tiếp', function () {
    $rule = W::rule('order_delivered', [
        ['type' => 'wait', 'config' => ['hours' => 168]],
        ['type' => 'order_note', 'config' => ['note' => 'Cảm ơn đơn {{ order_number }}']],
    ], [['type' => 'first_order']]);
    $returned = W::placeOrder($this, $this->s->id, '0912345101');
    $kept = W::placeOrder($this, $this->s->id, '0912345102');
    foreach ([$returned, $kept] as $order) {
        event(new OrderDelivered($order->id, $order->publicId, $order->number, 'test'));
    }
    expect(($this->runs)($rule)->pluck('status')->all())->toBe([WorkflowRun::WAITING, WorkflowRun::WAITING]);

    DB::table('orders')->where('id', $returned->id)->update(['return_status' => 'returned']);
    $this->travel(7)->days();
    $this->travel(1)->minutes();
    $this->artisan('vani:workflow:run-due')->assertSuccessful();

    $runs = ($this->runs)($rule)->keyBy('order_id');
    expect($runs[$returned->id]->status)->toBe(WorkflowRun::SKIPPED)
        ->and(collect($runs[$returned->id]->log)->last()['result'])->toBe('recheck')
        ->and(collect($runs[$returned->id]->log)->last()['note'])->toBe('order_standing')
        ->and(($this->notes)($returned->id))->toBe([])
        ->and($runs[$kept->id]->status)->toBe(WorkflowRun::DONE)
        ->and(($this->notes)($kept->id))->toBe(["Cảm ơn đơn {$kept->number}"]);
});

it('điều kiện "đơn đầu tiên": đổi hàng không làm khách thành mua lần hai, đơn thay thế không phải đơn đầu tiên (L134)', function () {
    $rule = W::rule('order_delivered', [['type' => 'order_note', 'config' => ['note' => 'Cảm ơn']]], [['type' => 'first_order']]);
    $first = W::placeOrder($this, $this->s->id, '0912345103');
    $replacement = W::placeOrder($this, $this->s->id, '0912345103');
    DB::table('orders')->where('id', $replacement->id)->update(['source' => 'exchange', 'parent_order_id' => $first->id]);

    foreach ([$first, $replacement] as $order) {
        event(new OrderDelivered($order->id, $order->publicId, $order->number, 'test'));
    }

    expect(($this->notes)($first->id))->toBe(['Cảm ơn'])->and(($this->notes)($replacement->id))->toBe([]);
});

it('3. tin tiếp thị không gửi cho khách chưa đồng ý; tin giao dịch vẫn gửi', function () {
    $rule = W::rule('customer_registered', [
        ['type' => 'notify', 'config' => ['category' => 'marketing']],
        ['type' => 'notify', 'config' => ['category' => 'transactional']],
    ]);
    [$marketing, $transactional] = [Steps::notificationType($rule->actions[0]['id']), Steps::notificationType($rule->actions[1]['id'])];
    $noConsent = H::account('0912345201');
    $consented = H::account('0912345202');
    app(CustomerAccounts::class)->setMarketingConsent($consented->id, 'email', true, 'test');

    ($this->registered)($noConsent);
    ($this->registered)($consented);

    $byCustomer = fn (string $type) => ($this->logs)($type)->keyBy('customer_id');
    expect($byCustomer($marketing)[$noConsent->id]->status)->toBe('skipped')
        ->and($byCustomer($marketing)[$noConsent->id]->error)->toBe('consent.missing')
        ->and($byCustomer($marketing)[$consented->id]->status)->not->toBe('skipped')
        ->and($byCustomer($marketing)[$consented->id]->body)->toContain('/tai-khoan/huy-nhan-tin/') // Core tự thêm link huỷ nhận tin
        ->and($byCustomer($transactional)[$noConsent->id]->status)->not->toBe('skipped');
});

it('4. bước lỗi thử lại tối đa 3 lần; "Chạy lại" tiếp từ bước lỗi, không gửi lại tin đã gửi', function () {
    $real = app(OrderActions::class);
    $failing = new class($real) implements OrderActions
    {
        public function __construct(private readonly OrderActions $real) {}

        public function confirm(int $orderId, string $reason, string $source): void {}

        public function cancel(int $orderId, string $reason, string $source, ?string $reasonCode = null): void {}

        public function addNote(int $orderId, string $note, string $source): void
        {
            throw new RuntimeException('Hệ thống ghi chú bận, gọi 0912345678 hoặc lan@example.com');
        }
    };
    $rule = W::rule('order_delivered', [
        ['type' => 'notify', 'config' => ['category' => 'transactional']],
        ['type' => 'order_note', 'config' => ['note' => 'Đã giao']],
    ]);
    $type = Steps::notificationType($rule->actions[0]['id']);
    $order = W::placeOrder($this, $this->s->id, '0912345301');
    app()->instance(OrderActions::class, $failing);

    event(new OrderDelivered($order->id, $order->publicId, $order->number, 'test'));
    $run = ($this->runs)($rule)->sole();
    expect($run->status)->toBe(WorkflowRun::PENDING)->and($run->attempts)->toBe(1)->and($run->step)->toBe($rule->actions[1]['id']);

    $this->travel(1)->minutes();
    $this->artisan('vani:workflow:run-due');
    expect($run->refresh()->attempts)->toBe(2)->and($run->status)->toBe(WorkflowRun::PENDING);
    $this->travel(5)->minutes();
    $this->artisan('vani:workflow:run-due');
    $this->travel(30)->minutes();
    $this->artisan('vani:workflow:run-due'); // đã lỗi hẳn: không thử thêm

    expect($run->refresh()->status)->toBe(WorkflowRun::FAILED)
        ->and($run->attempts)->toBe(3)
        ->and($run->last_error)->toBe('Hệ thống ghi chú bận, gọi [phone] hoặc [email]')
        ->and(($this->logs)($type))->toHaveCount(1);

    app()->instance(OrderActions::class, $real);
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'workflow.view', 'workflow.manage'])->create(), 'staff')
        ->post('/admin/plugins/vani-workflow/runs/retry', ['ids' => [$run->id]])->assertSessionHasNoErrors();

    expect($run->refresh()->status)->toBe(WorkflowRun::DONE)
        ->and(($this->notes)($order->id))->toBe(['Đã giao'])
        ->and(($this->logs)($type))->toHaveCount(1); // bước gửi tin không chạy lại

    // Lượt đã xong không chạy lại, không huỷ được; id không còn: báo từng lượt kèm lý do, dữ liệu giữ nguyên.
    $label = "#{$run->id} · {$rule->name}";
    foreach (['retry' => ['Đã chạy lại 0 lượt.', 'Chỉ chạy lại được lượt lỗi; lượt này: Xong.'], 'cancel' => ['Đã huỷ 0 lượt.', 'Chỉ huỷ được lượt đang chờ; lượt này: Xong.']] as $action => [$message, $reason]) {
        $this->post("/admin/plugins/vani-workflow/runs/{$action}", ['ids' => [$run->id, 999_999]])->assertSessionHas('success', $message)->assertSessionHas('bulk_result.skipped', [
            ['label' => $label, 'reason' => $reason, 'url' => null],
            ['label' => '#999999', 'reason' => 'Không còn lượt chạy này.', 'url' => null],
        ]);
    }
    expect($run->refresh()->status)->toBe(WorkflowRun::DONE);

    $waiting = WorkflowRun::query()->create([...$run->only(['rule_id', 'rule_version', 'trigger', 'order_id', 'customer_id', 'subject']), 'dedupe_key' => 'test-cancel', 'status' => WorkflowRun::WAITING, 'step' => $run->step, 'due_at' => now()->addHour()]);
    $this->post('/admin/plugins/vani-workflow/runs/cancel', ['ids' => [$waiting->id]])->assertSessionHas('success', 'Đã huỷ 1 lượt.')->assertSessionMissing('bulk_result');
    expect($waiting->refresh())->status->toBe(WorkflowRun::CANCELLED)->due_at->toBeNull();
});

it('5. luật lỗi không làm lỗi việc đặt hàng: hành động ném exception, đơn vẫn được tạo', function () {
    app()->instance(OrderActions::class, new class implements OrderActions
    {
        public function confirm(int $orderId, string $reason, string $source): void {}

        public function cancel(int $orderId, string $reason, string $source, ?string $reasonCode = null): void {}

        public function addNote(int $orderId, string $note, string $source): void
        {
            throw new RuntimeException('boom');
        }
    });
    $rule = W::rule('order_placed', [['type' => 'order_note', 'config' => ['note' => 'x']]]);

    $order = W::placeOrder($this, $this->s->id, '0912345401');

    expect($order->id)->toBeGreaterThan(0)
        ->and(($this->runs)($rule)->sole())->status->toBe(WorkflowRun::PENDING)->last_error->toBe('boom');
});

it('vận đơn hoàn về: khoá theo trạng thái — lần đổi trạng thái trước không chặn luật; gắn tag + ghi chú khách', function () {
    $rule = W::rule('shipment_status_changed', [
        ['type' => 'tag', 'config' => ['tag' => 'Bom hàng']],
        ['type' => 'customer_note', 'config' => ['note' => 'Hoàn đơn {{ order_number }}']],
    ], [['type' => 'shipment_status_in', 'value' => ['returned']]]);
    $order = W::placeOrder($this, $this->s->id, '0912345501');

    event(new ShipmentStatusChanged(77, $order->id, 'created', 'in_transit', 0));
    event(new ShipmentStatusChanged(77, $order->id, 'in_transit', 'returned', 0));
    event(new ShipmentStatusChanged(77, $order->id, 'in_transit', 'returned', 0)); // phát lại

    expect(($this->runs)($rule)->pluck('status')->all())->toBe([WorkflowRun::SKIPPED, WorkflowRun::DONE])
        ->and(app(CustomerSegments::class)->segmentOf($order->customerId)->tags)->toBe(['bom-hang'])
        ->and(DB::table('customer_notes')->where('customer_id', $order->customerId)->value('note'))->toBe("Hoàn đơn {$order->number}")
        ->and(DB::table('customer_notes')->where('customer_id', $order->customerId)->value('source'))->toBe('system:vani.workflow');
});

it('"mỗi khách một lần": lần xét đầu không khớp điều kiện thì không giữ khoá — đơn sau đủ chi tiêu vẫn chạy', function () {
    $group = DB::table('customer_groups')->insertGetId(['code' => 'vip', 'name' => 'VIP', 'created_at' => now(), 'updated_at' => now()]);
    $rule = W::rule('order_delivered', [['type' => 'assign_group', 'config' => ['group_id' => $group]]],
        [['type' => 'customer_total_spent_gte', 'value' => 600_000]], WorkflowRule::PER_CUSTOMER);
    $first = W::placeOrder($this, $this->s->id, '0912345601');
    event(new OrderDelivered($first->id, $first->publicId, $first->number, 'test'));
    $second = W::placeOrder($this, $this->s->id, '0912345601');
    event(new OrderDelivered($second->id, $second->publicId, $second->number, 'test'));

    expect(($this->runs)($rule)->pluck('status')->all())->toBe([WorkflowRun::SKIPPED, WorkflowRun::DONE])
        ->and(app(CustomerSegments::class)->segmentOf($first->customerId)->groupId)->toBe($group);
});

it('6. "Thử luật" không ghi gì: không lượt chạy, không tin, không tag', function () {
    $order = W::placeOrder($this, $this->s->id, '0912345701');
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'workflow.view', 'workflow.manage'])->create(), 'staff');
    $before = [WorkflowRun::query()->count(), DB::table('notification_logs')->count(), DB::table('customer_tags')->count(), DB::table('order_events')->count()];

    $response = $this->postJson('/admin/plugins/vani-workflow/dry-run', [
        'lookup' => $order->number, 'name' => 'Thử', 'trigger' => 'order_confirmed', 'run_limit' => 'per_subject',
        'conditions' => [['type' => 'payment_method_in', 'value' => ['cod']], ['type' => 'order_total_gte', 'value' => 2_000_000]],
        'actions' => [['type' => 'tag', 'config' => ['tag' => 'cod-lon']], ['type' => 'notify', 'config' => ['category' => 'transactional']]],
    ])->assertOk();

    expect($response->json('data.found'))->toBeTrue()
        ->and($response->json('data.passed'))->toBeFalse()
        ->and(array_column($response->json('data.conditions'), 'passed', 'type'))->toBe(['order_standing' => true, 'payment_method_in' => true, 'order_total_gte' => false])
        ->and($response->json('data.conditions.2.actual'))->toBe('330000')
        ->and(array_column($response->json('data.steps'), 'will_run'))->toBe([false, false])
        ->and([WorkflowRun::query()->count(), DB::table('notification_logs')->count(), DB::table('customer_tags')->count(), DB::table('order_events')->count()])->toBe($before);
});

it('Thử luật với sự kiện vận đơn: trạng thái vận đơn mới giả lập được đưa vào điều kiện', function () {
    $order = W::placeOrder($this, $this->s->id, '0912345702');
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'workflow.view'])->create(), 'staff');
    $rule = ['name' => 'Hoàn', 'trigger' => 'shipment_status_changed', 'run_limit' => 'per_subject',
        'conditions' => [['type' => 'shipment_status_in', 'value' => ['returned']]], 'actions' => [['type' => 'tag', 'config' => ['tag' => 'bom-hang']]]];

    $returned = $this->postJson('/admin/plugins/vani-workflow/dry-run', [...$rule, 'lookup' => $order->number, 'event' => ['shipment_to' => 'returned']])->assertOk();
    $delivered = $this->postJson('/admin/plugins/vani-workflow/dry-run', [...$rule, 'lookup' => $order->number, 'event' => ['shipment_to' => 'delivered']])->assertOk();

    expect($returned->json('data.passed'))->toBeTrue()
        ->and($returned->json('data.steps.0.will_run'))->toBeTrue()
        ->and($delivered->json('data.passed'))->toBeFalse()
        ->and($delivered->json('data.conditions.1.actual'))->toBe('delivered')
        ->and(WorkflowRun::query()->count())->toBe(0);
});

it('7. tắt luật huỷ lượt đang chờ; bật lại plugin sau 2 ngày thì lượt quá hạn chuyển "Hết hạn"', function () {
    $waitThenNote = [['type' => 'wait', 'config' => ['hours' => 1]], ['type' => 'order_note', 'config' => ['note' => 'Muộn']]];
    $disabled = W::rule('order_delivered', $waitThenNote, name: 'Sẽ tắt');
    $kept = W::rule('order_delivered', $waitThenNote, name: 'Giữ');
    $order = W::placeOrder($this, $this->s->id, '0912345801');
    event(new OrderDelivered($order->id, $order->publicId, $order->number, 'test'));

    app(RuleService::class)->setActive($disabled, false);
    expect(($this->runs)($disabled)->sole()->status)->toBe(WorkflowRun::CANCELLED);

    // Plugin tắt 2 ngày: lịch không chạy (plugin tắt), lượt giữ nguyên. Bật lại → quá hạn hơn 24 giờ → Hết hạn, không ghi chú muộn.
    workflowToggle(false);
    $this->travel(2)->days();
    expect(($this->runs)($kept)->sole()->status)->toBe(WorkflowRun::WAITING);
    workflowToggle(true);
    $this->artisan('vani:workflow:run-due')->assertSuccessful();

    expect(($this->runs)($kept)->sole()->status)->toBe(WorkflowRun::EXPIRED)
        ->and(($this->notes)($order->id))->toBe([]);
});

it('ẩn danh khách huỷ lượt đang chờ của khách đó', function () {
    $rule = W::rule('order_delivered', [['type' => 'wait', 'config' => ['hours' => 24]], ['type' => 'tag', 'config' => ['tag' => 'x']]]);
    $order = W::placeOrder($this, $this->s->id, '0912345901');
    event(new OrderDelivered($order->id, $order->publicId, $order->number, 'test'));

    event(new CustomerAnonymized($order->customerId));

    expect(($this->runs)($rule)->sole()->status)->toBe(WorkflowRun::CANCELLED);
});

it('Admin: luật mẫu tạo ở trạng thái tắt, một lần; luật thiếu khuyến mãi không bật được; khoá lạc quan', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'workflow.view', 'workflow.manage'])->create(), 'staff');
    // Tạo trong khoá: lần bấm đồng thời chờ, không tạo trùng.
    $lockedDuringCreate = [];
    WorkflowRule::creating(function () use (&$lockedDuringCreate): void {
        $lockedDuringCreate[] = Cache::lock(RuleService::TEMPLATES_LOCK, 1)->get() === false;
    });
    $this->post('/admin/plugins/vani-workflow/templates')->assertSessionHasNoErrors();
    $this->post('/admin/plugins/vani-workflow/templates');
    expect($lockedDuringCreate)->toHaveCount(5)->each->toBeTrue();

    $rules = WorkflowRule::query()->orderBy('id')->get();
    expect($rules)->toHaveCount(5)
        ->and($rules->pluck('active')->unique()->all())->toBe([false])
        ->and($rules->pluck('template')->all())->toBe(['welcome_voucher', 'first_order_thanks', 'returned_shipment', 'vip_group', 'high_value_cod']);

    $this->get('/admin/plugins/vani-workflow')->assertOk()->assertInertia(fn (mixed $page) => $page->component('Workflow::Index')->has('rules', 5)
        ->where('rules.4.warnings.0', 'Bước "Phát mã" chưa chọn khuyến mãi, hoặc khuyến mãi đã tắt/kết thúc.'));
    $welcome = $rules[0];
    $this->post("/admin/plugins/vani-workflow/{$welcome->id}/active", ['active' => true])->assertSessionHasErrors('actions.0.config.promotion_id');
    expect($welcome->refresh()->active)->toBeFalse();

    $this->get("/admin/plugins/vani-workflow/{$welcome->id}")->assertOk()->assertInertia(fn (mixed $page) => $page->component('Workflow::Form')
        ->where('catalog.promotions.0.value', $this->promotion->id)
        ->where('rule.actions.1.notification_type', Steps::notificationType($welcome->actions[1]['id'])));
    $payload = [...$welcome->only(['name', 'trigger', 'conditions', 'run_limit']), 'active' => true, 'lock_version' => $welcome->lock_version,
        'actions' => [['id' => $welcome->actions[0]['id'], 'type' => 'issue_voucher', 'config' => ['promotion_id' => $this->promotion->id, 'prefix' => 'WELCOME', 'valid_days' => 30]], $welcome->actions[1]]];
    $this->put("/admin/plugins/vani-workflow/{$welcome->id}", $payload)->assertSessionHasNoErrors();
    expect($welcome->refresh()->active)->toBeTrue()->and($welcome->actions[0]['id'])->toBe($rules[0]->actions[0]['id']);
    $this->put("/admin/plugins/vani-workflow/{$welcome->id}", $payload)->assertSessionHasErrors('lock_version');

    $this->get('/admin/plugins/vani-workflow/runs')->assertOk()->assertInertia(fn (mixed $page) => $page->component('Workflow::Runs'));
});

it('quyền: không có workflow.manage thì không sửa được, không có workflow.view thì không xem được', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'workflow.view'])->create(), 'staff')
        ->post('/admin/plugins/vani-workflow/templates')->assertForbidden();
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access'])->create(), 'staff')
        ->get('/admin/plugins/vani-workflow')->assertForbidden();
});

it('dọn lượt đã kết thúc quá 90 ngày, giữ lượt lỗi', function () {
    $rule = W::rule('customer_registered', [['type' => 'tag', 'config' => ['tag' => 'moi']]]);
    foreach ([WorkflowRun::DONE, WorkflowRun::FAILED] as $index => $status) {
        WorkflowRun::query()->create(['rule_id' => $rule->id, 'rule_version' => 0, 'trigger' => 'customer_registered', 'dedupe_key' => "k{$index}", 'status' => $status]);
    }
    $this->travel(91)->days();
    $this->artisan('model:prune')->assertSuccessful();

    expect(WorkflowRun::query()->pluck('status')->all())->toBe([WorkflowRun::FAILED]);
});

it('plugin đang tắt: model:prune không dọn lượt tự động hoá', function () {
    $rule = W::rule('customer_registered', [['type' => 'tag', 'config' => ['tag' => 'moi']]]);
    WorkflowRun::query()->create(['rule_id' => $rule->id, 'rule_version' => 0, 'trigger' => 'customer_registered', 'dedupe_key' => 'k-tat', 'status' => WorkflowRun::DONE]);
    workflowToggle(false);
    $this->travel(91)->days();

    $this->artisan('model:prune')->assertSuccessful();

    expect(WorkflowRun::query()->count())->toBe(1);
});

it('bước + lưu tiến độ là một transaction: lưu tiến độ lỗi sau khi bước đã ghi → bước rollback, thử lại không ghi chú trùng', function () {
    $rule = W::rule('order_delivered', [['type' => 'order_note', 'config' => ['note' => 'Một lần']], ['type' => 'tag', 'config' => ['tag' => 'da-giao']]]);
    $order = W::placeOrder($this, $this->s->id, '0912346001');
    $crashes = 1;
    WorkflowRun::saving(function (WorkflowRun $run) use (&$crashes) {
        if ($crashes > 0 && $run->status === WorkflowRun::RUNNING && $run->isDirty('step')) {
            $crashes--;
            throw new RuntimeException('worker chết khi lưu tiến độ');
        }
    });

    event(new OrderDelivered($order->id, $order->publicId, $order->number, 'test'));
    expect(($this->notes)($order->id))->toBe([])
        ->and(($this->runs)($rule)->sole()->only(['status', 'attempts']))->toBe(['status' => WorkflowRun::PENDING, 'attempts' => 1]);

    $this->travel(1)->minutes();
    $this->artisan('vani:workflow:run-due')->assertSuccessful();

    expect(($this->notes)($order->id))->toBe(['Một lần'])
        ->and(($this->runs)($rule)->sole()->status)->toBe(WorkflowRun::DONE)
        ->and(collect(($this->runs)($rule)->sole()->log)->pluck('result')->all())->toBe(['retry', 'done', 'done']);
});

it('phiên bản luật: lượt đang chờ chạy theo luật mới nhất, nhật ký ghi rule_updated; đổi sự kiện kích hoạt thì huỷ lượt đang chờ', function () {
    $actions = fn (string $note) => [['type' => 'wait', 'config' => ['hours' => 1]], ['type' => 'order_note', 'config' => ['note' => $note]]];
    $edited = W::rule('order_delivered', $actions('Cũ'), name: 'Sửa nội dung');
    $moved = W::rule('order_delivered', $actions('Khác'), name: 'Đổi sự kiện');
    $order = W::placeOrder($this, $this->s->id, '0912346201');
    event(new OrderDelivered($order->id, $order->publicId, $order->number, 'test'));
    $edit = fn (WorkflowRule $rule, array $changes) => app(RuleService::class)->save(
        [...$rule->only(['name', 'trigger', 'conditions', 'actions', 'run_limit', 'active']), ...$changes], $rule, $rule->lock_version);

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'workflow.view', 'workflow.manage'])->create(), 'staff');
    expect($this->get("/admin/plugins/vani-workflow/{$edited->id}")->viewData('page')['props']['rule']['open_runs'])->toBe(1);

    $editedActions = $edited->actions;
    $editedActions[1]['config']['note'] = 'Mới';
    $edit($edited, ['actions' => $editedActions]);
    $edit($moved, ['trigger' => 'order_placed']);
    expect(($this->runs)($moved)->sole()->status)->toBe(WorkflowRun::CANCELLED)
        ->and(($this->runs)($edited)->sole()->status)->toBe(WorkflowRun::WAITING);

    $this->travel(61)->minutes();
    $this->artisan('vani:workflow:run-due')->assertSuccessful();

    $run = ($this->runs)($edited)->sole();
    expect(($this->notes)($order->id))->toBe(['Mới'])
        ->and($run->rule_version)->toBe($edited->refresh()->lock_version)
        ->and(collect($run->log)->firstWhere('result', 'rule_updated')['note'])->toBe('v0→v1');
});

it('Admin: gợi ý tag lấy tag đang dùng của khách (CustomerSegments::tags)', function () {
    $order = W::placeOrder($this, $this->s->id, '0912346301');
    app(CustomerSegments::class)->tag($order->customerId, 'Khách thân', 'staff');
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'workflow.view', 'workflow.manage'])->create(), 'staff');

    $this->getJson('/admin/plugins/vani-workflow/lookup/tag?q=khách')->assertOk()
        ->assertExactJson(['data' => [['value' => 'khach-than', 'label' => '1 khách']]]);
});

DemoContentContract::define('vani.workflow', fn () => app(WorkflowDemoContent::class), fn () => new FakeDemoStore);

it('dọn lượt cũ: luật "mỗi khách một lần" vẫn không chạy lại sau 90 ngày; lượt theo đơn và lượt đã trả khoá thì bị xoá (L131)', function () {
    $note = fn (string $limit, array $conditions = []) => W::rule('order_delivered', [['type' => 'order_note', 'config' => ['note' => $limit]]], $conditions, $limit);
    $once = $note(WorkflowRule::PER_CUSTOMER);
    $perOrder = $note(WorkflowRule::PER_SUBJECT);
    $unmatched = $note(WorkflowRule::PER_CUSTOMER, [['type' => 'order_total_gte', 'value' => 5_000_000]]);
    $deliver = function (): void {
        $order = W::placeOrder($this, $this->s->id, '0912346401');
        event(new OrderDelivered($order->id, $order->publicId, $order->number, 'test'));
    };
    $deliver();
    $kept = ($this->runs)($once)->sole()->id;

    $this->travel(91)->days();
    $this->artisan('model:prune', ['--model' => [WorkflowRun::class]])->assertSuccessful();
    expect(($this->runs)()->pluck('id')->all())->toBe([$kept]);

    $deliver();
    expect(($this->runs)($once)->pluck('id')->all())->toBe([$kept])
        ->and(($this->runs)($perOrder))->toHaveCount(1)
        ->and(($this->runs)($unmatched))->toHaveCount(1);
});

it('ngưỡng tổng đơn nhập bằng tiền tệ cửa hàng: đơn USD không đạt cả "từ" lẫn "tối đa" (ADR-061)', function () {
    $order = W::placeOrder($this, $this->s->id, '0912345702');
    DB::table('orders')->where('id', $order->id)->update(['currency_code' => 'USD']);
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'workflow.view', 'workflow.manage'])->create(), 'staff');

    $response = $this->postJson('/admin/plugins/vani-workflow/dry-run', [
        'lookup' => $order->number, 'name' => 'Thử', 'trigger' => 'order_confirmed', 'run_limit' => 'per_subject',
        'conditions' => [['type' => 'order_total_gte', 'value' => 1], ['type' => 'order_total_lte', 'value' => 9_000_000]],
        'actions' => [['type' => 'tag', 'config' => ['tag' => 'cod-lon']]],
    ])->assertOk();

    expect(array_column($response->json('data.conditions'), 'passed', 'type'))->toBe(['order_standing' => true, 'order_total_gte' => false, 'order_total_lte' => false]);
});
