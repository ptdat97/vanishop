<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Testing\DemoContentContract;
use Modules\Extension\Testing\FakeDemoStore;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Events\OrderCancelled;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Testing\StorefrontEnricherContract;
use Plugin\EInvoice\Application\Invoices;
use Plugin\EInvoice\Console\ProcessCommand;
use Plugin\EInvoice\Console\VerifyInvoicesCommand;
use Plugin\EInvoice\Contracts\EInvoiceProvider;
use Plugin\EInvoice\Contracts\EInvoiceRejected;
use Plugin\EInvoice\Database\EInvoiceDemoContent;
use Plugin\EInvoice\Domain\InvoiceStatus;
use Plugin\EInvoice\EInvoiceServiceProvider;
use Plugin\EInvoice\Infrastructure\OrderInvoiceEnricher;
use Plugin\EInvoice\Persistence\Invoice;
use Plugin\EInvoice\Tests\Feature\FakeEInvoiceProvider;

require_once __DIR__.'/../../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/EInvoiceTestSupport.php';

beforeEach(function () {
    C::freeShipping();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(PluginManager::class)->install(EInvoiceServiceProvider::ID);
        app(PluginManager::class)->enable(EInvoiceServiceProvider::ID);
    });
    app()->register(EInvoiceServiceProvider::class);
    // Provider đăng ký giữa chừng: Artisan có thể đã dựng nên commands() của provider không tới — đăng ký trực tiếp.
    app(Kernel::class)->registerCommand(app(ProcessCommand::class));
    app(Kernel::class)->registerCommand(app(VerifyInvoicesCommand::class));
    FakeEInvoiceProvider::reset();
    app(Extensions::class)->contribute(EInvoiceProvider::TAG, FakeEInvoiceProvider::class, EInvoiceServiceProvider::ID);
    $this->setting = fn (string $key, mixed $value) => app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(Settings::class)->set(EInvoiceServiceProvider::ID, $key, $value));
    ($this->setting)('issuer_name', 'Công ty TNHH Vani');
    ($this->setting)('issuer_tax_code', '0100109106');

    C::autoConfirmCod();
    ['s' => $this->s] = C::store();
    $this->api = '/api/storefront/v1';
    $this->place = function (array $extra = []) {
        $created = $this->postJson("{$this->api}/carts")->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 2], $headers)->assertOk();

        return $this->postJson("{$this->api}/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 600_000, ...($extra === [] ? [] : ['extra' => [EInvoiceServiceProvider::ID => $extra]])]),
            [...$headers, 'Idempotency-Key' => "k-{$cart}"]);
    };
    $this->company = ['company_invoice' => true, 'company_name' => 'Công ty CP Lan Anh', 'tax_code' => '0312345678', 'company_address' => '2 Lê Lợi, Q1, TP.HCM', 'invoice_email' => 'ketoan@lananh.vn'];
    $this->deliver = function (): void {
        app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
            $shipment = Shipment::query()->latest('id')->firstOrFail();
            $service = app(FulfillmentService::class);
            $service->book($shipment->id, 'T'.$shipment->id);
            foreach ([ShipmentStatus::PickedUp, ShipmentStatus::Delivered] as $status) {
                $service->updateStatus($shipment->id, $status, "test:{$shipment->id}:{$status->value}", 'staff');
            }
        });
    };
    $this->returnOne = function (string $token): ReturnRequest {
        $order = Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
        $lineId = $order->lines()->value('id');
        $this->postJson("{$this->api}/orders/{$order->public_id}/returns", ['lines' => [['order_line_id' => $lineId, 'quantity' => 1]], 'reason_code' => 'wrong_size'],
            ['X-Vani-Order-Token' => $token, 'Idempotency-Key' => 'einvoice-return-01'])->assertCreated();
        $return = ReturnRequest::query()->latest('id')->firstOrFail();
        $this->actingAs(T::staff(['admin.access', 'returns.view', 'returns.manage', 'returns.refund']), 'staff');
        $admin = "/admin/returns/returns/{$return->id}";
        $this->post("{$admin}/transition", ['to' => 'approved', 'lock_version' => $return->fresh()->lock_version])->assertSessionHasNoErrors();
        $this->post("{$admin}/receive", ['conditions' => []])->assertSessionHasNoErrors();
        $this->post("{$admin}/resolve", ['amount' => 300_000])->assertSessionHasNoErrors();

        return $return;
    };
    $this->manager = fn () => $this->actingAs(T::staff(['admin.access', 'orders.view', 'einvoice.view', 'einvoice.manage']), 'staff');
});

// R26: enricher chạy bộ contract test của Core trên đơn đã giao có hoá đơn đã phát hành.
StorefrontEnricherContract::define('vani.einvoice order', fn () => app(OrderInvoiceEnricher::class), items: function (): array {
    (test()->setting)('provider', 'fake');
    $placed = (test()->place)()->assertCreated();
    (test()->deliver)();

    return [['id' => $placed->json('data.id')], ['id' => '01JORDERB']];
});

it('khách xuất hoá đơn công ty: lưu vào đơn, giao thành công thì phát hành qua nhà cung cấp', function () {
    ($this->setting)('provider', 'fake');
    ($this->place)($this->company)->assertCreated();
    $order = Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    expect($order->meta[EInvoiceServiceProvider::ID])->toMatchArray(['company' => true, 'tax_code' => '0312345678', 'company_name' => 'Công ty CP Lan Anh']);

    ($this->deliver)();

    $invoice = Invoice::query()->sole();
    $draft = FakeEInvoiceProvider::$drafts[0];
    expect($invoice->status)->toBe(InvoiceStatus::Issued)
        ->and($invoice->number)->toBe('0000001')
        ->and($invoice->total_amount)->toBe($order->total_amount)
        ->and($draft->buyer->taxCode)->toBe('0312345678')
        ->and($draft->buyer->email)->toBe('ketoan@lananh.vn')
        ->and($draft->issuer->taxCode)->toBe('0100109106')
        ->and(array_column(array_map(fn (mixed $line) => $line->toArray(), $draft->lines), 'kind'))->toContain('goods')
        ->and($draft->total->amount)->toBe($order->total_amount)
        ->and($draft->lines[0]->quantity)->toBe(2);
});

it('MST sai hoặc thiếu thông tin công ty bị từ chối ở checkout', function () {
    ($this->place)([...$this->company, 'tax_code' => '12345'])->assertStatus(422);
    $issues = ($this->place)([...$this->company, 'company_name' => '', 'company_address' => ' '])->assertStatus(422)->json('error.details.issues');
    expect(array_column($issues, 'field'))->toBe(['extra.vani.einvoice.company_name', 'extra.vani.einvoice.company_address']);
    // Bỏ tích: chữ đã gõ dở không bị kiểm, đơn không có thông tin công ty.
    ($this->place)([...$this->company, 'company_invoice' => false, 'tax_code' => ''])->assertCreated();
    expect(isset(Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail()->meta[EInvoiceServiceProvider::ID]))->toBeFalse();
    ($this->place)([...$this->company, 'tax_code' => '0312345678-001'])->assertCreated();
});

it('nhà cung cấp nhập tay: chờ nhập số; nhân viên nhập số → đã phát hành, khách thấy trên đơn', function () {
    $placed = ($this->place)()->assertCreated();
    ($this->deliver)();
    $invoice = Invoice::query()->sole();
    expect($invoice->status)->toBe(InvoiceStatus::Pending)
        ->and($invoice->provider)->toBe('manual')
        ->and($invoice->error)->toBe(__('vani-einvoice::texts.invoices.awaiting_manual_number'));

    ($this->manager)();
    $this->post("/admin/plugins/vani-einvoice/invoices/{$invoice->id}/record", ['number' => '0000123', 'series' => 'C26TAA', 'lookup_code' => 'ABC', 'lookup_url' => 'https://tracuu.example/abc'])
        ->assertSessionHasNoErrors();
    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Issued);

    $order = $this->getJson("{$this->api}/orders/{$placed->json('data.id')}", ['X-Vani-Order-Token' => $placed->json('data.access_token')])->assertOk();
    expect($order->json('data.extensions')[EInvoiceServiceProvider::ID]['invoices'][0])->toMatchArray(['number' => '0000123', 'series' => 'C26TAA', 'lookup_url' => 'https://tracuu.example/abc']);
});

it('lỗi tạm thì hẹn thử lại; hết hạn chờ thì lệnh định kỳ phát hành', function () {
    ($this->setting)('provider', 'fake');
    FakeEInvoiceProvider::$failures = [EInvoiceRejected::temporary('Hệ thống bận')];
    ($this->place)()->assertCreated();
    ($this->deliver)();

    $invoice = Invoice::query()->sole();
    expect($invoice->status)->toBe(InvoiceStatus::Pending)->and($invoice->attempts)->toBe(1)->and($invoice->next_attempt_at)->not->toBeNull();

    $this->travel(10)->minutes();
    $this->artisan('vani:einvoice:process')->assertSuccessful();
    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Issued);
});

it('tiến trình phát hành bị ngắt giữa chừng (kẹt "đang phát hành") → lệnh định kỳ gửi lại theo cùng mã tham chiếu', function () {
    ($this->setting)('provider', 'fake');
    FakeEInvoiceProvider::$failures = [EInvoiceRejected::temporary('Hệ thống bận')];
    ($this->place)()->assertCreated();
    ($this->deliver)();
    $invoice = Invoice::query()->sole();
    // Worker chết sau khi giành quyền, trước khi nhà cung cấp trả lời.
    Invoice::query()->whereKey($invoice->id)->update(['status' => InvoiceStatus::Issuing->value, 'next_attempt_at' => null]);

    $this->travel(5)->minutes();
    $this->artisan('vani:einvoice:process')->assertSuccessful();
    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Issuing);

    $this->travel(15)->minutes();
    $this->artisan('vani:einvoice:process')->assertSuccessful();
    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Issued);
});

it('dữ liệu sai thì báo lỗi, nhân viên sửa người mua rồi phát hành lại', function () {
    ($this->setting)('provider', 'fake');
    FakeEInvoiceProvider::$failures = [EInvoiceRejected::invalid('MST không tồn tại')];
    ($this->place)($this->company)->assertCreated();
    ($this->deliver)();
    $invoice = Invoice::query()->sole();
    expect($invoice->status)->toBe(InvoiceStatus::Failed)->and($invoice->error)->toBe('MST không tồn tại');

    ($this->manager)();
    $url = "/admin/plugins/vani-einvoice/invoices/{$invoice->id}";
    $this->post("{$url}/buyer", ['name' => 'Công ty CP Lan Anh', 'tax_code' => '0312345679', 'address' => '2 Lê Lợi'])->assertSessionHasNoErrors();
    $this->post("{$url}/retry")->assertSessionHasNoErrors();

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Issued)
        ->and(FakeEInvoiceProvider::$drafts[0]->buyer->taxCode)->toBe('0312345679');
});

it('tắt hoá đơn khách lẻ: đơn không yêu cầu hoá đơn công ty thì không lập', function () {
    ($this->setting)('consumer_invoices', false);
    ($this->place)()->assertCreated();
    ($this->deliver)();

    expect(Invoice::query()->count())->toBe(0);
});

it('đơn huỷ khi hoá đơn còn chờ thì hoá đơn bị huỷ theo', function () {
    ($this->setting)('issue_on', 'manual');
    ($this->place)()->assertCreated();
    $order = Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    expect(Invoice::query()->count())->toBe(0);

    ($this->manager)();
    $this->post("/admin/plugins/vani-einvoice/orders/{$order->id}/invoice")->assertSessionHasNoErrors();
    Event::dispatch(new OrderCancelled($order->id, $order->public_id, $order->reservation_key, 'customer', 'staff'));

    expect(Invoice::query()->sole()->status)->toBe(InvoiceStatus::Cancelled);
});

it('trả hàng sau khi đã xuất hoá đơn → hoá đơn điều chỉnh giảm', function () {
    ($this->setting)('provider', 'fake');
    $placed = ($this->place)()->assertCreated();
    ($this->deliver)();
    $return = ($this->returnOne)($placed->json('data.access_token'));

    $adjustment = Invoice::query()->where('kind', 'adjustment')->sole();
    expect($adjustment->status)->toBe(InvoiceStatus::Issued)
        ->and($adjustment->return_id)->toBe($return->id)
        ->and($adjustment->total_amount)->toBe(300_000)
        ->and(FakeEInvoiceProvider::$drafts[1]->lines[0]->quantity)->toBe(1);
});

it('mất sự kiện giao hàng: vani:einvoice:verify báo đơn chưa có hoá đơn, không tự lập; lập xong thì hết báo (L127)', function () {
    ($this->setting)('issue_on', 'manual');
    ($this->place)()->assertCreated();
    ($this->deliver)();
    ($this->setting)('issue_on', 'delivered');
    $order = Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    $this->artisan('vani:einvoice:verify')->assertSuccessful(); // vừa giao: listener có thể còn đang chạy
    $this->travel(11)->minutes();

    $this->artisan('vani:einvoice:verify')->expectsOutputToContain("{$order->number}: chưa có hoá đơn")->assertFailed();
    expect(Invoice::query()->count())->toBe(0);

    app(Invoices::class)->requestFor($order->id);
    $this->artisan('vani:einvoice:verify')->assertSuccessful();
});

it('đơn chưa có hoá đơn đúng theo cài đặt thì vani:einvoice:verify không báo', function (string $setting, mixed $value) {
    ($this->setting)('issue_on', 'manual');
    ($this->place)()->assertCreated();
    ($this->deliver)();
    ($this->setting)('issue_on', 'delivered');
    ($this->setting)($setting, $value);
    $this->travel(11)->minutes();

    $this->artisan('vani:einvoice:verify')->assertSuccessful();
})->with(['lập tay' => ['issue_on', 'manual'], 'chờ hoàn tất' => ['issue_on', 'completed'], 'khách lẻ không cần' => ['consumer_invoices', false]]);

it('mất sự kiện trả hàng: vani:einvoice:verify lập bù đúng một hoá đơn điều chỉnh (L127)', function () {
    ($this->setting)('provider', 'fake');
    $placed = ($this->place)()->assertCreated();
    ($this->deliver)();
    $return = ($this->returnOne)($placed->json('data.access_token'));
    // Sự kiện mất = hoá đơn điều chỉnh chưa từng được lập.
    Invoice::query()->where('kind', 'adjustment')->delete();
    $this->travel(11)->minutes();

    $this->artisan('vani:einvoice:verify')->assertSuccessful();
    $this->artisan('vani:einvoice:verify')->assertSuccessful();

    $adjustment = Invoice::query()->where('kind', 'adjustment')->sole();
    expect($adjustment->return_id)->toBe($return->id)
        ->and($adjustment->status)->toBe(InvoiceStatus::Issued)
        ->and($adjustment->total_amount)->toBe(300_000);
});

it('mất sự kiện huỷ đơn: vani:einvoice:process huỷ hoá đơn còn chờ, không gửi nhà cung cấp (L127)', function () {
    ($this->setting)('issue_on', 'manual');
    ($this->place)()->assertCreated();
    $order = Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    app(Invoices::class)->requestFor($order->id);
    ($this->setting)('provider', 'fake');
    $order->update(['order_status' => 'cancelled']);
    $this->travel(2)->days();

    $this->artisan('vani:einvoice:process')->assertSuccessful();

    expect(Invoice::query()->sole()->status)->toBe(InvoiceStatus::Cancelled)
        ->and(FakeEInvoiceProvider::$drafts)->toBe([]);
});

it('thẻ trên trang đơn và danh sách theo quyền', function () {
    ($this->place)()->assertCreated();
    $order = Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    app(Invoices::class)->requestFor($order->id);

    $this->actingAs(T::staff(['admin.access', 'orders.view']), 'staff');
    $this->get('/admin/plugins/vani-einvoice/invoices')->assertForbidden();

    $this->actingAs(T::staff(['admin.access', 'orders.view', 'einvoice.view']), 'staff');
    $this->get('/admin/plugins/vani-einvoice/invoices')->assertOk()->assertInertia(fn (mixed $page) => $page->component('EInvoice::Invoices/Index')->where('pagination.total', 1)->has('invoices', 1));
    $this->post('/admin/plugins/vani-einvoice/invoices/'.Invoice::query()->value('id').'/retry')->assertForbidden();
    $this->get("/admin/orders/orders/{$order->id}")->assertOk()->assertInertia(fn (mixed $page) => $page->where('panels', fn (mixed $panels) => collect($panels)
        ->contains(fn (mixed $panel) => $panel['title'] === __('vani-einvoice::texts.panel.title') && $panel['actions'] === []))
        ->where('timeline', fn (mixed $timeline) => ($invoices = collect($timeline)->filter(fn (mixed $entry) => str_starts_with($entry['title'], 'Hoá đơn điện tử')))->isNotEmpty()
            && $invoices->every(fn (mixed $entry) => $entry['kind'] === 'payment')));
});

DemoContentContract::define('vani.einvoice', fn () => app(EInvoiceDemoContent::class), function (): FakeDemoStore {
    (test()->place)()->assertCreated();
    (test()->deliver)();

    return new FakeDemoStore;
});

it('đơn USD: không tự lập hoá đơn và không báo thiếu; nhân viên vẫn lập được, danh sách hiện đúng tiền tệ (ADR-061)', function () {
    ($this->place)()->assertCreated();
    $order = Order::query()->withoutGlobalScopes()->sole();
    DB::table('orders')->where('id', $order->id)->update(['currency_code' => 'USD']);
    ($this->deliver)();
    $this->travel(20)->minutes();

    expect(Invoice::query()->exists())->toBeFalse();
    $this->artisan('vani:einvoice:verify')->assertSuccessful();

    app(Invoices::class)->requestFor($order->id, 'staff', force: true);
    ($this->manager)();
    $this->get('/admin/plugins/vani-einvoice/invoices')->assertInertia(fn (Assert $page) => $page->where('invoices.0.currency', 'USD'));
});
