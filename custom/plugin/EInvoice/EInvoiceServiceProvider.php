<?php

declare(strict_types=1);

namespace Plugin\EInvoice;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\PluginServiceProvider;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Ordering\Events\OrderCancelled;
use Modules\Ordering\Events\OrderCompleted;
use Modules\Ordering\Events\OrderDelivered;
use Modules\Returns\Events\ReturnResolved;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Storefront\Contracts\StorefrontEnricher;
use Plugin\EInvoice\Application\BuyerDetails;
use Plugin\EInvoice\Application\EInvoiceSettings;
use Plugin\EInvoice\Application\Invoices;
use Plugin\EInvoice\Console\ProcessCommand;
use Plugin\EInvoice\Console\VerifyInvoicesCommand;
use Plugin\EInvoice\Contracts\EInvoiceProvider;
use Plugin\EInvoice\Database\EInvoiceDemoContent;
use Plugin\EInvoice\Infrastructure\ManualProvider;
use Plugin\EInvoice\Infrastructure\OrderInvoiceEnricher;
use Plugin\EInvoice\Infrastructure\OrderInvoicePanel;

/**
 * Khung hoá đơn điện tử (docs/05-plugin/specs/einvoice.md): thu thông tin xuất hoá đơn công ty ở checkout, tự lập hoá đơn
 * khi giao thành công (hoặc khi hoàn tất / bấm tay), hàng đợi phát hành có thử lại, hoá đơn điều chỉnh khi trả hàng.
 * Nhà cung cấp là plugin riêng đóng góp {@see EInvoiceProvider}; có sẵn `manual` (nhập số hoá đơn xuất nơi khác).
 */
final class EInvoiceServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.einvoice';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-einvoice');
        if ($this->app->runningInConsole() && ! $this->app->isProduction()) {
            $this->contribute(DemoContent::TAG, EInvoiceDemoContent::class);
        }
        $this->permissions([
            'einvoice.view' => 'vani-einvoice::texts.permissions.view',
            'einvoice.manage' => 'vani-einvoice::texts.permissions.manage',
        ], [PermissionRegistry::PRESET_ORDER_OPS]);
        $this->registerSettings();
        $this->contribute(EInvoiceProvider::TAG, ManualProvider::class);

        $this->collectAtCheckout();
        $this->issueOnOrderEvents();

        $this->adminMenu('invoices', 'vani-einvoice::texts.menu.invoices', 'admin.plugins.vani-einvoice.invoices.index', 'einvoice.view', 60, 'sales');
        $this->adminRoutes($this->pluginPath('Http/routes/admin.php'));
        $this->adminPages('EInvoice', $this->pluginPath('Resources/js/Pages'));
        $this->onSlot('vani.admin.order.sidebar', fn (OrderDetail $order): ?array => $this->app->make(OrderInvoicePanel::class)($order));
        $this->onSlot('vani.admin.order.timeline', fn (OrderDetail $order): array => $this->app->make(OrderInvoicePanel::class)->timeline($order));
        $this->contribute(StorefrontEnricher::TAG, OrderInvoiceEnricher::class);

        $this->schedule(function (Schedule $schedule): void {
            $schedule->command('vani:einvoice:process')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
            $schedule->command('vani:einvoice:verify')->dailyAt('04:15')->withoutOverlapping()->onOneServer();
        });
        $this->operationTasks([
            new OperationTask('einvoice.process', 'vani:einvoice:process', 'vani-einvoice::texts.operations.process.label', 'vani-einvoice::texts.operations.process.description', OperationTask::ORDERS),
            new OperationTask('einvoice.verify', 'vani:einvoice:verify', 'vani-einvoice::texts.operations.verify.label', 'vani-einvoice::texts.operations.verify.description', OperationTask::ORDERS),
        ]);
        if ($this->app->runningInConsole()) {
            $this->commands([ProcessCommand::class, VerifyInvoicesCommand::class]);
        }
    }

    private function registerSettings(): void
    {
        $key = fn (string $name): string => "vani-einvoice::texts.settings.{$name}";
        $this->settings([
            ['key' => 'issuer_name', 'label' => $key('issuer_name'), 'type' => 'string'],
            ['key' => 'issuer_tax_code', 'label' => $key('issuer_tax_code'), 'type' => 'string', 'rules' => ['nullable', 'regex:'.BuyerDetails::TAX_CODE_PATTERN]],
            ['key' => 'issuer_address', 'label' => $key('issuer_address'), 'type' => 'string'],
            ['key' => 'template_code', 'label' => $key('template_code'), 'type' => 'string', 'help' => $key('template_code_help')],
            ['key' => 'series', 'label' => $key('series'), 'type' => 'string', 'help' => $key('series_help')],
            ['key' => 'provider', 'label' => $key('provider'), 'type' => 'string', 'default' => ManualProvider::CODE, 'help' => $key('provider_help')],
            ['key' => 'issue_on', 'label' => $key('issue_on'), 'type' => 'select', 'default' => EInvoiceSettings::ISSUE_DELIVERED, 'options' => [
                EInvoiceSettings::ISSUE_DELIVERED => $key('issue_on_delivered'),
                EInvoiceSettings::ISSUE_COMPLETED => $key('issue_on_completed'),
                EInvoiceSettings::ISSUE_MANUAL => $key('issue_on_manual'),
            ]],
            ['key' => 'consumer_invoices', 'label' => $key('consumer_invoices'), 'type' => 'bool', 'default' => true, 'help' => $key('consumer_invoices_help')],
            ['key' => 'shipping_tax_rate_bp', 'label' => $key('shipping_tax_rate_bp'), 'type' => 'int', 'default' => 1000, 'rules' => ['min:0', 'max:10000'], 'help' => $key('shipping_tax_rate_bp_help')],
        ]);
    }

    /**
     * Ô "Xuất hoá đơn công ty" ở checkout: kiểm tra khi bật, lưu vào orders.meta["vani.einvoice"].
     */
    private function collectAtCheckout(): void
    {
        $key = fn (string $name): string => "vani-einvoice::texts.checkout.{$name}";
        $this->checkoutFields([
            FieldDefinition::bool('company_invoice', $key('company_invoice')),
            FieldDefinition::string('company_name', $key('company_name')),
            FieldDefinition::string('tax_code', $key('tax_code'), max: 14),
            FieldDefinition::string('company_address', $key('company_address'), max: 500),
            FieldDefinition::string('invoice_email', $key('invoice_email'), help: $key('invoice_email_help')),
        ]);
        $this->onValidate('vani.checkout.before_validate', function (CheckoutRequest $request): array {
            $buyer = self::checkoutBuyer($request);
            if ($buyer === null) {
                return [];
            }
            $errors = [];
            foreach (['company_name', 'tax_code', 'company_address'] as $field) {
                if ($buyer[$field] === '') {
                    $errors[] = __('vani-einvoice::texts.checkout.required', ['field' => __("vani-einvoice::texts.checkout.{$field}")]);
                }
            }
            if ($buyer['tax_code'] !== '' && preg_match(BuyerDetails::TAX_CODE_PATTERN, $buyer['tax_code']) !== 1) {
                $errors[] = __('vani-einvoice::texts.buyer.tax_code_invalid');
            }
            if ($buyer['invoice_email'] !== '' && filter_var($buyer['invoice_email'], FILTER_VALIDATE_EMAIL) === false) {
                $errors[] = __('vani-einvoice::texts.checkout.invoice_email_invalid');
            }

            return $errors;
        });
        $this->onFilter('vani.order.before_create', function (array $meta, CheckoutRequest $request): array {
            $buyer = self::checkoutBuyer($request);
            if ($buyer !== null) {
                $meta[self::ID] = ['company' => true, 'company_name' => $buyer['company_name'], 'tax_code' => $buyer['tax_code'],
                    'company_address' => $buyer['company_address'], 'invoice_email' => $buyer['invoice_email'] === '' ? null : $buyer['invoice_email']];
            }

            return $meta;
        });
    }

    /**
     * Thông tin công ty khách nhập (đã trim); null = khách không yêu cầu hoá đơn công ty.
     *
     * @return array{company_name: string, tax_code: string, company_address: string, invoice_email: string}|null
     */
    private static function checkoutBuyer(CheckoutRequest $request): ?array
    {
        $extra = $request->extra[self::ID] ?? [];
        if (! filter_var($extra['company_invoice'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }
        $text = fn (string $field): string => trim((string) ($extra[$field] ?? ''));

        return ['company_name' => $text('company_name'), 'tax_code' => str_replace(' ', '', $text('tax_code')), 'company_address' => $text('company_address'), 'invoice_email' => $text('invoice_email')];
    }

    private function issueOnOrderEvents(): void
    {
        $issueWhen = function (string $moment, int $orderId): void {
            if ($this->app->make(EInvoiceSettings::class)->issueOn() === $moment) {
                $this->app->make(Invoices::class)->requestFor($orderId);
            }
        };
        $this->onEvent(OrderDelivered::class, fn (OrderDelivered $event) => $issueWhen(EInvoiceSettings::ISSUE_DELIVERED, $event->orderId));
        $this->onEvent(OrderCompleted::class, fn (OrderCompleted $event) => $issueWhen(EInvoiceSettings::ISSUE_COMPLETED, $event->orderId));
        $this->onEvent(OrderCancelled::class, fn (OrderCancelled $event) => $this->app->make(Invoices::class)->orderCancelled($event->orderId));
        $this->onEvent(ReturnResolved::class, function (ReturnResolved $event): void {
            $this->app->make(Invoices::class)->adjustForReturn($event->orderId, $event->returnId, $event->lines);
        });
    }
}
