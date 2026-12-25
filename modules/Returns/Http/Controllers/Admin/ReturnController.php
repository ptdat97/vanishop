<?php

declare(strict_types=1);

namespace Modules\Returns\Http\Controllers\Admin;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Extension\Contracts\AdminScreen;
use Modules\Fulfillment\Contracts\ReturnPickups;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Payment\Contracts\Data\RefundAccountData;
use Modules\Payment\Contracts\RefundAccounts;
use Modules\Returns\Application\AdminQueries;
use Modules\Returns\Application\ReturnReasons;
use Modules\Returns\Application\ReturnService;
use Modules\Returns\Contracts\ReturnRejected;
use Modules\Returns\Domain\ReturnCondition;
use Modules\Returns\Domain\ReturnStatus;
use Modules\Returns\Persistence\Models\ReturnLine;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Domain\BusinessRuleViolation;
use Modules\Shared\Http\BulkResult;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Http\ListSort;
use Modules\Shared\Support\ActorLabel;
use Modules\Shared\Support\StoreClock;

final class ReturnController
{
    public function __construct(private readonly ReturnReasons $reasons, private readonly AdminQueries $queries) {}

    public function home(): RedirectResponse
    {
        Gate::authorize('returns.view');

        return redirect()->route('admin.returns.returns.index');
    }

    public function index(Request $request, OrderReader $orders, AdminScreen $screen): Response
    {
        Gate::authorize('returns.view');
        $extensionFilters = array_filter((array) $request->query('ext', []), 'is_string');
        $extensionIds = $screen->filterIds('return', $extensionFilters);
        $status = (string) $request->query('status', '');
        $search = strtoupper(trim((string) $request->query('q', '')));
        $perPage = ListPage::perPage($request);
        $sort = ListSort::fromRequest($request, ['number' => 'return_requests.created_at', 'refund_amount' => 'return_requests.refund_amount']);
        $page = $this->queries->returns($status, $search, $search === '' ? null : ($orders->findByNumber($search)->id ?? 0), $extensionIds, $perPage, $sort);
        $numbers = $orders->numbers(collect($page->items())->pluck('order_id')->map(fn (mixed $id): int => (int) $id)->all());

        return Inertia::render('Returns::Returns/Index', [
            'labels' => $this->labels(),
            'baseUrl' => route('admin.returns.returns.index'),
            'status' => $status,
            'search' => $search,
            'sort' => $sort?->toArray(),
            'statuses' => array_column(ReturnStatus::cases(), 'value'),
            'needsAction' => array_values(array_map(fn (ReturnStatus $status): string => $status->value, array_filter(ReturnStatus::cases(), fn (ReturnStatus $status): bool => $status->needsStaffAction()))),
            // Số yêu cầu theo trạng thái trên các thẻ lọc (0.3.101).
            // Thao tác hàng loạt (0.3.102): duyệt; nhận hàng còn bán được hoặc hàng hỏng — yêu cầu không đúng trạng thái được bỏ qua.
            'actions' => Gate::allows('returns.manage') ? [
                ['key' => 'approve', 'label' => __('returns::texts.return_controller.approve'), 'url' => route('admin.returns.returns.bulk-approve'), 'confirm' => true],
                ['key' => 'receive', 'label' => __('returns::texts.return_controller.received_still_sellable'), 'url' => route('admin.returns.returns.bulk-receive'), 'confirm' => true],
                ['key' => 'receive_damaged', 'label' => __('returns::texts.return_controller.received_damaged_not_restocked'), 'url' => route('admin.returns.returns.bulk-receive', ['condition' => 'damaged']), 'confirm' => true],
                ['key' => 'receive_mixed', 'label' => __('returns::admin.bulk_receive.title'), 'url' => route('admin.returns.returns.bulk-receive', ['condition' => 'mixed']), 'preview_url' => route('admin.returns.returns.bulk-receive.preview')],
            ] : [],
            // Cột/lọc/thao tác hàng loạt/công cụ của plugin (EP v3 X1); thao tác hàng loạt của plugin nối sau của Core.
            'extensions' => $screen->listProps('return', collect($page->items())->pluck('id')->map(fn (mixed $id): int => (int) $id)->all(), $extensionFilters),
            'counts' => $this->queries->countsByStatus(),
            'pagination' => ListPage::props($page),
            'returns' => collect($page->items())->map(fn (ReturnRequest $return): array => [
                'id' => $return->id, 'number' => $return->number, 'status' => $return->status->value, 'reason_code' => $return->reason_code,
                'refund_amount' => $return->refund_amount, 'currency' => $return->currency_code, 'source' => $return->source,
                'order_number' => $numbers[$return->order_id] ?? null,
                'order_url' => route('admin.orders.orders.show', ['order' => $return->order_id]),
                'created_at' => StoreClock::format($return->created_at),
            ])->all(),
        ]);
    }

    /**
     * Nhân viên tạo yêu cầu đổi/trả hộ khách (khách gọi điện, nhắn tin): cùng chính sách + giới hạn số lượng như khách tự
     * tạo, nguồn `staff`.
     */
    public function create(int $order, ReturnService $returns, OrderReader $orders, RefundAccounts $refundAccounts): Response
    {
        Gate::authorize('returns.manage');
        $data = $orders->find($order) ?? abort(404);
        $returnable = $returns->returnable($order);

        return Inertia::render('Returns::Returns/Create', [
            'labels' => $this->labels(),
            'storeUrl' => route('admin.returns.returns.store'),
            'orderUrl' => route('admin.orders.orders.show', ['order' => $order]),
            'order' => ['id' => $data->id, 'number' => $data->number],
            'deadline' => $returnable['deadline'],
            // Hoàn bằng chuyển khoản tay thì hỏi tài khoản của khách (L152).
            'refundAccount' => $refundAccounts->neededFor($order) ? ['saved' => $refundAccounts->forOrder($order)?->text(Gate::allows('payments.refund'))] : null,
            'canExchange' => $returns->exchangeable($order),
            'lines' => array_map(fn (mixed $line): array => [
                'id' => $line->id, 'sku' => $line->sku, 'name' => $line->productName, 'variant' => VariantOptionsText::label($line->variantOptions),
                'ordered' => $line->quantity, 'returnable' => (int) ($returnable['lines'][$line->id] ?? 0),
            ], $orders->lines($order)),
            'reasons' => array_column($this->reasons->active(App::getLocale()), 'code'),
        ]);
    }

    public function store(Request $request, ReturnService $returns, OrderReader $orders, VariantDirectory $variants, RefundAccounts $refundAccounts): RedirectResponse
    {
        Gate::authorize('returns.manage');
        $data = $request->validate([
            'order_id' => ['required', 'integer'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*' => ['integer', 'min:0', 'max:1000'],
            'reason_code' => ['required', 'string', Rule::in(array_column($this->reasons->active(App::getLocale()), 'code'))],
            'note' => ['nullable', 'string', 'max:500'],
            // Đổi hàng: SKU thay thế theo dòng (order_line_id => SKU).
            'exchange_skus' => ['array'],
            'exchange_skus.*' => ['nullable', 'string', 'max:64'],
            'refund_account' => ['nullable', 'array'],
            ...RefundAccountData::rules('refund_account.'),
        ], attributes: RefundAccountData::attributes('refund_account.'));
        abort_if($orders->find((int) $data['order_id']) === null, 404);

        $lines = [];
        foreach ($data['lines'] as $lineId => $quantity) {
            $lines[(int) $lineId] = (int) $quantity;
        }
        $skus = array_filter(array_map(fn (?string $sku): string => strtoupper(trim((string) $sku)), $data['exchange_skus'] ?? []), fn (string $sku): bool => $sku !== '');
        $skus = array_intersect_key($skus, array_filter($lines));
        $found = $skus === [] ? [] : $variants->findBySkus(array_values(array_unique($skus)));
        $exchanges = [];
        foreach ($skus as $lineId => $sku) {
            $exchanges[(int) $lineId] = $found[$sku]->id ?? throw ValidationException::withMessages(["exchange_skus.{$lineId}" => __('returns::messages.exchange_invalid.variant')]);
        }
        $view = $returns->request((int) $data['order_id'], $lines, $data['reason_code'], $data['note'] ?? null, 'staff', $exchanges);
        $account = RefundAccountData::fromInput($data['refund_account'] ?? null);
        if ($account !== null) {
            $refundAccounts->save((int) $data['order_id'], $account, RefundAccounts::SOURCE_STAFF);
        }

        return redirect()->route('admin.returns.returns.show', ['return' => $view->id])->with('success', __('returns::messages.created'));
    }

    public function show(ReturnRequest $return, ReturnService $returns, OrderReader $orders, AdminScreen $screen, RefundAccounts $refundAccounts): Response
    {
        Gate::authorize('returns.view');
        $canManage = Gate::allows('returns.manage');
        $view = $returns->view($return);

        return Inertia::render('Returns::Returns/Show', [
            // Thao tác + tab của plugin trên trang chi tiết (EP v3 X1) — vd. tab "Ảnh kiểm hàng".
            'extensions' => ['id' => $return->id, 'actions' => $screen->actions('return', 'detail'), 'tabs' => $screen->tabs('return', $return->id)],
            'labels' => $this->labels(),
            'baseUrl' => route('admin.returns.returns.index'),
            'orderUrl' => route('admin.orders.orders.show', ['order' => $return->order_id]),
            'orderNumber' => $orders->find($return->order_id)?->number,
            'return' => ['events' => $this->events($view->events), ...array_diff_key((array) $view, ['events' => true])],
            'exchangeQuote' => $return->resolution === 'exchange' && $return->status->canMoveTo(ReturnStatus::Resolved) ? $returns->exchangeQuote($return->id) : null,
            'refundAccount' => $refundAccounts->neededFor($return->order_id) ? ['saved' => $refundAccounts->forOrder($return->order_id)?->text(Gate::allows('payments.refund'))] : null,
            'replacementOrder' => $return->replacement_order_id === null ? null : [
                'number' => $orders->find($return->replacement_order_id)?->number,
                'url' => route('admin.orders.orders.show', ['order' => $return->replacement_order_id]),
            ],
            'can' => [
                'approve' => $canManage && $return->status->canMoveTo(ReturnStatus::Approved),
                'reject' => $canManage && $return->status->canMoveTo(ReturnStatus::Rejected),
                'in_transit' => $canManage && $return->status->canMoveTo(ReturnStatus::InTransit),
                'receive' => $canManage && $return->status->canMoveTo(ReturnStatus::Received),
                'resolve' => Gate::allows('returns.refund') && $return->status->canMoveTo(ReturnStatus::Resolved),
            ],
            // Phí ship trả hàng (L10): lý do "lỗi do cửa hàng" → mặc định cửa hàng chịu; đã hoàn tất thì hiện số đã ghi.
            'returnShipping' => [
                'store_fault' => app(ReturnReasons::class)->isStoreFault($return->reason_code),
                'fee' => $return->return_shipping_fee,
                'payer' => $return->return_shipping_payer,
            ],
            // Hãng đã giao đơn đến lấy hàng trả (EP v3 X3, ReturnPickup): tên hãng khi hỗ trợ, yêu cầu đã duyệt.
            'pickupCarrier' => $canManage && $return->status === ReturnStatus::Approved ? app(ReturnPickups::class)->carrierLabel($return->order_id) : null,
        ]);
    }

    /**
     * Gọi hãng đã giao đơn đến lấy hàng trả (EP v3 X3): gọi hãng ngoài transaction → yêu cầu "Đang gửi về" với mã vận đơn.
     */
    public function pickup(ReturnRequest $return, ReturnService $returns, ReturnPickups $pickups): RedirectResponse
    {
        Gate::authorize('returns.manage');
        if ($return->status !== ReturnStatus::Approved) {
            throw ReturnRejected::invalidTransition($return->status->value, ReturnStatus::InTransit->value);
        }
        $tracking = $pickups->book($return->order_id, $return->number, (int) $return->lines()->sum('quantity'));
        $returns->markShipped($return->order_id, $return->public_id, $tracking, 'staff', 'carrier_pickup');

        return back()->with('success', __('returns::messages.pickup_booked', ['tracking' => $tracking]));
    }

    /**
     * Duyệt hàng loạt các yêu cầu đang chờ duyệt (0.3.102); yêu cầu không duyệt được bị bỏ qua kèm lý do.
     */
    public function bulkApprove(Request $request, ReturnService $returns): RedirectResponse
    {
        Gate::authorize('returns.manage');
        $done = 0;
        $ids = $this->bulkIds($request);
        $selected = $this->queries->returnsByIds($ids);
        $result = new BulkResult;
        foreach ($selected as $return) {
            if (! $return->status->canMoveTo(ReturnStatus::Approved)) {
                $this->skipReturn($result, $return);

                continue;
            }
            try {
                $returns->transition($return->id, ReturnStatus::Approved, null, 'staff', $return->lock_version);
                $done++;
            } catch (BusinessRuleViolation $exception) {
                // Plugin chặn (vani.returns.before_approve) hoặc yêu cầu vừa đổi ở nơi khác.
                $this->skipReturn($result, $return, $exception);
            }
        }
        $this->skipMissing($result, $ids, $selected);

        return $result->flash(back(), __('returns::messages.bulk_approved', ['count' => $done, 'skipped' => count($ids) - $done]));
    }

    private function skipReturn(BulkResult $result, ReturnRequest $return, ?BusinessRuleViolation $exception = null): void
    {
        // Lỗi chuyển trạng thái chỉ nêu mã trạng thái: nói bằng nhãn của trạng thái hiện tại.
        $reason = $exception === null || $exception->errorCode() === 'return.transition_invalid'
            ? __('returns::messages.bulk_skip_status', ['status' => __("returns::labels.return_status.{$return->refresh()->status->value}")])
            : $exception->getMessage();
        $result->skip($return->number, $reason, route('admin.returns.returns.show', $return));
    }

    /**
     * @param  list<int>  $ids
     * @param  Collection<int, ReturnRequest>  $found
     */
    private function skipMissing(BulkResult $result, array $ids, Collection $found): void
    {
        foreach (array_diff($ids, $found->modelKeys()) as $id) {
            $result->skip("#{$id}", __('returns::messages.bulk_skip_missing'));
        }
    }

    public function previewBulkReceive(Request $request, VariantDirectory $variants): JsonResponse
    {
        Gate::authorize('returns.manage');
        $ids = $this->bulkIds($request);
        $selected = $this->queries->returnsByIds($ids, withLines: true);
        $eligible = $selected->filter(fn (ReturnRequest $return): bool => $return->status->canMoveTo(ReturnStatus::Received));
        $result = new BulkResult;
        foreach ($selected->diff($eligible) as $return) {
            $this->skipReturn($result, $return);
        }
        $this->skipMissing($result, $ids, $selected);
        $skus = $variants->find($eligible->flatMap(fn (ReturnRequest $return) => $return->lines->pluck('variant_id'))->unique()->values()->all());

        return response()->json([
            'returns' => $eligible->map(fn (ReturnRequest $return): array => [
                'id' => $return->id,
                'number' => $return->number,
                'url' => route('admin.returns.returns.show', $return),
                'lines' => $return->lines->map(fn (ReturnLine $line): array => [
                    'id' => $line->id,
                    'sku' => $skus[$line->variant_id]->sku ?? null,
                    'name' => $skus[$line->variant_id]->productName ?? null,
                    'quantity' => $line->quantity,
                ])->all(),
            ])->values()->all(),
            'skipped' => count($ids) - $eligible->count(),
            'skipped_items' => $result->skipped(),
        ]);
    }

    public function bulkReceive(Request $request, ReturnService $returns): RedirectResponse
    {
        Gate::authorize('returns.manage');
        $data = $request->validate([
            'condition' => ['nullable', Rule::in(['sellable', 'damaged', 'mixed'])],
            'conditions' => ['exclude_unless:condition,mixed', 'required', 'array'],
            // Set hỏng một phần cần số hỏng từng món: nhận ở trang chi tiết.
            'conditions.*' => ['required', Rule::enum(ReturnCondition::class)->except(ReturnCondition::Partial)],
        ]);
        $mode = $data['condition'] ?? 'sellable';
        $conditions = $data['conditions'] ?? [];
        $ids = $this->bulkIds($request);
        $selected = $this->queries->returnsByIds($ids, withLines: $mode !== 'sellable');
        $eligible = $selected->filter(fn (ReturnRequest $return): bool => $return->status->canMoveTo(ReturnStatus::Received));
        if ($mode === 'mixed') {
            $selectedLines = $selected->flatMap(fn (ReturnRequest $return) => $return->lines->modelKeys())->all();
            $eligibleLines = $eligible->flatMap(fn (ReturnRequest $return) => $return->lines->modelKeys())->all();
            if (array_diff(array_keys($conditions), $selectedLines) !== [] || array_diff($eligibleLines, array_keys($conditions)) !== []) {
                throw ValidationException::withMessages(['conditions' => __('returns::messages.bulk_receive_invalid_lines')]);
            }
        }

        $done = 0;
        $result = new BulkResult;
        foreach ($selected->diff($eligible) as $return) {
            $this->skipReturn($result, $return);
        }
        foreach ($eligible as $return) {
            $lineConditions = match ($mode) {
                'mixed' => array_intersect_key($conditions, array_flip($return->lines->modelKeys())),
                'damaged' => array_fill_keys($return->lines->modelKeys(), ReturnCondition::Damaged->value),
                default => [],
            };
            try {
                $returns->receive($return->id, $lineConditions, null, requireAllConditions: $mode === 'mixed');
                $done++;
            } catch (BusinessRuleViolation $exception) {
                $this->skipReturn($result, $return, $exception);
            }
        }
        $this->skipMissing($result, $ids, $selected);

        $message = match ($mode) {
            'mixed' => 'returns::messages.bulk_received_mixed',
            'damaged' => 'returns::messages.bulk_received_damaged',
            default => 'returns::messages.bulk_received',
        };

        return $result->flash(back(), __($message, ['count' => $done, 'skipped' => count($ids) - $done]));
    }

    /**
     * @return list<int>
     */
    private function bulkIds(Request $request): array
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer', 'min:1']]);

        return array_values(array_unique(array_map('intval', $data['ids'])));
    }

    public function transition(ReturnRequest $return, Request $request, ReturnService $returns): RedirectResponse
    {
        Gate::authorize('returns.manage');
        $data = $request->validate([
            'to' => ['required', Rule::in(['approved', 'rejected', 'in_transit'])],
            'note' => ['nullable', 'required_if:to,rejected', 'string', 'max:255'],
            'lock_version' => ['required', 'integer'],
        ]);
        $returns->transition($return->id, ReturnStatus::from($data['to']), $data['note'] ?? null, 'staff', (int) $data['lock_version']);

        return back()->with('success', __('returns::messages.updated'));
    }

    public function receive(ReturnRequest $return, Request $request, ReturnService $returns): RedirectResponse
    {
        Gate::authorize('returns.manage');
        $data = $request->validate([
            'conditions' => ['array'],
            'conditions.*' => [Rule::enum(ReturnCondition::class)],
            'damaged' => ['array'],
            'damaged.*' => ['array'],
            'damaged.*.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $returns->receive($return->id, array_map('strval', $data['conditions'] ?? []), $data['note'] ?? null,
            damaged: array_map(fn (array $items): array => array_map('intval', $items), $data['damaged'] ?? []));

        return back()->with('success', __('returns::messages.received'));
    }

    public function resolve(ReturnRequest $return, Request $request, ReturnService $returns, OrderReader $orders): RedirectResponse
    {
        Gate::authorize('returns.refund');
        $exchange = $return->resolution === 'exchange';
        $data = $request->validate([
            'amount' => [$exchange ? 'nullable' : 'required', 'integer', 'min:0'], 'note' => ['nullable', 'string', 'max:255'],
            'return_shipping_fee' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'return_shipping_payer' => ['nullable', Rule::in([ReturnService::SHIPPING_PAYER_CUSTOMER, ReturnService::SHIPPING_PAYER_STORE])],
        ]);
        $returns->resolve(
            $return->id, $exchange ? null : (int) $data['amount'], $data['note'] ?? null,
            (int) ($data['return_shipping_fee'] ?? 0), $data['return_shipping_payer'] ?? null,
        );

        if ($exchange) {
            $number = $orders->find((int) $return->fresh()?->replacement_order_id)?->number;

            return back()->with('success', __('returns::messages.exchanged', ['number' => $number]));
        }

        return back()->with('success', __('returns::messages.resolved'));
    }

    /**
     * Lịch sử yêu cầu cho người đọc: mã lý do và ghi chú do hệ thống ghi → nhãn, nguồn → tên.
     *
     * @param  list<array{from: ?string, to: string, note: ?string, source: string, at: string}>  $events
     * @return list<array{from: ?string, to: string, note: ?string, source: ?string, at: string}>
     */
    private function events(array $events): array
    {
        $labels = [...$this->labels()['reason'], ...(array) __('returns::labels.event_note')];

        return array_map(function (array $event) use ($labels): array {
            [$code, $detail] = [...explode(':', (string) $event['note'], 2), ''];
            $note = isset($labels[$code]) ? implode(': ', array_filter([$labels[$code], trim($detail)])) : $event['note'];

            return [...$event, 'note' => $note, 'source' => ActorLabel::of($event['source'])];
        }, $events);
    }

    /**
     * Nhãn Admin; tên lý do lấy từ danh mục (cả lý do đã tắt — yêu cầu cũ vẫn hiện đúng tên).
     *
     * @return array<string, mixed>
     */
    private function labels(): array
    {
        return [...(array) __('returns::labels'), 'reason' => array_map(fn (mixed $reason): string => $this->reasons->label($reason->code, App::getLocale()), $this->reasons->all())];
    }
}
