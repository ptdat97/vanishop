<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Illuminate\Support\Facades\Gate;
use Modules\Extension\Contracts\AdminSearchProvider;
use Modules\Extension\Contracts\Data\SearchResult;
use Modules\Ordering\Contracts\Data\OrderPermissions;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Support\ContactMask;
use Modules\Shared\Support\MoneyFormatter;

/**
 * Nhóm "Đơn hàng" của bảng lệnh Ctrl+K: tìm như ô tìm của danh sách đơn (số đơn chính xác hoặc SĐT khách). Tên khách bị che
 * khi nhân viên thiếu quyền xem liên hệ.
 */
final class OrderAdminSearch implements AdminSearchProvider
{
    public function __construct(
        private readonly OrderQueries $queries,
        private readonly MoneyFormatter $money,
    ) {}

    public function key(): string
    {
        return 'orders';
    }

    public function label(): string
    {
        return __('ordering::texts.admin_search.orders');
    }

    public function permission(): string
    {
        return 'orders.view';
    }

    public function order(): int
    {
        return 10;
    }

    public function search(string $term, int $limit): array
    {
        $contacts = Gate::allows(OrderPermissions::CUSTOMER_CONTACTS);

        return collect($this->queries->search(['q' => $term], $limit, total: 0)->items())->map(function (Order $order) use ($contacts): SearchResult {
            $name = $order->customer_snapshot['full_name'] ?? null;

            return new SearchResult(
                $order->number,
                route('admin.orders.orders.show', $order),
                implode(' · ', array_filter([
                    $contacts ? $name : ContactMask::name($name),
                    __("ordering::labels.order_status.{$order->order_status->value}"),
                    $this->money->formatAmount((int) $order->total_amount, $order->currency_code),
                ])),
            );
        })->values()->all();
    }
}
