<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Identity\Persistence\Models\Role;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Http\ListSort;

/**
 * Truy vấn đọc cho màn hình Admin của Identity (nhân viên, vai trò, nhật ký thao tác) — controller không tự truy vấn (D4, R9).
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
     * Nhật ký thao tác, mới nhất trước. `$subjectIds` là các đối tượng có mã trùng `$filter->subject`; chữ tìm còn được so thẳng
     * với `subject_id` (khoá cấu hình, id plugin, id bản ghi).
     *
     * @param  array<string, list<string>>  $subjectIds  loại => id
     * @return LengthAwarePaginator<int, AuditLog>
     */
    public function auditLogs(AuditFilter $filter, array $subjectIds, int $perPage): LengthAwarePaginator
    {
        return AuditLog::query()
            ->when($filter->actorType(), fn (Builder $query, ActorType $type) => $query->where(fn (Builder $query) => $query
                ->where('actor_type', $type->value)
                // Màn mặc định hiện cả lần đăng nhập Admin sai, dù chưa biết người làm.
                ->when($filter->actor === '', fn (Builder $query) => $query->orWhereIn('action', RecordStaffLogin::FAILURES))))
            ->when($filter->staffId(), fn (Builder $query, int $id) => $query->where('actor_id', $id))
            ->when($filter->action !== '', fn (Builder $query) => $query->where('action', $filter->action))
            ->when($filter->subjectType !== '', fn (Builder $query) => $query->where('subject_type', $filter->subjectType))
            ->when($filter->subject !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($filter, $subjectIds): void {
                $query->where('subject_id', ltrim($filter->subject, '#'));
                foreach ($subjectIds as $type => $ids) {
                    $query->orWhere(fn (Builder $query) => $query->where('subject_type', $type)->whereIn('subject_id', $ids));
                }
            }))
            ->when($filter->since(), fn (Builder $query, string $since) => $query->where('created_at', '>=', $since))
            ->when($filter->before(), fn (Builder $query, string $before) => $query->where('created_at', '<', $before))
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Mọi nhân viên, kể cả đã khoá — để lọc nhật ký.
     *
     * @return list<array{value: string, label: string}>
     */
    public function staffOptions(): array
    {
        return array_values(StaffUser::query()->orderBy('name')->orderBy('id')->get(['id', 'name'])
            ->map(fn (StaffUser $staff): array => ['value' => (string) $staff->id, 'label' => $staff->name])->all());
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
