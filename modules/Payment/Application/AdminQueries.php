<?php

declare(strict_types=1);

namespace Modules\Payment\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Payment\Domain\RefundStatus;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Persistence\Models\Refund;
use Modules\Shared\Http\ListSort;
use Modules\Shared\Support\DeferredPage;

/**
 * Truy vấn đọc cho màn hình Admin của Payment — controller không tự truy vấn (D4, R9).
 */
final class AdminQueries
{
    /**
     * Danh sách khoản thanh toán: lọc trạng thái, theo đơn (`$orderId` null = mọi đơn, 0 = không đơn nào), id của plugin.
     *
     * @param  list<int>|null  $ids
     * @return LengthAwarePaginator<int, Payment>
     */
    public function payments(string $status, ?int $orderId, ?array $ids, int $perPage, ?ListSort $sort = null): LengthAwarePaginator
    {
        return DeferredPage::paginate(Payment::query()
            ->when($status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($orderId !== null, fn (Builder $query) => $query->where('order_id', $orderId))
            ->when($ids !== null, fn (Builder $query) => $query->whereIn('id', $ids))
            ->when($sort !== null, fn (Builder $query) => $sort->apply($query), fn (Builder $query) => $query->orderByDesc('id')), $perPage); // trang sâu nhanh (L54)
    }

    /**
     * Số khoản thanh toán theo trạng thái cho tab trạng thái — cùng bộ lọc đơn/plugin của danh sách, không theo trạng thái
     * đang chọn. Một truy vấn gom nhóm trên chỉ mục `status`.
     *
     * @param  list<int>|null  $ids
     * @return array<string, int>
     */
    public function statusCounts(?int $orderId, ?array $ids): array
    {
        return Payment::query()
            ->when($orderId !== null, fn (Builder $query) => $query->where('order_id', $orderId))
            ->when($ids !== null, fn (Builder $query) => $query->whereIn('id', $ids))
            ->toBase()->groupBy('status')->selectRaw('status, count(*) as aggregate')
            ->pluck('aggregate', 'status')->map(fn (mixed $count): int => (int) $count)->all();
    }

    /**
     * Khoản hoàn chờ chuyển trả hoặc đang chuyển trả (khu "Hoàn tiền chờ xử lý").
     *
     * @return Collection<int, Refund>
     */
    public function refundsAwaitingPayout(?int $orderId = null): Collection
    {
        return Refund::query()->whereIn('payment_id', Payment::query()->select('id')->when($orderId !== null, fn (Builder $query) => $query->where('order_id', $orderId)))
            ->whereIn('status', [RefundStatus::Requested->value, RefundStatus::PayingOut->value])->orderBy('id')->get();
    }

    /**
     * @param  list<int>  $paymentIds
     * @return array<int, int>
     */
    public function paymentOrders(array $paymentIds): array
    {
        return Payment::query()->whereKey($paymentIds)->pluck('order_id', 'id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * @param  list<int>  $paymentIds
     * @return array<int, string> id khoản thanh toán → mã tiền tệ
     */
    public function paymentCurrencies(array $paymentIds): array
    {
        return Payment::query()->whereKey($paymentIds)->pluck('currency_code', 'id')->all();
    }

    public function paymentExists(int $paymentId): bool
    {
        return Payment::query()->whereKey($paymentId)->exists();
    }
}
