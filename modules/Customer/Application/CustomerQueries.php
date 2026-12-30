<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Shared\Http\ListSort;
use Modules\Shared\Support\DeferredPage;
use Modules\Shared\Support\Phones;

/**
 * Truy vấn cho màn hình Admin khách hàng.
 */
final class CustomerQueries
{
    /**
     * @param  list<int>|null  $ids  giới hạn theo bộ lọc của plugin
     * @return LengthAwarePaginator<int, Customer>
     */
    public function search(?string $q, ?string $status, int $perPage = 30, ?array $ids = null, ?int $groupId = null, ?string $tag = null, ?ListSort $sort = null, ?PurchaseFilter $purchases = null): LengthAwarePaginator
    {
        $q = trim((string) $q);
        $phone = $q === '' ? null : Phones::recognize($q);

        // Trang sâu nhanh (db-refactor L54): id qua index phủ rồi nạp dòng của trang.
        return DeferredPage::paginate(Customer::query()
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $phone !== null
                ? $query->where('phone', $phone->e164)
                : $query->where('email', 'like', '%'.mb_strtolower($q).'%')->orWhere('full_name', 'like', "%{$q}%")->orWhere('public_id', strtoupper($q))))
            ->when($ids !== null, fn (Builder $query) => $query->whereIn('id', $ids))
            ->when($groupId !== null, fn (Builder $query) => $query->where('customer_group_id', $groupId))
            ->when($tag !== null && $tag !== '', fn (Builder $query) => $query->whereIn('id', fn (Builder $sub) => $sub->select('customer_id')->from('customer_tags')->where('tag', $tag)))
            ->when($purchases !== null, fn (Builder $query) => $purchases->apply($query))
            ->when($sort !== null, fn (Builder $query) => $sort->apply($query), fn (Builder $query) => $query->orderByDesc('id')), $perPage);
    }

    public function byPublicId(string $publicId): ?Customer
    {
        return Customer::query()->where('public_id', strtoupper($publicId))->first();
    }
}
