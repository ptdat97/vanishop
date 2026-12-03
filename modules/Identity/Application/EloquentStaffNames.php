<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Contracts\Database\Query\Builder;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Identity\Contracts\StaffDirectory;
use Modules\Identity\Contracts\StaffNames;
use Modules\Identity\Persistence\Models\StaffUser;

final class EloquentStaffNames implements StaffDirectory, StaffNames
{
    public function eligibleFor(string $permission): array
    {
        return StaffUser::query()->where('status', StaffUser::STATUS_ACTIVE)
            ->whereHas('roleAssignments.role.permissions', fn (Builder $query) => $query->whereIn('permission', ['admin.access', PermissionRegistry::WILDCARD]))
            ->whereHas('roleAssignments.role.permissions', fn (Builder $query) => $query->whereIn('permission', [$permission, PermissionRegistry::WILDCARD]))
            ->orderBy('name')->orderBy('id')->pluck('name', 'id')->all();
    }

    public function names(array $staffIds): array
    {
        if ($staffIds === []) {
            return [];
        }

        return StaffUser::query()->whereKey(array_values(array_unique($staffIds)))->pluck('name', 'id')
            ->mapWithKeys(fn (mixed $name, mixed $id): array => [(int) $id => (string) $name])->all();
    }
}
