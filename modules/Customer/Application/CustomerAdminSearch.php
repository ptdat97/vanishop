<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Illuminate\Support\Facades\Gate;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Extension\Contracts\AdminSearchProvider;
use Modules\Extension\Contracts\Data\SearchResult;
use Modules\Ordering\Contracts\Data\OrderPermissions;
use Modules\Shared\Support\ContactMask;
use Modules\Shared\Support\Phones;

/**
 * Nhóm "Khách hàng" của bảng lệnh Ctrl+K: tìm như danh sách khách (SĐT, email, tên, mã khách). Tên/SĐT/email bị che khi
 * nhân viên thiếu quyền xem liên hệ.
 */
final class CustomerAdminSearch implements AdminSearchProvider
{
    public function __construct(private readonly CustomerQueries $queries) {}

    public function key(): string
    {
        return 'customers';
    }

    public function label(): string
    {
        return __('customer::texts.admin_search.customers');
    }

    public function permission(): string
    {
        return 'customers.view';
    }

    public function order(): int
    {
        return 30;
    }

    public function search(string $term, int $limit): array
    {
        $contacts = Gate::allows(OrderPermissions::CUSTOMER_CONTACTS);

        return collect($this->queries->search($term, null, $limit)->items())->map(fn (Customer $customer): SearchResult => new SearchResult(
            ($contacts ? $customer->full_name : ContactMask::name($customer->full_name)) ?: $customer->public_id,
            route('admin.customers.show', $customer->public_id),
            implode(' · ', array_filter([
                $contacts ? Phones::display($customer->phone) : ContactMask::phone($customer->phone),
                $contacts ? $customer->email : ContactMask::email($customer->email),
            ])),
        ))->values()->all();
    }
}
