<?php

declare(strict_types=1);

namespace Modules\Customer\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Customer\Application\AccountLifecycle;
use Modules\Customer\Application\AddressBook;
use Modules\Customer\Application\AdminQueries;
use Modules\Customer\Application\ConsentService;
use Modules\Customer\Application\CustomerInsights;
use Modules\Customer\Application\CustomerQueries;
use Modules\Customer\Application\CustomerSegmentService;
use Modules\Customer\Application\PersonalDataFile;
use Modules\Customer\Application\PurchaseFilter;
use Modules\Customer\Application\RegistrationConsents;
use Modules\Customer\Contracts\CustomerNotes;
use Modules\Customer\Domain\CustomerStatus;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Extension\Contracts\AdminScreen;
use Modules\Extension\Contracts\Data\Metric;
use Modules\Extension\Contracts\Data\Series;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Ordering\Contracts\CustomerOrders;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Ordering\Contracts\Data\OrderPermissions;
use Modules\Shared\Http\ListFilters;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Http\ListSort;
use Modules\Shared\Support\AddressLines;
use Modules\Shared\Support\ContactMask;
use Modules\Shared\Support\Phones;
use Modules\Shared\Support\StoreClock;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Khách hàng của cửa hàng.
 */
final class CustomerController
{
    public function __construct(private readonly AdminQueries $queries) {}

    public function index(Request $request, CustomerQueries $queries, AdminScreen $screen, CustomerSegmentService $segments): Response
    {
        Gate::authorize('customers.view');
        $perPage = ListPage::perPage($request);
        $q = is_string($request->query('q')) ? $request->query('q') : null;
        $status = is_string($request->query('status')) ? $request->query('status') : null;
        $extensionFilters = (array) $request->query('ext', []);
        $group = is_numeric($request->query('group')) ? (int) $request->query('group') : null;
        $tag = is_string($request->query('tag')) && $request->query('tag') !== '' ? (string) $request->query('tag') : null;
        $sort = ListSort::fromRequest($request, [
            'full_name' => 'customers.full_name', 'created_at' => 'customers.created_at',
            'orders_count' => 'customers.orders_count', 'total_spent' => 'customers.total_spent', 'last_order_at' => 'customers.last_order_at',
        ]);
        $purchases = PurchaseFilter::fromQuery($request->query());
        $page = $queries->search($q, $status, $perPage, ids: $screen->filterIds('customer', $extensionFilters), groupId: $group, tag: $tag, sort: $sort, purchases: $purchases);
        $groups = $segments->groups();
        $groupNames = collect($groups)->pluck('name', 'id');

        return Inertia::render('Customer::Customers/Index', [
            'baseUrl' => route('admin.customers.index'),
            'labels' => __('customer::labels'),
            'filters' => ['q' => $q, 'status' => $status, 'group' => $group, 'tag' => $tag, ...$purchases->toArray()],
            'lastOrderOptions' => PurchaseFilter::lastOrderOptions(),
            'sort' => $sort?->toArray(),
            'statuses' => array_column(CustomerStatus::cases(), 'value'),
            'groups' => $groups,
            'customers' => collect($page->items())->map(fn (Customer $customer): array => [...$this->row($customer), 'group' => $groupNames[$customer->customer_group_id] ?? null])->all(),
            'pagination' => ListPage::props($page),
            'extensions' => [
                ...$screen->columns('customer', collect($page->items())->pluck('id')->all()),
                'filters' => $screen->filters('customer'),
                'filterValues' => $extensionFilters,
            ],
        ]);
    }

    /**
     * Nhân viên thêm ghi chú CSKH (trang khách, thẻ "Ghi chú CSKH" trên trang đơn).
     */
    public function addNote(string $customer, Request $request, CustomerQueries $queries, CustomerNotes $notes): RedirectResponse
    {
        Gate::authorize('customers.segment');
        $model = $queries->byPublicId($customer) ?? abort(404);
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);
        $notes->add($model->id, $data['note'], 'staff');

        return back()->with('success', __('customer::messages.note_added'));
    }

    public function show(string $customer, Request $request, CustomerQueries $queries, AddressBook $addresses, ConsentService $consents, CustomerInsights $insights, CustomerOrders $orders, AdminScreen $screen, CustomerSegmentService $segments): Response
    {
        Gate::authorize('customers.view');
        $model = $queries->byPublicId($customer) ?? abort(404);

        return Inertia::render('Customer::Customers/Show', [
            'baseUrl' => route('admin.customers.index'),
            'listUrl' => $this->customerListUrl($request),
            'labels' => __('customer::labels'),
            'customer' => [
                ...$this->row($model),
                // Ngày sinh là ngày lịch, không đổi múi giờ.
                'birth_date' => $model->birth_date?->format((string) config('vanishop.locale.formats.date')),
                'gender' => $model->gender,
                'last_login_at' => StoreClock::format($model->last_login_at),
                'merged_into' => $model->merged_into_id === null ? null : $this->queries->publicId((int) $model->merged_into_id),
            ],
            'segment' => ['customer_group_id' => $model->customer_group_id, 'tags' => $segments->tagsOf($model->id), 'groups' => $segments->groups()],
            // Ghi chú CSKH (nhân viên + plugin, EP v3 X6).
            'notes' => app(CustomerNotes::class)->latest($model->id),
            'addresses' => Gate::allows(OrderPermissions::CUSTOMER_CONTACTS) ? array_map(fn (array $address): array => [...$address, 'phone' => Phones::display($address['phone'])], $addresses->all($model->id)) : array_map(fn (array $address): array => [
                ...$address, 'full_name' => ContactMask::name($address['full_name']), 'phone' => ContactMask::phone($address['phone']), 'street_line' => ContactMask::HIDDEN,
                'formatted' => AddressLines::inline([...$address, 'street_line' => ContactMask::HIDDEN]),
            ], $addresses->all($model->id)),
            'consents' => $consents->all($model->id),
            'terms' => [
                'history' => array_map(fn (array $event): array => [
                    'version' => $event['version'], 'accepted_at' => StoreClock::format($event['accepted_at']), 'source' => $event['source'],
                    'url' => $event['version'] === null ? null : app(RegistrationConsents::class)->versionUrl($event['version']),
                ], $consents->termsHistory($model->id)),
            ],
            // Tổng chi tiêu, số đơn, giá trị TB, chi tiêu theo tháng — tải sau khung trang.
            'insights' => Inertia::defer(fn (): array => array_map(fn (Metric|Series $insight): array => $insight->toArray(), $insights($model))),
            'orders' => array_map(fn (OrderDetail $order): array => [
                'number' => $order->number, 'status' => $order->customerStatus['label'], 'total' => $order->amounts['total'], 'currency' => $order->currencyCode,
                'placed_at' => StoreClock::format($order->placedAt),
            ], $orders->ofCustomer($model->id, 1, 20)['data']),
            'can' => [
                'merge' => Gate::allows('customers.merge'),
                'anonymize' => Gate::allows('customers.anonymize'),
                'segment' => Gate::allows('customers.segment'),
                'export' => $this->canExport(),
            ],
            'extensions' => ['id' => $model->id, 'actions' => $screen->actions('customer', 'detail'), 'tabs' => $screen->tabs('customer', $model->id)],
        ]);
    }

    /**
     * Hợp nhất khách đang xem (nguồn) vào khách đích.
     */
    public function merge(string $customer, Request $request, CustomerQueries $queries, AccountLifecycle $lifecycle): RedirectResponse
    {
        Gate::authorize('customers.merge');
        $data = $request->validate(['target' => ['required', 'string', 'size:26']]);
        $source = $queries->byPublicId($customer) ?? abort(404);
        $target = $queries->byPublicId($data['target']) ?? throw ValidationException::withMessages(['target' => __('customer::texts.customer_controller.target_customer_not_found')]);

        $lifecycle->merge($source->id, $target->id);

        return redirect()->route('admin.customers.show', $target->public_id)->with('success', __('customer::messages.merged'));
    }

    /**
     * Khách yêu cầu bản sao dữ liệu cá nhân, kể cả khách vãng lai không có tài khoản. File không che liên hệ nên cần cả quyền xem liên hệ.
     */
    public function export(string $customer, CustomerQueries $queries, PersonalDataFile $file, AuditLogger $audit): BinaryFileResponse
    {
        Gate::authorize('customers.export');
        Gate::authorize(OrderPermissions::CUSTOMER_CONTACTS);
        $model = $queries->byPublicId($customer) ?? abort(404);
        abort_unless($model->isActive(), 404);
        $path = $file->write($model->id);
        $audit->record('customer.data_exported', 'customer', $model->id);

        return response()->download($path, 'du-lieu-khach-'.now(StoreClock::timezone())->format('Ymd-Hi').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ])->setPrivate()->deleteFileAfterSend();
    }

    private function canExport(): bool
    {
        return Gate::allows('customers.export') && Gate::allows(OrderPermissions::CUSTOMER_CONTACTS);
    }

    public function anonymize(string $customer, CustomerQueries $queries, AccountLifecycle $lifecycle): RedirectResponse
    {
        Gate::authorize('customers.anonymize');
        $model = $queries->byPublicId($customer) ?? abort(404);
        $lifecycle->anonymize($model->id, 'staff');

        return back()->with('success', __('customer::messages.anonymized'));
    }

    /**
     * Gán nhóm khách + tag (Phase 8). Tag nhập phân tách dấu phẩy, chuẩn hoá thành slug.
     */
    public function segment(string $customer, Request $request, CustomerQueries $queries, CustomerSegmentService $segments): RedirectResponse
    {
        Gate::authorize('customers.segment');
        $model = $queries->byPublicId($customer) ?? abort(404);
        $data = $request->validate(['customer_group_id' => ['nullable', 'integer'], 'tags' => ['nullable', 'string', 'max:1000']]);
        $segments->assign($model, isset($data['customer_group_id']) ? (int) $data['customer_group_id'] : null, explode(',', (string) ($data['tags'] ?? '')));

        return back()->with('success', __('customer::messages.segment_saved'));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Customer $customer): array
    {
        // Không có quyền xem liên hệ (customers.pii): tên, SĐT, email dạng che.
        $contacts = Gate::allows(OrderPermissions::CUSTOMER_CONTACTS);

        return [
            'id' => $customer->public_id, 'ref' => $customer->id,
            'phone' => $contacts ? Phones::display($customer->phone) : ContactMask::phone($customer->phone),
            'email' => $contacts ? $customer->email : ContactMask::email($customer->email),
            'full_name' => $contacts ? $customer->full_name : ContactMask::name($customer->full_name),
            'status' => $customer->status->value, 'registered' => $customer->isRegistered(),
            'created_at' => StoreClock::format($customer->created_at),
            'orders_count' => $customer->orders_count, 'total_spent' => $customer->total_spent, 'last_order_at' => StoreClock::format($customer->last_order_at, 'date'),
        ];
    }

    private function customerListUrl(Request $request): string
    {
        return route('admin.customers.index', ListFilters::retained($request, ['q', 'status', 'group', 'tag', ...PurchaseFilter::KEYS]));
    }
}
