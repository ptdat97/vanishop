<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Application\AccountLifecycle;
use Modules\Customer\Testing\PersonalDataProviderContract;
use Modules\Extension\Contracts\Extensions;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Payment\Application\RefundAccountsPersonalData;
use Modules\Payment\Contracts\PaymentGateway;
use Modules\Payment\Contracts\RefundAccounts;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Persistence\Models\RefundAccount;
use Modules\Payment\Tests\Feature\Fixtures\FakeOnlineGateway;
use Modules\Returns\Application\ReturnsPersonalData;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| L152: tài khoản ngân hàng khách nhận tiền hoàn — khách gửi kèm yêu cầu trả hàng, nhân viên nhập hộ, người chuyển tiền thấy ở
| khoản hoàn đang chờ.
*/

beforeEach(function () {
    C::freeShipping();
    C::autoConfirmCod();
    ['s' => $s] = C::store();
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $s->id, 'quantity' => 2], $headers)->assertOk();
    $placed = $this->postJson("/api/storefront/v1/checkout/{$created->json('data.id')}/orders", C::orderPayload(['expected_total' => 600_000]), [...$headers, 'Idempotency-Key' => 'refund-account-1'])->assertCreated();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        $shipment = Shipment::query()->sole();
        $service = app(FulfillmentService::class);
        $service->book($shipment->id, 'T1');
        $service->updateStatus($shipment->id, ShipmentStatus::PickedUp, 'e1', 'staff');
        $service->updateStatus($shipment->id, ShipmentStatus::Delivered, 'e2', 'staff');
    });
    $this->order = Order::query()->sole();
    $this->lineId = (int) $this->order->lines()->value('id');
    $this->url = "/api/storefront/v1/orders/{$this->order->public_id}/returns";
    $this->token = ['X-Vani-Order-Token' => $placed->json('data.access_token')];
    $this->account = ['bank_name' => 'Vietcombank', 'account_number' => '0011 0022 3344', 'account_holder' => 'NGUYEN THI LAN'];
    $this->ask = fn (string $key, array $extra = []) => $this->postJson($this->url, ['lines' => [['order_line_id' => $this->lineId, 'quantity' => 1]], 'reason_code' => 'defective', ...$extra], [...$this->token, 'Idempotency-Key' => $key]);
});

it('khách gửi tài khoản kèm yêu cầu: lưu mã hoá theo đơn, lần gửi sau thay lần trước, bỏ trống thì giữ', function () {
    $this->getJson("{$this->url}/form", $this->token)->assertOk()->assertJsonPath('data.refund_account_needed', true);

    ($this->ask)('ra-key-0001', ['refund_account' => $this->account])->assertCreated()->assertDontSee('001100223344');

    $raw = DB::table('refund_accounts')->sole();
    expect($raw->account_number)->not->toContain('3344')->and($raw->account_holder)->not->toContain('LAN')->and($raw->source)->toBe('customer')
        ->and(app(RefundAccounts::class)->forOrder($this->order->id)?->accountNumber)->toBe('001100223344')
        ->and((string) DB::table('audit_logs')->where('action', 'payment.refund_account_saved')->sole()->changes)->toContain('****3344')->not->toContain('00110022');

    ($this->ask)('ra-key-0002', ['refund_account' => ['bank_name' => '', 'account_number' => '', 'account_holder' => '']])->assertCreated();
    expect(app(RefundAccounts::class)->forOrder($this->order->id)?->accountNumber)->toBe('001100223344');
});

it('tài khoản nhập thiếu ô hoặc sai dạng: báo lỗi từng ô, không tạo yêu cầu', function (array $change, string $field) {
    ($this->ask)('ra-key-0003', ['refund_account' => [...$this->account, ...$change]])->assertUnprocessable()->assertJsonPath('error.details.0.field', "refund_account.{$field}");
    expect(ReturnRequest::query()->count())->toBe(0)->and(RefundAccount::query()->count())->toBe(0);
})->with([
    'thiếu ngân hàng' => [['bank_name' => ''], 'bank_name'],
    'thiếu tên chủ' => [['account_holder' => null], 'account_holder'],
    'thiếu số' => [['account_number' => ''], 'account_number'],
    'số có ký tự lạ' => [['account_number' => '0011/2233'], 'account_number'],
    'số quá ngắn' => [['account_number' => '12'], 'account_number'],
]);

it('cổng tự hoàn được: form không hỏi, tài khoản gửi thừa không lưu', function () {
    app(Extensions::class)->tag([FakeOnlineGateway::class], PaymentGateway::TAG);
    Payment::query()->update(['gateway_code' => 'fake_online']);

    $this->getJson("{$this->url}/form", $this->token)->assertJsonPath('data.refund_account_needed', false);
    ($this->ask)('ra-key-0004', ['refund_account' => $this->account])->assertCreated();
    expect(RefundAccount::query()->count())->toBe(0);
});

it('nhân viên: nhập khi tạo yêu cầu hộ; người không được hoàn tiền chỉ thấy số đã che', function () {
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'returns.view', 'returns.manage', 'payments.confirm']), 'staff');
    $this->get("/admin/returns/returns/create/{$this->order->id}")->assertInertia(fn (Assert $page) => $page->where('refundAccount', ['saved' => null]));

    $payload = ['order_id' => $this->order->id, 'lines' => [$this->lineId => 1], 'reason_code' => 'defective'];
    $this->post('/admin/returns/returns', [...$payload, 'refund_account' => ['bank_name' => 'ACB']])->assertSessionHasErrors('refund_account.account_number');
    $this->post('/admin/returns/returns', [...$payload, 'refund_account' => $this->account])->assertSessionHasNoErrors();

    $return = ReturnRequest::query()->sole();
    $this->get("/admin/returns/returns/{$return->id}")->assertInertia(fn (Assert $page) => $page->where('refundAccount.saved', 'Vietcombank · ****3344'));
    $panel = fn () => collect($this->get("/admin/orders/orders/{$this->order->id}")->viewData('page')['props']['panels'])->firstWhere('title', 'Thanh toán');
    $masked = $panel();
    expect(json_encode($masked))->toContain('****3344')->not->toContain('001100223344')->not->toContain('NGUYEN THI LAN');

    $this->actingAs(T::staff(['admin.access', 'orders.view', 'returns.view', 'payments.refund']), 'staff');
    $this->get("/admin/returns/returns/{$return->id}")->assertInertia(fn (Assert $page) => $page->where('refundAccount.saved', 'Vietcombank · 001100223344 · NGUYEN THI LAN'));
    $edit = collect($panel()['actions'])->firstWhere('key', 'refund-account');
    expect(collect($edit['fields'])->pluck('value', 'key')->all())->toBe(['bank_name' => 'Vietcombank', 'account_number' => '001100223344', 'account_holder' => 'NGUYEN THI LAN']);
});

it('khoản hoàn chờ chuyển trả hiện tài khoản; nhập ở trang đơn cần quyền ghi nhận tiền hoặc hoàn tiền', function () {
    $url = "/admin/payment/orders/{$this->order->id}/refund-account";
    $this->actingAs(T::staff(['admin.access', 'payments.view']), 'staff');
    $this->post($url, $this->account)->assertForbidden();

    $this->actingAs(T::staff(['admin.access', 'payments.view', 'payments.confirm', 'payments.refund']), 'staff');
    $payment = Payment::query()->sole();
    if (! $payment->status->hasCollected()) {
        $this->post("/admin/payment/payments/{$payment->id}/collect", ['note' => 'Shipper nộp'])->assertSessionHasNoErrors();
    }
    $this->post("/admin/payment/payments/{$payment->id}/refunds", ['amount' => 100_000, 'reason' => 'Trả hàng', 'idempotency_key' => 'ra1'])->assertSessionHasNoErrors();
    $this->get('/admin/payment/payments')->assertInertia(fn (Assert $page) => $page->where('refunds.0.account', null));

    $this->post($url, ['bank_name' => 'ACB'])->assertSessionHasErrors(['account_number', 'account_holder']);
    $this->post('/admin/payment/orders/999999/refund-account', $this->account)->assertNotFound();
    $this->post($url, $this->account)->assertSessionHasNoErrors();
    $this->get('/admin/payment/payments')->assertInertia(fn (Assert $page) => $page
        ->where('refunds.0.account', ['bank' => 'Vietcombank', 'number' => '001100223344', 'holder' => 'NGUYEN THI LAN']));

    $this->actingAs(T::staff(['admin.access', 'payments.view']), 'staff');
    $this->get('/admin/payment/payments')->assertInertia(fn (Assert $page) => $page->where('refunds.0.account', ['bank' => 'Vietcombank', 'number' => '****3344', 'holder' => null]));
});

it('khách bị ẩn danh hoá thì tài khoản bị xoá; mất sự kiện thì vani:customers:replay xoá bù', function () {
    ($this->ask)('ra-key-0005', ['refund_account' => $this->account])->assertCreated();
    expect(RefundAccount::query()->count())->toBe(1);

    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(AccountLifecycle::class)->anonymize((int) $this->order->customer_id, 'staff'));

    expect(RefundAccount::query()->count())->toBe(0);

    // Sự kiện mất ngay sau commit: hồ sơ đã ẩn danh nhưng tài khoản còn nằm lại.
    RefundAccount::query()->create(['order_id' => $this->order->id, 'bank_name' => 'ACB', 'account_number' => '123456', 'account_holder' => 'LAN', 'source' => 'customer']);
    $this->travel(11)->minutes();
    $this->artisan('vani:customers:replay')->assertSuccessful();
    expect(RefundAccount::query()->count())->toBe(0);
});

$withAccount = function (): int {
    ($this->ask)('ra-key-data', ['refund_account' => $this->account, 'note' => 'Khoá kéo bị kẹt'])->assertCreated();

    return (int) $this->order->customer_id;
};
PersonalDataProviderContract::define('returns', fn () => app(ReturnsPersonalData::class), customer: $withAccount);
PersonalDataProviderContract::define('refund accounts', fn () => app(RefundAccountsPersonalData::class), customer: $withAccount);

it('L161: bản sao dữ liệu cá nhân có yêu cầu đổi trả, tài khoản nhận hoàn (che số) và tin đã gửi', function () use ($withAccount) {
    $customerId = $withAccount->call($this);
    $sections = array_column(app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(AccountLifecycle::class)->export($customerId))['sections'], null, 'code');

    expect($sections['returns']['label'])->toBe('Yêu cầu đổi trả')
        ->and($sections['returns']['entries'])->toHaveCount(1)
        ->and($sections['returns']['entries'][0]['item'])->toBe(ReturnRequest::query()->sole()->number)
        ->and($sections['returns']['entries'][0]['content'])->toContain('Lỗi sản phẩm', 'Đầm lụa', '× 1', 'Khoá kéo bị kẹt')
        ->and($sections['refund_accounts']['entries'][0])->toMatchArray(['item' => $this->order->number, 'content' => 'Vietcombank · ****3344 · NGUYEN THI LAN'])
        ->and(array_column($sections['messages']['entries'], 'content'))->each->toBe('Email')
        ->and(json_encode($sections))->not->toContain('001100223344');
});
