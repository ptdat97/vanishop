<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Extension\Contracts\AdminScreen;
use Modules\Fulfillment\Application\AdminQueries;
use Modules\Fulfillment\Application\BulkShipmentStatus;
use Modules\Fulfillment\Application\CarrierFees;
use Modules\Fulfillment\Application\CarrierHandoff;
use Modules\Fulfillment\Application\CarrierRegistry;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Contracts\FulfillmentRejected;
use Modules\Fulfillment\Domain\ShipmentQueue;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Shared\Domain\BusinessRuleViolation;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Http\ListSort;
use Modules\Shared\Support\SimpleXlsx;
use Modules\Shared\Support\SpreadsheetRows;
use Modules\Shared\Support\StoreClock;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ShipmentController
{
    public function __construct(private readonly AdminQueries $queries) {}

    /**
     * Trạng thái nhân viên ghi tay: đã bàn giao, giao không thành công, đã giao, đang hoàn, đã hoàn về. "Đang vận
     * chuyển"/"Đang giao" chỉ đến từ hãng có kết nối (webhook). Đặt vận đơn đi qua thao tác "nhập mã".
     */
    private const array MANUAL_STATUSES = [ShipmentStatus::PickedUp, ShipmentStatus::FailedAttempt, ShipmentStatus::Delivered, ShipmentStatus::Returning, ShipmentStatus::Returned];

    public function home(): RedirectResponse
    {
        Gate::authorize('fulfillment.view');

        return redirect()->route('admin.fulfillment.shipments.index');
    }

    public function index(Request $request, OrderReader $orders, CarrierRegistry $registry, AdminScreen $screen): Response
    {
        Gate::authorize('fulfillment.view');
        $extensionFilters = array_filter((array) $request->query('ext', []), 'is_string');
        $extensionIds = $screen->filterIds('shipment', $extensionFilters);
        $status = (string) $request->query('status', '');
        $queue = (string) $request->query('queue', '');
        $queue = array_key_exists($queue, ShipmentQueue::QUEUES) ? $queue : '';
        $number = strtoupper(trim((string) $request->query('order', '')));
        $order = $number === '' ? null : $orders->findByNumber($number);

        $perPage = ListPage::perPage($request);
        $sort = ListSort::fromRequest($request, ['cod_amount' => 'shipments.cod_amount', 'created_at' => 'shipments.created_at']);
        $orderId = $number === '' ? null : ($order->id ?? 0);
        $page = $this->queries->shipments($status, $orderId, $extensionIds, $perPage, $sort, $queue);
        $queueCounts = ShipmentQueue::counts($this->queries->statusCounts($orderId, $extensionIds));
        $shipments = collect($page->items());
        $numbers = $orders->numbers($shipments->pluck('order_id')->map(fn (mixed $id): int => (int) $id)->all());

        return Inertia::render('Fulfillment::Shipments/Index', [
            'baseUrl' => route('admin.fulfillment.shipments.index'),
            'labels' => __('fulfillment::labels'),
            'filters' => ['status' => $status, 'order' => $number, 'queue' => $queue],
            // Tab hàng đợi (L116): số đếm theo bộ lọc đơn/plugin, không theo tab hay trạng thái đang chọn.
            'queues' => array_map(fn (string $key): array => ['key' => $key, 'count' => $queueCounts[$key], 'needs_action' => in_array($key, ShipmentQueue::NEEDS_ACTION, true)], array_keys(ShipmentQueue::QUEUES)),
            'sort' => $sort?->toArray(),
            'statuses' => array_column(ShipmentStatus::cases(), 'value'),
            'bulkStatuses' => array_map(fn (ShipmentStatus $status): string => $status->value, BulkShipmentStatus::STATUSES),
            'order' => $order === null ? null : [
                'id' => $order->id, 'number' => $order->number, 'status' => $order->status->value,
                'status_label' => (string) __("ordering::labels.order_status.{$order->status->value}"),
                'can_create' => in_array($order->status, [OrderStatus::Confirmed, OrderStatus::Processing], true)
                    && ! $this->queries->hasActiveShipments($order->id),
            ],
            'shipments' => $shipments->map(fn (Shipment $shipment): array => [
                'id' => $shipment->id,
                'order_number' => $numbers[$shipment->order_id] ?? null,
                'order_url' => route('admin.orders.orders.show', ['order' => $shipment->order_id]),
                'carrier' => $registry->carrier($shipment->carrier_code)?->label() ?? $shipment->carrier_code,
                'manual' => ! ($registry->carrier($shipment->carrier_code)?->capabilities()->autoBooking ?? false),
                'service_code' => $shipment->service_code,
                'tracking_number' => $shipment->tracking_number,
                'status' => $shipment->status->value,
                'items' => $shipment->lines->sum('quantity'),
                'cod_amount' => $shipment->cod_amount,
                'last_error' => $shipment->last_error,
                'next' => array_values(array_map(fn (ShipmentStatus $to): string => $to->value, array_filter(self::MANUAL_STATUSES, fn (ShipmentStatus $to): bool => $shipment->status->rank() >= 1 && $shipment->status->canMoveTo($to)))),
                'can_book' => in_array($shipment->status, [ShipmentStatus::PendingBooking, ShipmentStatus::BookingFailed], true),
                'can_hand_over' => $shipment->status === ShipmentStatus::Created && filled($shipment->tracking_number),
                'bulk_next' => array_values(array_map(fn (ShipmentStatus $to): string => $to->value, array_filter(BulkShipmentStatus::STATUSES, fn (ShipmentStatus $to): bool => $shipment->status->rank() >= 1 && $shipment->status->canMoveTo($to)))),
                'can_cancel' => $shipment->status->canMoveTo(ShipmentStatus::Cancelled),
            ])->all(),
            'pagination' => ListPage::props($page),
            'canManage' => Gate::allows('fulfillment.manage'),
            'codStatementUrl' => Gate::allows('payments.confirm') ? route('admin.fulfillment.cod-statements.preview') : null,
            // Cột/lọc/thao tác hàng loạt/công cụ tải file của plugin (EP v3 X1).
            'extensions' => $screen->listProps('shipment', $shipments->pluck('id')->map(fn (mixed $id): int => (int) $id)->all(), $extensionFilters),
        ]);
    }

    public function store(Request $request, OrderReader $orders, FulfillmentService $fulfillment): RedirectResponse
    {
        Gate::authorize('fulfillment.manage');
        $data = $request->validate(['order_id' => ['required', 'integer']]);
        abort_if($orders->find((int) $data['order_id']) === null, 404);
        $fulfillment->createForOrder((int) $data['order_id']);

        return back()->with('success', __('fulfillment::messages.created'));
    }

    /**
     * Tạo vận đơn cho các đơn đã chọn ở danh sách đơn (0.3.96): đơn chưa xác nhận hoặc đã có vận đơn được bỏ qua.
     */
    public function bulkCreate(Request $request, OrderReader $orders, FulfillmentService $fulfillment): RedirectResponse
    {
        Gate::authorize('fulfillment.manage');
        $ids = $this->orderIds($request);
        $created = 0;
        foreach ($ids as $orderId) {
            $order = $orders->find($orderId);
            if ($order === null || ! in_array($order->status, [OrderStatus::Confirmed, OrderStatus::Processing], true)
                || $this->queries->hasActiveShipments($orderId)) {
                continue;
            }
            try {
                $fulfillment->createForOrder($orderId);
                $created++;
            } catch (BusinessRuleViolation) {
                // Đơn đổi trạng thái giữa chừng: bỏ qua.
            }
        }

        return back()->with('success', __('fulfillment::messages.bulk_created', ['count' => $created, 'skipped' => count($ids) - $created]));
    }

    /**
     * "Đẩy lên hãng" hàng loạt từ danh sách đơn (ADR-046 chốt ②): vận đơn chờ đặt/đặt lỗi của hãng có API thuộc các đơn
     * đã chọn. Vận đơn của hãng nhập tay hoặc đã có mã được bỏ qua.
     */
    public function bulkPush(Request $request, FulfillmentService $fulfillment, OrderReader $orders): RedirectResponse
    {
        Gate::authorize('fulfillment.manage');
        $shipments = $this->queries->activeShipmentsOf($this->orderIds($request));
        $pushed = $fulfillment->pushToCarrier($shipments->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
        // Vận đơn bị plugin chặn (vani.fulfillment.before_push): báo lý do theo đơn.
        $numbers = $orders->numbers($shipments->pluck('order_id')->map(fn (mixed $id): int => (int) $id)->all());
        $blocked = [];
        foreach ($shipments->whereIn('status', [ShipmentStatus::PendingBooking, ShipmentStatus::BookingFailed]) as $shipment) {
            if (($reasons = $fulfillment->pushBlockers($shipment)) !== []) {
                $blocked[] = ($numbers[$shipment->order_id] ?? "#{$shipment->order_id}").': '.implode('; ', $reasons);
            }
        }
        $redirect = back()->with('success', __('fulfillment::messages.pushed', ['count' => $pushed, 'skipped' => $shipments->count() - $pushed]));

        return $blocked === [] ? $redirect : $redirect->withErrors(['business' => implode(' · ', array_slice($blocked, 0, 5))]);
    }

    /**
     * "Giao trước phần có hàng" (L37): ô `move_<order_line_id>` = số lượng chuyển sang vận đơn giao sau.
     */
    public function split(Shipment $shipment, Request $request, FulfillmentService $fulfillment): RedirectResponse
    {
        Gate::authorize('fulfillment.manage');
        $move = [];
        foreach ($request->all() as $key => $value) {
            if (preg_match('/^move_(\d+)$/', (string) $key, $match) === 1 && is_scalar($value) && preg_match('/^\d{1,6}$/', trim((string) $value)) === 1) {
                $move[(int) $match[1]] = (int) trim((string) $value);
            }
        }
        $fulfillment->split($shipment->id, $move, (int) $request->user('staff')?->getAuthIdentifier());

        return back()->with('success', __('fulfillment::messages.split_done'));
    }

    public function push(Shipment $shipment, FulfillmentService $fulfillment): RedirectResponse
    {
        Gate::authorize('fulfillment.manage');
        if (($reasons = $fulfillment->pushBlockers($shipment)) !== []) {
            throw FulfillmentRejected::pushBlocked($reasons);
        }
        $pushed = $fulfillment->pushToCarrier([$shipment->id]);
        if ($pushed === 0) {
            throw FulfillmentRejected::invalidTransition($shipment->status->value, ShipmentStatus::Created->value);
        }

        return back()->with('success', __('fulfillment::messages.pushed', ['count' => 1, 'skipped' => 0]));
    }

    /**
     * Đánh dấu đã bàn giao cho hãng (đã lấy hàng) các vận đơn đã có mã của đơn đã chọn — hàng rời kho, trừ tồn.
     * Vận đơn chưa có mã được bỏ qua (nhập mã trước).
     */
    public function bulkHandOver(Request $request, FulfillmentService $fulfillment): RedirectResponse
    {
        Gate::authorize('fulfillment.manage');
        if ($request->has('shipment_ids')) {
            $ids = $request->validate([
                'shipment_ids' => ['required', 'array', 'list', 'min:1', 'max:200', 'prohibits:ids'],
                'shipment_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            ])['shipment_ids'];
            $shipments = $this->queries->readyShipments(array_map('intval', $ids));
        } else {
            $ids = null;
            $shipments = $this->queries->shipmentsOf($this->orderIds($request), ShipmentStatus::Created);
        }
        $moved = 0;
        foreach ($shipments as $shipment) {
            try {
                $moved += (int) $fulfillment->updateStatus($shipment->id, ShipmentStatus::PickedUp, 'staff:'.now()->format('Uu').':handover:'.$shipment->id, 'staff', null, strict: true);
            } catch (BusinessRuleViolation) {
                // Vận đơn vừa đổi trạng thái: bỏ qua.
            }
        }

        $message = __('fulfillment::messages.bulk_handed_over', ['count' => $moved]);
        if ($ids !== null && $moved < count($ids)) {
            $message .= ' '.__('fulfillment::messages.bulk_handed_over_skipped', ['count' => count($ids) - $moved]);
        }

        return back()->with('success', $message);
    }

    /**
     * Cập nhật trạng thái hàng loạt (G1): vận đơn đã chọn (`shipment_ids`) hoặc mã vận đơn dán từ trang của hãng
     * (`tracking`). Vận đơn không chuyển được sang trạng thái đích bị bỏ qua; mã không tìm thấy được liệt kê.
     */
    public function bulkStatus(Request $request, BulkShipmentStatus $bulk): RedirectResponse
    {
        Gate::authorize('fulfillment.manage');
        $data = $request->validate([
            'status' => ['required', Rule::in(array_map(fn (ShipmentStatus $status): string => $status->value, BulkShipmentStatus::STATUSES))],
            'note' => ['nullable', 'string', 'max:255'],
            'shipment_ids' => ['required_without:tracking', 'prohibits:tracking', 'array', 'list', 'min:1', 'max:'.BulkShipmentStatus::MAX_SHIPMENTS],
            'shipment_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'tracking' => ['required_without:shipment_ids', 'string', 'max:20000'],
        ]);
        $status = ShipmentStatus::from($data['status']);
        $note = $data['note'] ?? null;

        if (isset($data['shipment_ids'])) {
            $result = $bulk->applyToShipments(array_map('intval', $data['shipment_ids']), $status, $note);
            $missing = [];
        } else {
            $codes = BulkShipmentStatus::parseTrackingNumbers($data['tracking']);
            if ($codes === [] || count($codes) > BulkShipmentStatus::MAX_SHIPMENTS) {
                throw ValidationException::withMessages(['tracking' => __('fulfillment::messages.bulk_status_tracking_invalid', ['max' => BulkShipmentStatus::MAX_SHIPMENTS])]);
            }
            $result = $bulk->applyToTrackingNumbers($data['tracking'], $status, $note);
            $missing = $result['missing'];
        }

        $redirect = back()->with('success', __('fulfillment::messages.bulk_status_updated', [
            'count' => $result['updated'], 'status' => __("fulfillment::labels.shipment_status.{$status->value}"), 'skipped' => $result['skipped'],
        ]));

        return $missing === [] ? $redirect : $redirect->withErrors(['tracking' => __('fulfillment::messages.bulk_status_missing', [
            'count' => count($missing), 'codes' => implode(', ', array_slice($missing, 0, 30)),
        ])]);
    }

    /**
     * File .xlsx gửi hãng vận chuyển (0.3.97): vận đơn chưa rời kho của các đơn đã chọn — nhân viên dán vào mẫu của hãng.
     */
    public function export(Request $request, CarrierHandoff $handoff): BinaryFileResponse
    {
        Gate::authorize('fulfillment.view');
        $path = tempnam(sys_get_temp_dir(), 'vani-handoff-').'.xlsx';
        SimpleXlsx::write($path, $handoff->rows($this->orderIds($request)), 'Giao hang');

        return response()->download($path, 'don-giao-hang-'.now(StoreClock::timezone())->format('Ymd-Hi').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /**
     * Nhập mã vận đơn từ file (.xlsx hãng xuất, hoặc file xuất ở trên đã điền; .csv) — 0.3.97.
     */
    public function importTracking(Request $request, CarrierHandoff $handoff): RedirectResponse
    {
        Gate::authorize('fulfillment.manage');
        $data = $request->validate([
            'file' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv,txt'],
            'carrier' => ['nullable', 'string', 'max:64'],
        ]);
        $file = $request->file('file');
        try {
            $rows = SpreadsheetRows::fromUpload($file);
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }
        $result = $handoff->import($rows, $data['carrier'] ?? null);

        $redirect = back()->with('success', __('fulfillment::messages.tracking_imported', ['booked' => $result['booked'], 'unchanged' => $result['unchanged'], 'errors' => count($result['errors'])]));

        // Mỗi dòng lỗi một khoá (Inertia chỉ chuyển câu đầu tiên của mỗi khoá).
        $errors = [];
        foreach (array_slice($result['errors'], 0, 30) as $index => $message) {
            $errors["import.{$index}"] = $message;
        }

        return $errors === [] ? $redirect : $redirect->withErrors($errors);
    }

    /**
     * @return list<int>
     */
    private function orderIds(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer', 'min:1']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }

    public function book(Shipment $shipment, Request $request, FulfillmentService $fulfillment): RedirectResponse
    {
        Gate::authorize('fulfillment.manage');
        $data = $request->validate(['tracking_number' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'], 'service_code' => ['nullable', 'string', 'max:64']]);
        if (($reasons = $fulfillment->pushBlockers($shipment)) !== []) {
            throw FulfillmentRejected::pushBlocked($reasons);
        }
        $fulfillment->book($shipment->id, $data['tracking_number'], $data['service_code'] ?? null);

        return back()->with('success', __('fulfillment::messages.booked'));
    }

    public function status(Shipment $shipment, Request $request, FulfillmentService $fulfillment): RedirectResponse
    {
        Gate::authorize('fulfillment.manage');
        $data = $request->validate([
            'status' => ['required', Rule::in(array_map(fn (ShipmentStatus $status): string => $status->value, self::MANUAL_STATUSES))],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $fulfillment->updateStatus($shipment->id, ShipmentStatus::from($data['status']), 'staff:'.now()->format('Uu').':'.$data['status'], 'staff', $data['note'] ?? null, strict: true);

        return back()->with('success', __('fulfillment::messages.updated'));
    }

    public function cancel(Shipment $shipment, Request $request, FulfillmentService $fulfillment): RedirectResponse
    {
        Gate::authorize('fulfillment.manage');
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $fulfillment->cancel($shipment->id, $data['reason']);

        return back()->with('success', __('fulfillment::messages.cancelled'));
    }

    /**
     * Sửa tay phí hãng thực tế của kiện (L42) — hãng báo lại, kiện hoàn hoặc bảng kê thiếu. Ghi nhật ký cũ → mới, lý do.
     */
    public function carrierFee(Shipment $shipment, Request $request, CarrierFees $fees): RedirectResponse
    {
        Gate::authorize('payments.confirm');
        $request->merge(['fee' => preg_replace('/[\s.,]|đ|₫/iu', '', (string) $request->input('fee'))]);
        $data = $request->validate([
            'fee' => ['required', 'integer', 'min:0', 'max:100000000'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $fees->adjust($shipment->id, (int) $data['fee'], $data['reason']);

        return back()->with('success', __('fulfillment::messages.carrier_fee_updated'));
    }
}
