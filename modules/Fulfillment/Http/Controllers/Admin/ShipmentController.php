<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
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
use Modules\Shared\Http\BulkResult;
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

    public function index(Request $request, OrderReader $orders, CarrierRegistry $registry, AdminScreen $screen, FulfillmentService $fulfillment): Response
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
                    && $fulfillment->missingQuantities($order->id) !== [],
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
                'currency' => $shipment->currency_code,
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

    /** Một kiện đã giao, kiện khác hoàn về: chốt đơn theo phần đã giao. Đổi tiền của đơn nên cần quyền huỷ đơn. */
    public function settleReturned(Request $request, OrderReader $orders, FulfillmentService $fulfillment): RedirectResponse
    {
        Gate::authorize('orders.cancel');
        $data = $request->validate(['order_id' => ['required', 'integer'], 'reason' => ['required', 'string', 'max:255']]);
        abort_if($orders->find((int) $data['order_id']) === null, 404);
        $fulfillment->settleReturned((int) $data['order_id'], $data['reason']);

        return back()->with('success', __('fulfillment::messages.returned_settled'));
    }

    /**
     * Tạo vận đơn cho các đơn đã chọn ở danh sách đơn (0.3.96): đơn chưa xác nhận hoặc đã có vận đơn được bỏ qua
     * kèm lý do.
     */
    public function bulkCreate(Request $request, OrderReader $orders, FulfillmentService $fulfillment): RedirectResponse
    {
        Gate::authorize('fulfillment.manage');
        $ids = $this->orderIds($request);
        $created = 0;
        $result = new BulkResult;
        foreach ($ids as $orderId) {
            $order = $orders->find($orderId);
            if ($order === null) {
                $result->skip("#{$orderId}", __('fulfillment::messages.bulk_skip_missing'));

                continue;
            }
            $reason = match (true) {
                ! in_array($order->status, [OrderStatus::Confirmed, OrderStatus::Processing], true) => __('fulfillment::messages.bulk_skip_order_status', ['status' => __("ordering::labels.order_status.{$order->status->value}")]),
                $fulfillment->missingQuantities($orderId) === [] => __('fulfillment::messages.exists'),
                default => null,
            };
            if ($reason === null) {
                try {
                    $fulfillment->createForOrder($orderId);
                    $created++;
                } catch (BusinessRuleViolation $exception) {
                    $reason = $exception->getMessage();
                }
            }
            if ($reason !== null) {
                $result->skip($order->number, $reason, route('admin.orders.orders.show', ['order' => $orderId]));
            }
        }

        return $result->flash(back(), __('fulfillment::messages.bulk_created', ['count' => $created, 'skipped' => count($ids) - $created]));
    }

    /**
     * "Đẩy lên hãng" hàng loạt từ danh sách đơn (ADR-046 chốt ②): vận đơn chờ đặt/đặt lỗi của hãng có API thuộc các đơn
     * đã chọn. Vận đơn của hãng nhập tay hoặc đã có mã được bỏ qua.
     */
    public function bulkPush(Request $request, FulfillmentService $fulfillment, OrderReader $orders, CarrierRegistry $registry): RedirectResponse
    {
        Gate::authorize('fulfillment.manage');
        $orderIds = $this->orderIds($request);
        $shipments = $this->queries->activeShipmentsOf($orderIds);
        // Lý do tính trước khi đẩy: đẩy xong vận đơn đã sang trạng thái khác.
        $reasons = $shipments->mapWithKeys(fn (Shipment $shipment): array => [$shipment->id => match (true) {
            ! $shipment->status->awaitsBooking() => $this->skipReason($shipment),
            ! ($registry->carrier($shipment->carrier_code)?->capabilities()->autoBooking ?? false) => __('fulfillment::messages.bulk_skip_manual_carrier'),
            // Plugin chặn (vani.fulfillment.before_push).
            ($blockers = $fulfillment->pushBlockers($shipment)) !== [] => implode('; ', $blockers),
            default => null,
        }])->filter();
        $pushed = $fulfillment->pushToCarrier($shipments->modelKeys());
        $numbers = $orders->numbers($orderIds);
        $result = new BulkResult;
        foreach ($shipments as $shipment) {
            if ($reasons->has($shipment->id)) {
                $this->skipShipment($result, $shipment, $numbers, (string) $reasons[$shipment->id]);
            }
        }
        $this->skipOrdersWithoutShipment($result, $orderIds, $shipments, $numbers);

        return $result->flash(back(), __('fulfillment::messages.pushed', ['count' => $pushed, 'skipped' => $shipments->count() - $pushed]));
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
     * Vận đơn chưa có mã hoặc không còn chờ bàn giao được bỏ qua kèm lý do.
     */
    public function bulkHandOver(Request $request, FulfillmentService $fulfillment, OrderReader $orders): RedirectResponse
    {
        Gate::authorize('fulfillment.manage');
        if ($request->has('shipment_ids')) {
            $ids = $request->validate([
                'shipment_ids' => ['required', 'array', 'list', 'min:1', 'max:200', 'prohibits:ids'],
                'shipment_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            ])['shipment_ids'];
            $orderIds = [];
            $shipments = $this->queries->shipmentsByIds(array_map('intval', $ids));
        } else {
            $ids = null;
            $orderIds = $this->orderIds($request);
            $shipments = $this->queries->activeShipmentsOf($orderIds);
        }
        $numbers = $orders->numbers([...$orderIds, ...$shipments->map(fn (Shipment $shipment): int => $shipment->order_id)->all()]);
        $result = new BulkResult;
        $moved = 0;
        foreach ($shipments as $shipment) {
            // Chọn vận đơn: phải có mã. Chọn đơn: như trước, vận đơn "Đã có mã" là đủ.
            if ($shipment->status !== ShipmentStatus::Created || ($ids !== null && blank($shipment->tracking_number))) {
                $reason = $shipment->status === ShipmentStatus::Created || $shipment->status->awaitsBooking()
                    ? __('fulfillment::messages.bulk_skip_no_tracking') : $this->skipReason($shipment);
                $this->skipShipment($result, $shipment, $numbers, $reason);

                continue;
            }
            try {
                $done = $fulfillment->updateStatus($shipment->id, ShipmentStatus::PickedUp, 'staff:'.now()->format('Uu').':handover:'.$shipment->id, 'staff', null, strict: true);
            } catch (BusinessRuleViolation) {
                $done = false; // Vận đơn vừa đổi trạng thái.
            }
            if ($done) {
                $moved++;
            } else {
                $this->skipShipment($result, $shipment, $numbers, $this->skipReason($shipment->refresh()));
            }
        }
        $this->skipOrdersWithoutShipment($result, $orderIds, $shipments, $numbers);
        foreach (array_diff($ids ?? [], $shipments->modelKeys()) as $missing) {
            $result->skip("#{$missing}", __('fulfillment::messages.bulk_skip_missing'));
        }

        $message = __('fulfillment::messages.bulk_handed_over', ['count' => $moved]);
        if ($ids !== null && $moved < count($ids)) {
            $message .= ' '.__('fulfillment::messages.bulk_handed_over_skipped', ['count' => count($ids) - $moved]);
        }

        return $result->flash(back(), $message);
    }

    /** Lý do bỏ qua theo trạng thái hiện tại của vận đơn. */
    private function skipReason(Shipment $shipment): string
    {
        return __('fulfillment::messages.bulk_skip_status', ['status' => __("fulfillment::labels.shipment_status.{$shipment->status->value}")]);
    }

    /**
     * @param  array<int, string>  $numbers  id đơn => số đơn
     */
    private function skipShipment(BulkResult $result, Shipment $shipment, array $numbers, string $reason): void
    {
        $number = $numbers[$shipment->order_id] ?? "#{$shipment->order_id}";
        $result->skip(filled($shipment->tracking_number) ? "{$number} · {$shipment->tracking_number}" : $number, $reason, route('admin.orders.orders.show', ['order' => $shipment->order_id]));
    }

    /**
     * @param  list<int>  $orderIds
     * @param  Collection<int, Shipment>  $shipments
     * @param  array<int, string>  $numbers
     */
    private function skipOrdersWithoutShipment(BulkResult $result, array $orderIds, Collection $shipments, array $numbers): void
    {
        foreach (array_diff($orderIds, $shipments->pluck('order_id')->all()) as $orderId) {
            $result->skip($numbers[$orderId] ?? "#{$orderId}", __('fulfillment::messages.bulk_skip_no_shipment'), route('admin.orders.orders.show', ['order' => $orderId]));
        }
    }

    /**
     * Cập nhật trạng thái hàng loạt (G1): vận đơn đã chọn (`shipment_ids`) hoặc mã vận đơn dán từ trang của hãng
     * (`tracking`). Vận đơn không chuyển được sang trạng thái đích bị bỏ qua kèm lý do; mã không tìm thấy được liệt kê.
     */
    public function bulkStatus(Request $request, BulkShipmentStatus $bulk, OrderReader $orders): RedirectResponse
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

        $skipped = new BulkResult;
        $numbers = $orders->numbers(array_map(fn (Shipment $shipment): int => $shipment->order_id, $result['rejected']));
        foreach ($result['rejected'] as $shipment) {
            $this->skipShipment($skipped, $shipment, $numbers, $this->skipReason($shipment));
        }
        $redirect = $skipped->flash(back(), __('fulfillment::messages.bulk_status_updated', [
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
     * Nhập mã vận đơn từ file (.xlsx hãng xuất, hoặc file xuất ở trên đã điền; .csv) → trang xem trước, chưa ghi gì.
     */
    public function importTracking(Request $request, CarrierHandoff $handoff): Response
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
        $preview = $handoff->preview($rows, $file->getClientOriginalName(), $data['carrier'] ?? null);
        $preview['lines'] = array_map(fn (array $line): array => [
            ...Arr::except($line, 'order_id'), 'order_url' => $line['order_id'] === null ? null : route('admin.orders.orders.show', $line['order_id']),
        ], $preview['lines']);

        return Inertia::render('Fulfillment::Shipments/ImportTracking', [
            'preview' => Arr::except($preview, 'token'),
            'statusLabels' => __('fulfillment::labels.tracking_import_status'),
            'urls' => [
                'back' => route('admin.orders.orders.index'),
                'apply' => $preview['token'] === null ? null : route('admin.fulfillment.shipments.import-tracking.apply', $preview['token']),
            ],
        ]);
    }

    /** Ghi các mã vận đơn đã xem trước; vận đơn không ghi được báo từng mục kèm lý do. */
    public function applyTracking(string $token, CarrierHandoff $handoff): RedirectResponse
    {
        Gate::authorize('fulfillment.manage');
        $redirect = redirect()->route('admin.orders.orders.index');
        $done = $handoff->apply($token);
        if ($done === null) {
            return $redirect->withErrors(['business' => __('fulfillment::messages.tracking_import_expired')]);
        }
        $result = new BulkResult;
        foreach ($done['skipped'] as $item) {
            $result->skip("{$item['number']} · {$item['tracking']}", $item['reason'], route('admin.orders.orders.show', $item['order_id']));
        }

        return $result->flash($redirect, __('fulfillment::messages.tracking_imported', ['booked' => $done['booked']]));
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
