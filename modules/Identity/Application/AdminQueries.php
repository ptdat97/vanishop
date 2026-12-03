<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Identity\Persistence\Models\Role;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Http\ListSort;

/**
 * Truy vấn đọc cho màn hình Admin của Identity (nhân viên, vai trò) — controller không tự truy vấn (D4, R9).
 */
final class AdminQueries
{
    /**
     * @return Collection<int, Role>
     */
    public function rolesWithUsage(): Collection
    {
        return Role::query()->withCount(['permissions', 'assignments'])->orderBy('name')->get();
    }

    /**
     * Danh sách nhân viên: tìm theo tên/email, lọc vai trò, trạng thái.
     *
     * @return LengthAwarePaginator<int, StaffUser>
     */
    public function staff(string $search, int $role, string $status, int $perPage, ?ListSort $sort = null): LengthAwarePaginator
    {
        return StaffUser::query()
            ->with('roleAssignments.role')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
            ->when($role > 0, fn (Builder $query) => $query->whereHas('roleAssignments', fn (Builder $query) => $query->where('role_id', $role)))
            ->when(in_array($status, [StaffUser::STATUS_ACTIVE, StaffUser::STATUS_INVITED, StaffUser::STATUS_LOCKED], true), fn (Builder $query) => $query->where('status', $status))
            ->when($sort !== null, fn (Builder $query) => $sort->apply($query), fn (Builder $query) => $query->orderBy('name'))
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  list<string>  $columns
     * @return list<Role>
     */
    public function roleOptions(array $columns): array
    {
        return Role::query()->orderBy('name')->get($columns)->all();
    }
}
