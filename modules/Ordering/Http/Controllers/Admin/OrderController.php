<?php

declare(strict_types=1);

namespace Modules\Ordering\Http\Controllers\Admin;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Extension\Contracts\AdminScreen;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Facades\Hook;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Identity\Contracts\StaffNames;
use Modules\Ordering\Application\AdminQueries;
use Modules\Ordering\Application\CancellationReasons;
use Modules\Ordering\Application\CommercialInvoice;
use Modules\Ordering\Application\CustomerStatusLabel;
use Modules\Ordering\Application\LineVariantChoices;
use Modules\Ordering\Application\OrderAdditions;
use Modules\Ordering\Application\OrderCommands;
use Modules\Ordering\Application\OrderQueries;
use Modules\Ordering\Application\OrderReplacements;
use Modules\Ordering\Application\OrderShowData;
use Modules\Ordering\Application\OrderStatusChanger;
use Modules\Ordering\Application\OrderWork;
use Modules\Ordering\Contracts\Data\LineCancellationCause;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Ordering\Contracts\Data\OrderLineComponent;
use Modules\Ordering\Contracts\Data\OrderPermissions;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\Data\OrderStatusActionView;
use Modules\Ordering\Contracts\Data\RiskSignal;
use Modules\Ordering\Contracts\OrderActionRejected;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Contracts\OrderRisks;
use Modules\Ordering\Contracts\OrderStatusAction;
use Modules\Ordering\Contracts\PackingSlipTemplate;
use Modules\Ordering\Domain\OrderPolicy;
use Modules\Ordering\Domain\OrderStage;
use Modules\Ordering\Domain\OrderStateMachine;
use Modules\Ordering\Domain\PaymentStatus;
use Modules\Ordering\Http\Requests\OrderPhoneRequest;
use Modules\Ordering\Http\Requests\ShippingAddressRequest;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Persistence\Models\OrderLine;
use Modules\Pricing\Contracts\PriceListNames;
use Modules\Shared\Contracts\ShippingAddresses;
use Modules\Shared\Domain\BusinessRuleViolation;
use Modules\Shared\Http\BulkResult;
use Modules\Shared\Http\ListFilters;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Http\ListSort;
use Modules\Shared\Support\AddressLines;
use Modules\Shared\Support\Code128;
use Modules\Shared\Support\ContactMask;
use Modules\Shared\Support\Countries;
use Modules\Shared\Support\ExternalCalls;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\Phones;
use Modules\Shared\Support\SimpleXlsx;
use Modules\Shared\Support\StoreClock;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class OrderController
{
    private const array LIST_FILTER_KEYS = ['stage', 'aged', 'actionable', 'status', 'payment_status', 'payment_method', 'source', 'from', 'to', 'q', 'work_label', 'assignee'];

    public function __construct(private readonly Extensions $extensions, private readonly AdminQueries $queries, private readonly OrderShowData $showData) {}

    public function home(): RedirectResponse
    {
        Gate::authorize('orders.view');

        return redirect()->route('admin.orders.orders.index');
    }

    /**
     * Xuất đơn ra Excel theo đúng bộ lọc của danh sách (A8): `mode=orders` mỗi đơn một dòng, `mode=lines` mỗi dòng SKU một dòng.
     * Có dữ liệu cá nhân của khách → ghi audit.
     */
    public function export(Request $request, OrderQueries $queries, AdminScreen $screen, AuditLogger $audit): BinaryFileResponse
    {
        Gate::authorize('orders.export');
        $mode = $request->validate(['mode' => ['sometimes', Rule::in(['orders', 'lines'])]])['mode'] ?? 'orders';
        $keys = self::LIST_FILTER_KEYS;
        $filters = array_map(fn (mixed $value): string => is_scalar($value) ? (string) $value : '', array_replace(array_fill_keys($keys, ''), $request->only($keys)));
        // Không có quyền xem liên hệ: cột tên/SĐT/email/địa chỉ bị che (file vẫn đủ số liệu cho phân tích).
        $contacts = Gate::allows(OrderPermissions::CUSTOMER_CONTACTS);
        $rows = $queries->export([...$filters, 'ids' => $screen->filterIds('order', (array) $request->query('ext', []))], $mode, maskContacts: ! $contacts);
        $audit->record('orders.exported', 'order', null, ['mode' => $mode, 'rows' => count($rows) - 1, 'filters' => array_filter($filters), 'contacts' => $contacts]);

        $path = tempnam(sys_get_temp_dir(), 'vani-orders-').'.xlsx';
        SimpleXlsx::write($path, $rows, $mode === 'lines' ? 'Dong don' : 'Don hang');

        return response()->download($path, ($mode === 'lines' ? 'dong-don-' : 'don-hang-').now(StoreClock::timezone())->format('Ymd-Hi').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function index(Request $request, OrderQueries $queries, AdminScreen $screen, OrderStatusChanger $changer, OrderWork $work, StaffNames $staff): Response
    {
        Gate::authorize('orders.view');
        $request->validate([
            'actionable' => ['sometimes', 'boolean'],
        ]);
        $perPage = ListPage::perPage($request);
        $keys = self::LIST_FILTER_KEYS;
        $filters = array_map(fn (mixed $value): string => is_scalar($value) ? (string) $value : '', array_replace(array_fill_keys($keys, ''), $request->only($keys)));
        $extensionFilters = (array) $request->query('ext', []);
        $scoped = [...$filters, 'ids' => $screen->filterIds('order', $extensionFilters)];
        $sort = ListSort::fromRequest($request, ['number' => 'orders.placed_at', 'total' => 'orders.total_amount']);
        $contacts = Gate::allows(OrderPermissions::CUSTOMER_CONTACTS);
        // Tổng số = cộng số đếm theo bước (cùng bộ lọc trừ `stage`) — không đếm cả bảng lần thứ hai.
        $stageCounts = $queries->stageCounts($scoped);
        $page = $queries->search($scoped, $perPage, $sort, in_array($filters['stage'], OrderStage::STAGES, true) ? $stageCounts[$filters['stage']] : array_sum($stageCounts));
        $ids = collect($page->items())->pluck('id')->all();
        $workLabels = $work->labelsFor($ids);
        $assignees = $work->assignees();
        $assignedNames = $staff->names(array_values(array_diff($work->assignedIds(), array_keys($assignees))));
        $filterAssignees = $assignees + $assignedNames;

        $canManage = Gate::allows('orders.manage');
        $actions = [
            ...($canManage ? [['key' => 'confirm', 'label' => __('ordering::texts.order_controller.confirm_order'), 'url' => route('admin.orders.orders.bulk-confirm'), 'confirm' => true]] : []),
            ['key' => 'print', 'label' => __('ordering::texts.order_controller.print_packing_slip'), 'url' => route('admin.orders.orders.print'), 'confirm' => false, 'method' => 'get', 'target' => '_blank'],
        ];
        if ($canManage) {
            // Gửi yêu cầu xác nhận qua kênh của plugin (EP v3 X2): chỉ đơn đang "Cần xác nhận" được gửi, đơn khác bỏ qua.
            foreach ($this->showData->confirmationChannels() as $channel) {
                $actions[] = ['key' => "confirmation_{$channel->code()}", 'label' => __('ordering::texts.order_controller.send_confirmation_via_label', ['label' => $channel->label()]), 'url' => route('admin.orders.orders.bulk-confirmation', ['channel' => $channel->code()]), 'confirm' => true];
            }
            $actions[] = ['key' => 'status', 'label' => __('ordering::texts.order_controller.change_status'), 'url' => route('admin.orders.orders.bulk-status'), 'confirm' => true, 'fields' => [
                ['key' => 'status', 'label' => __('ordering::texts.order_controller.new_status'), 'required' => true, 'options' => array_map(fn (OrderStatus $status): array => ['value' => $status->value, 'label' => (string) __("ordering::labels.order_status.{$status->value}")], OrderStatus::cases())],
                ['key' => 'reason', 'label' => __('ordering::texts.order_controller.reason_recorded_each_order_s'), 'required' => true],
            ]];
        }
        // Sau thao tác của Ordering: của module Core khác (giao hàng…) rồi của plugin — một registry (AdminScreen).
        array_push($actions, ...$screen->actions('order', 'bulk'));

        $toConfirm = collect($page->items())->filter(fn (Order $order): bool => $order->getAttribute('stage') === 'to_confirm')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        // Tín hiệu rủi ro của plugin (EP v3 X2, OrderRiskSignal) cho dòng "Cần xác nhận" — một lần cho cả trang.
        $risks = app(OrderRisks::class)->forOrders($toConfirm);
        $histories = $queries->deliveryHistoryByPhone(collect($page->items())->filter(fn (Order $order): bool => $order->getAttribute('stage') === 'to_confirm')->map(fn (Order $order): string => (string) $order->customer_phone)->values()->all());

        return Inertia::render('Ordering::Orders/Index', [
            'baseUrl' => route('admin.orders.orders.index'),
            'exportUrl' => Gate::allows('orders.export') ? route('admin.orders.orders.export') : null,
            // Tạo đơn trong Admin (A8, module Checkout).
            'createUrl' => Gate::allows('orders.manage') && Route::has('admin.orders.new') ? route('admin.orders.new') : null,
            'filters' => $filters,
            'sort' => $sort?->toArray(),
            'stages' => OrderStage::STAGES,
            'actionableStages' => OrderStage::ACTIONABLE,
            'stageCounts' => $stageCounts,
            'agedCount' => $queries->agedCount(24),
            'statuses' => array_column(OrderStatus::cases(), 'value'),
            'work' => [
                'url' => $canManage ? route('admin.orders.orders.bulk-work') : null,
                'labels' => $work->labels(),
                'assignees' => $assignees,
                'filterAssignees' => $filterAssignees,
            ],
            'bulkStatus' => $canManage ? [
                'canOverride' => Gate::allows('orders.override_status'),
                'options' => array_values(array_map(fn (OrderStatus $status): array => [
                    'value' => $status->value,
                    'label' => (string) __("ordering::labels.order_status.{$status->value}"),
                    'reasons' => $changer->reasonOptions($status),
                ], array_filter(OrderStatus::cases(), fn (OrderStatus $status): bool => match ($status) {
                    OrderStatus::Pending => false,
                    OrderStatus::Cancelled => Gate::allows('orders.cancel'),
                    default => true,
                }))),
            ] : null,
            'paymentStatuses' => PaymentStatus::VALUES,
            'labels' => [...__('ordering::labels'), 'payment_method' => $this->paymentMethodLabels([$filters['payment_method'], ...collect($page->items())->pluck('payment_method')->all()])],
            // Chốt ① (ADR-046): đơn "Cần xác nhận" kèm lịch sử nhận hàng theo SĐT (đơn khác của SĐT) để xác nhận hàng loạt
            // mà không mở từng đơn.
            'orders' => collect($page->items())->map(fn (Order $order): array => $this->maskRow($contacts, [
                'id' => $order->id,
                'number' => $order->number,
                'work_labels' => $workLabels[$order->id] ?? [],
                'assignee' => $filterAssignees[$order->assignee_id] ?? null,
                'placed_at' => StoreClock::format($order->placed_at),
                'age_hours' => (int) floor($order->placed_at->diffInMinutes(now()) / 60),
                'customer' => (string) ($order->customer_snapshot['full_name'] ?? ''),
                'phone' => Phones::display($order->customer_phone),
                'province' => AddressLines::levels($order->shipping_address)[1],
                'items' => $order->lines->map(fn (OrderLine $line): array => ['sku' => $line->sku, 'quantity' => $line->quantity])->filter(fn (array $line): bool => $line['quantity'] > 0)->values()->all(),
                'total' => $order->total_amount,
                'currency' => $order->currency_code,
                'stage' => (string) $order->getAttribute('stage'),
                'delivery_issue' => $this->deliveryIssue($order),
                'order_status' => $order->order_status->value,
                'payment_status' => $order->payment_status,
                'payment_method' => $order->payment_method,
                'source' => $order->source,
                'label' => CustomerStatusLabel::of($order->order_status->value, (string) $order->payment_status, (string) $order->fulfillment_status, (string) $order->return_status)['label'],
                'risks' => array_map(fn (RiskSignal $signal): array => $signal->toArray(), $risks[$order->id] ?? []),
                'history' => $order->getAttribute('stage') === 'to_confirm' && isset($histories[(string) $order->customer_phone])
                    ? [...$histories[(string) $order->customer_phone], 'orders' => $histories[(string) $order->customer_phone]['orders'] - 1]
                    : null,
            ]))->all(),
            'pagination' => ListPage::props($page),
            'extensions' => [
                ...$screen->columns('order', $ids),
                'filters' => $screen->filters('order'),
                'filterValues' => $extensionFilters,
                'actions' => $actions,
            ],
            'tools' => $screen->tools('order'),
        ]);
    }

    public function bulkWork(Request $request, OrderWork $work): RedirectResponse
    {
        Gate::authorize('orders.view');
        Gate::authorize('orders.manage');

        $data = $request->validate([
            'ids' => ['required', 'array', 'list', 'max:100'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'assignee_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'add_labels' => ['sometimes', 'array', 'list', 'max:10'],
            'add_labels.*' => ['required', 'string', 'max:60'],
            'remove_labels' => ['sometimes', 'array', 'list', 'max:10'],
            'remove_labels.*' => ['required', 'string', 'max:60'],
        ]);
        $ids = array_map('intval', $data['ids']);
        unset($data['ids']);
        if (isset($data['assignee_id'])) {
            $data['assignee_id'] = (int) $data['assignee_id'];
        }

        return back()->with('success', __('ordering::messages.work_updated', $work->apply($ids, $data)));
    }

    public function show(Order $order, Request $request, OrderQueries $queries, AdminScreen $screen, ShippingAddresses $addresses, OrderReader $reader, PriceListNames $priceLists): Response
    {
        Gate::authorize('orders.view');
        $contacts = Gate::allows(OrderPermissions::CUSTOMER_CONTACTS);
        $detail = $queries->detail($order->loadMissing(['lines.components', 'adjustments', 'fees']), maskContacts: ! $contacts, includeWorkHistory: true);
        $canManage = Gate::allows('orders.manage');

        return Inertia::render('Ordering::Orders/Show', [
            'baseUrl' => route('admin.orders.orders.index'),
            'listUrl' => $this->ordersListUrl($request),
            // SĐT dạng trong nước (0912345678) — bản che đã ở dạng này; OrderDetail (hợp đồng) giữ E.164.
            'order' => [...(array) $detail, 'placedAt' => StoreClock::format($detail->placedAt), 'customer' => [...$detail->customer, 'phone' => $contacts ? Phones::display($detail->customer['phone']) : $detail->customer['phone']],
                'events' => $this->showData->events($detail->events)],
            'labels' => [...__('ordering::labels'), 'cancellation_reasons' => app(CancellationReasons::class)->options()],
            'priceListNames' => $priceLists->names($this->showData->priceListCodes($detail->pricing)),
            'panels' => array_values(array_filter(Hook::slot('vani.admin.order.sidebar', $detail))),
            // Thẻ "Trạng thái đơn" (0.3.98): 4 chiều trạng thái + thao tác của Core và của plugin (OrderStatusAction) + ô đổi trạng thái (0.3.99).
            'statusCard' => $this->showData->statusCard($order),
            // Giai đoạn vận hành (thanh tiến trình) + sự kiện vận đơn/thanh toán gộp vào lịch sử (0.3.96).
            'stage' => $this->queries->stage($order->id),
            'deliveryIssue' => $this->deliveryIssue($order),
            'timeline' => $this->showData->timeline($detail),
            // Thẻ Khách (0.3.97): lịch sử nhận hàng theo SĐT — đánh giá rủi ro trước khi xác nhận đơn COD.
            // Tín hiệu rủi ro của plugin (EP v3 X2) khi đơn còn chờ xác nhận.
            'risks' => OrderStateMachine::can($order->order_status, OrderStatus::Confirmed)
                ? array_map(fn (RiskSignal $signal): array => $signal->toArray(), app(OrderRisks::class)->forOrders([$order->id])[$order->id] ?? [])
                : [],
            'customerHistory' => [...$reader->deliveryHistory((string) $order->customer_phone, $order->id), 'orders_url' => $contacts ? route('admin.orders.orders.index', ['q' => $detail->customer['phone']]) : null],
            'printUrl' => route('admin.orders.orders.print', ['ids' => [$order->id]]),
            'commercialInvoiceUrl' => $contacts && CommercialInvoice::appliesTo($order->currency_code, $order->order_status) ? route('admin.orders.orders.commercial-invoice', $order->id) : null,
            'can' => [
                'confirm' => $canManage && OrderStateMachine::can($order->order_status, OrderStatus::Confirmed),
                'cancel' => Gate::allows('orders.cancel') && OrderPolicy::staffCanCancel($order->order_status, (string) $order->fulfillment_status),
                'cancel_lines' => Gate::allows('orders.cancel') && OrderPolicy::staffCanCancelLines($order->order_status, (string) $order->fulfillment_status, (string) $order->payment_status),
                'change_address' => $canManage && OrderPolicy::canChangeAddress($order->order_status, (string) $order->fulfillment_status),
                'change_phone' => $canManage && $contacts && OrderPolicy::canChangeAddress($order->order_status, (string) $order->fulfillment_status),
                'change_variant' => $canManage && OrderPolicy::staffCanChangeVariant($order->order_status, (string) $order->fulfillment_status),
                'change_shipping_fee' => $canManage && OrderCommands::canChangeAmounts($order),
                'add_lines' => $canManage && OrderAdditions::allowed($order),
                'replace_line' => $canManage && OrderReplacements::allowed($order),
                'note' => $canManage,
            ],
            'extensions' => ['actions' => $screen->actions('order', 'detail'), 'tabs' => $screen->tabs('order', $order->id)],
            // Đổi size/màu (L41): tải khi mở hộp đổi (`only: ['variantChoices']`).
            'variantChoices' => Inertia::optional(fn (): array => app(LineVariantChoices::class)->forOrder($order->id)),
            // Có danh mục địa giới: form đổi địa chỉ chọn tỉnh/phường (phường tải qua Storefront API).
            'streetHidden' => ! $contacts,
            'addressLines' => AddressLines::of($detail->shippingAddress),
            // Nước không dùng tỉnh/phường (ADR-061): form đổi địa chỉ nhập thành phố, bang, mã bưu chính.
            'addressInternational' => $addresses->country($detail->shippingAddress) !== Countries::store(),
            'addressDirectory' => ($directory = $addresses->directory()) === null ? null : [
                'provinces' => $directory->provinces(),
                'wards' => ($code = (string) ($detail->shippingAddress['province_code'] ?? '')) === '' ? [] : $directory->wards($code),
                'wards_url' => url('/api/storefront/v1/address/provinces'),
            ],
        ]);
    }

    /**
     * Chạy thao tác đổi trạng thái của plugin (OrderStatusAction): còn áp dụng cho đơn → quyền → validate trường → perform
     * → audit. Lỗi nghiệp vụ hiện cho nhân viên; lỗi khác ghi log, báo chung.
     */
    public function statusAction(Order $order, string $code, Request $request, OrderReader $reader, AuditLogger $audit): RedirectResponse
    {
        $implementation = $this->showData->statusActions()[$code] ?? abort(404);
        $data = $reader->find($order->id) ?? abort(404);
        $view = $this->extensions->call($implementation, fn (): ?OrderStatusActionView => $implementation->describe($data), null, 'order_status_action.describe');
        if (! $view instanceof OrderStatusActionView) {
            throw OrderActionRejected::statusActionUnavailable();
        }
        Gate::authorize($view->permission);
        $input = $request->validate(array_combine(
            array_map(fn (FieldDefinition $field): string => $field->key, $view->fields),
            array_map(fn (FieldDefinition $field): array => $field->rules(), $view->fields),
        ) ?: []);

        try {
            $message = $implementation->perform($data, $input);
        } catch (BusinessRuleViolation $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Thao tác trạng thái đơn của plugin lỗi.', ['code' => $code, 'order_id' => $order->id, 'exception' => $exception]);

            throw OrderActionRejected::statusActionFailed();
        }
        $audit->record('order.status_action', 'order', $order->id, ['code' => $code, 'input' => $input]);

        return back()->with('success', $message ?? __('ordering::messages.status_action_done', ['label' => $view->label]));
    }

    /**
     * Sự cố giao hàng của đơn cho nhãn ở hàng đợi "Sự cố giao hàng": mã trong `ordering::labels.delivery_issue`, null khi không có.
     */
    private function deliveryIssue(Order $order): ?string
    {
        return $order->delivery_issue ?? ($order->fulfillment_status === 'returned_to_sender' ? 'returned' : null);
    }

    /**
     * Dòng danh sách đơn khi không có quyền xem liên hệ: che tên, SĐT (tỉnh/thành vẫn hiện).
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function maskRow(bool $contacts, array $row): array
    {
        return $contacts ? $row : [...$row, 'customer' => ContactMask::name((string) $row['customer']), 'phone' => ContactMask::phone((string) $row['phone'])];
    }

    /**
     * URL danh sách đơn giữ nguyên bộ lọc đang xem (nút quay lại từ trang chi tiết).
     */
    private function ordersListUrl(Request $request): string
    {
        return route('admin.orders.orders.index', ListFilters::retained($request, self::LIST_FILTER_KEYS));
    }

    /**
     * Cách thanh toán cho bộ lọc/cột: cổng đang cài (nhãn do Payment cung cấp qua slot `vani.admin.order.payment_methods`
     * — Ordering không biết cổng nào được cài) + mã trên trang đang xem và mã đang lọc (cổng đã gỡ hiện bằng mã). Không quét
     * bảng đơn để tìm mã đã dùng (db-refactor §4.7: ~1,5 s ở 5 triệu đơn).
     *
     * @param  list<mixed>  $seenCodes
     * @return array<string, string>
     */
    private function paymentMethodLabels(array $seenCodes): array
    {
        $labels = [];
        foreach (array_filter(array_map('strval', $seenCodes)) as $code) {
            // Đơn đổi hàng không qua cổng thanh toán nào: `payment_method` = nguồn đơn `exchange`.
            $labels[$code] = $code === 'exchange' ? __('ordering::labels.source.exchange') : $code;
        }
        foreach (array_filter(Hook::slot('vani.admin.order.payment_methods'), 'is_array') as $contributed) {
            $labels = array_replace($labels, $contributed);
        }

        return $labels;
    }

    /**
     * Phiếu giao / đóng gói in từ trình duyệt (0.3.97): `ids[]` theo thứ tự chọn, tối đa 200 đơn.
     */
    public function print(Request $request, MoneyFormatter $money): View
    {
        // Phiếu giao in đủ người nhận, SĐT, địa chỉ.
        Gate::authorize('orders.view');
        Gate::authorize(OrderPermissions::CUSTOMER_CONTACTS);
        $ids = array_values(array_unique(array_map('intval', (array) $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer', 'min:1'],
        ])['ids'])));
        $orders = $this->queries->ordersWithLinesInOrder($ids);
        // Mẫu phiếu của plugin (EP v3 X3, PackingSlipTemplate); `?template=` không có/đã tắt → mẫu Core.
        $templates = app(Extensions::class)->implementations(PackingSlipTemplate::TAG, PackingSlipTemplate::class);
        $current = $templates[(string) $request->query('template', '')] ?? null;
        $link = fn (?string $code): string => route('admin.orders.orders.print', array_filter(['ids' => $ids, 'template' => $code]));

        return view($current?->view() ?? 'ordering::admin.print', [
            'templates' => [['code' => null, 'label' => __('ordering::texts.order_controller.standard_template_a5'), 'url' => $link(null)], ...array_values(array_map(fn (PackingSlipTemplate $template): array => ['code' => $template->code(), 'label' => $template->label(), 'url' => $link($template->code())], $templates))],
            'current' => $current?->code(),
            'shopName' => (string) config('app.name'),
            'orders' => $orders->map(function (Order $order) use ($money): array {
                $lines = $order->lines->map(fn (OrderLine $line): array => [
                    'name' => $line->product_name, 'sku' => $line->sku, 'variant' => VariantOptionsText::label((array) ($line->variant_options ?? [])),
                    'quantity' => $line->quantity,
                    'components' => OrderLineComponent::items($line->componentData(), $line->quantity),
                ])->filter(fn (array $line): bool => $line['quantity'] > 0)->values();

                return [
                    'number' => $order->number,
                    // Mã vạch Code 128 của số đơn: quét ở ô tìm kiếm danh sách đơn để mở đúng đơn khi đóng gói/bàn giao.
                    'barcode' => Code128::svg((string) $order->number),
                    'placed_at' => StoreClock::format($order->placed_at),
                    'recipient' => (string) ($order->customer_snapshot['full_name'] ?? ''),
                    'phone' => Phones::display($order->customer_snapshot['phone'] ?? $order->customer_phone),
                    'address' => AddressLines::inline($order->shipping_address),
                    'shipping_method' => (string) ($order->shipping_method['label'] ?? ''),
                    'lines' => $lines->all(),
                    // Số món phải bỏ vào kiện: set tính theo từng món của nó.
                    'item_count' => $lines->sum(fn (array $line): int => $line['components'] === [] ? $line['quantity'] : array_sum(array_column($line['components'], 'quantity'))),
                    // Thu hộ: cả đơn khi trả khi nhận hàng, phần thu thêm khi đơn đã trả trước (L117).
                    'collect_on_delivery' => $order->dueOnDelivery() > 0 ? $money->formatAmount($order->dueOnDelivery(), $order->currency_code) : null,
                    'total' => $money->formatAmount($order->total_amount, $order->currency_code),
                    'note' => $order->note,
                ];
            })->values()->all(),
        ]);
    }

    /**
     * Xác nhận hàng loạt (danh sách đơn): đơn không còn chờ xác nhận hoặc bị plugin chặn được bỏ qua kèm lý do, không
     * làm hỏng cả lô.
     */
    public function bulkConfirm(Request $request, OrderCommands $commands): RedirectResponse
    {
        Gate::authorize('orders.manage');
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer', 'min:1']]);

        $confirmed = 0;
        $result = new BulkResult;
        foreach ($this->queries->ordersByIds($data['ids']) as $order) {
            $url = route('admin.orders.orders.show', $order);
            if (! OrderStateMachine::can($order->order_status, OrderStatus::Confirmed)) {
                $result->skip($order->number, $this->notPending($order), $url);

                continue;
            }
            try {
                $commands->confirm($order->id, 'staff_confirmed_bulk');
                $confirmed++;
            } catch (BusinessRuleViolation $exception) {
                // Plugin chặn (vani.order.before_confirm) hoặc đơn vừa đổi trạng thái ở nơi khác.
                $result->skip($order->number, $exception->getMessage(), $url);
            }
        }

        return $result->flash(back(), __('ordering::messages.bulk_confirmed', ['count' => $confirmed, 'skipped' => count($data['ids']) - $confirmed]));
    }

    private function notPending(Order $order): string
    {
        return __('ordering::messages.bulk_skip_not_pending', ['status' => __("ordering::labels.order_status.{$order->order_status->value}")]);
    }

    /**
     * Gửi yêu cầu xác nhận đơn cho khách qua kênh của plugin (EP v3 X2) — ngoài transaction; ghi lịch sử đơn.
     */
    public function requestConfirmation(Order $order, string $channel, OrderCommands $commands, OrderReader $reader): RedirectResponse
    {
        Gate::authorize('orders.manage');
        $found = $this->showData->confirmationChannels()[$channel] ?? abort(404);
        if (! OrderStateMachine::can($order->order_status, OrderStatus::Confirmed)) {
            throw OrderActionRejected::statusChangeBlocked(__('ordering::messages.confirmation_not_pending'));
        }
        ExternalCalls::guard("ordering.confirmation:{$channel}");
        $message = $found->request($reader->find($order->id) ?? abort(404));
        $commands->addNote($order->id, __('ordering::texts.order_controller.confirmation_request_via_label_message', ['label' => $found->label(), 'message' => $message]));

        return back()->with('success', $message);
    }

    public function bulkRequestConfirmation(Request $request, string $channel, OrderCommands $commands, OrderReader $reader): RedirectResponse
    {
        Gate::authorize('orders.manage');
        $found = $this->showData->confirmationChannels()[$channel] ?? abort(404);
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer', 'min:1']]);
        ExternalCalls::guard("ordering.confirmation:{$channel}");
        $sent = 0;
        $result = new BulkResult;
        foreach ($this->queries->ordersByIds($data['ids']) as $order) {
            $url = route('admin.orders.orders.show', $order);
            $view = $reader->find($order->id);
            if ($view === null || ! OrderStateMachine::can($order->order_status, OrderStatus::Confirmed)) {
                $result->skip($order->number, $this->notPending($order), $url);

                continue;
            }
            try {
                $commands->addNote($order->id, __('ordering::texts.order_controller.confirmation_request_via_label', ['label' => $found->label()]).$found->request($view));
                $sent++;
            } catch (BusinessRuleViolation $exception) {
                $result->skip($order->number, $exception->getMessage(), $url);
            } catch (Throwable $exception) {
                // Kênh gửi của plugin lỗi ở một đơn: các đơn trước đã gửi, không để cả lô báo lỗi rồi bị gửi lại.
                report($exception);
                $result->skip($order->number, __('ordering::messages.bulk_skip_send_failed'), $url);
            }
        }

        return $result->flash(back(), __('ordering::messages.bulk_confirmation_sent', ['count' => $sent, 'channel' => $found->label(), 'skipped' => count($data['ids']) - $sent]));
    }

    public function confirm(Order $order, Request $request, OrderCommands $commands): RedirectResponse
    {
        Gate::authorize('orders.manage');
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        $commands->confirm($order->id, 'staff_confirmed'.(isset($data['reason']) ? ": {$data['reason']}" : ''));

        return back()->with('success', __('ordering::messages.confirmed'));
    }

    public function cancel(Order $order, Request $request, OrderCommands $commands): RedirectResponse
    {
        Gate::authorize('orders.cancel');
        $data = $request->validate([
            'reason' => ['required_without:reason_code', 'nullable', 'string', 'max:255'],
            'reason_code' => ['nullable', 'string', 'max:64'],
        ]);
        $commands->cancel($order->id, $data['reason'] ?? '', 'staff', $data['reason_code'] ?? null);

        return back()->with('success', __('ordering::messages.cancelled'));
    }

    public function cancelLines(Order $order, Request $request, OrderCommands $commands): RedirectResponse
    {
        Gate::authorize('orders.cancel');
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1'],
            'lines.*' => ['integer', 'min:0', 'max:100000'],
            'reason' => ['required', 'string', 'max:255'],
            'cause' => ['nullable', Rule::enum(LineCancellationCause::class)],
            'lock_version' => ['required', 'integer', 'min:0'],
        ]);
        $quantities = [];
        foreach ($data['lines'] as $lineId => $quantity) {
            $quantities[(int) $lineId] = (int) $quantity;
        }
        $commands->cancelLines($order->id, $quantities, $data['reason'], (int) $data['lock_version'], LineCancellationCause::from($data['cause'] ?? 'shop'));

        return back()->with('success', __('ordering::messages.lines_cancelled'));
    }

    public function changeVariant(Order $order, Request $request, OrderCommands $commands): RedirectResponse
    {
        Gate::authorize('orders.manage');
        $data = $request->validate([
            'line_id' => ['required', 'integer'],
            'variant_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'reason' => ['required', 'string', 'max:255'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ]);
        $commands->changeLineVariant($order->id, (int) $data['line_id'], (int) $data['variant_id'], (int) $data['quantity'], $data['reason'], (int) $data['lock_version']);

        return back()->with('success', __('ordering::messages.variant_changed'));
    }

    public function changeShippingFee(Order $order, Request $request, OrderCommands $commands): RedirectResponse
    {
        Gate::authorize('orders.manage');
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'reason' => ['required', 'string', 'max:255'],
            'customer_agreed' => ['sometimes', 'boolean'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ]);
        $commands->changeShippingFee($order->id, (int) $data['amount'], $data['reason'], (int) $data['lock_version'], $request->boolean('customer_agreed'));

        return back()->with('success', __('ordering::messages.shipping_fee_changed'));
    }

    public function updateAddress(Order $order, ShippingAddressRequest $request, OrderCommands $commands): RedirectResponse
    {
        $address = $request->safe()->only(['province_code', 'province_name', 'ward_code', 'ward_name', 'city', 'region', 'postal_code', 'street_line']);
        $commands->changeShippingAddress($order->id, $address, (string) $request->validated('reason'), (int) $request->validated('lock_version'));

        return back()->with('success', __('ordering::messages.address_changed'));
    }

    public function updatePhone(Order $order, OrderPhoneRequest $request, OrderCommands $commands): RedirectResponse
    {
        $commands->changePhone($order->id, (string) $request->validated('phone'), (string) $request->validated('reason'), (int) $request->validated('lock_version'));

        return back()->with('success', __('ordering::messages.phone_changed'));
    }

    public function addNote(Order $order, Request $request, OrderCommands $commands): RedirectResponse
    {
        Gate::authorize('orders.manage');
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']]);
        $commands->addNote($order->id, $data['note']);

        return back()->with('success', __('ordering::messages.note_added'));
    }
}
