<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Persistence\Models\StaffSavedFilter;
use Modules\Identity\Persistence\Models\StaffUser;

/**
 * Bộ lọc danh sách Admin lưu sẵn theo nhân viên (L116); ai chỉ thấy và sửa bộ lọc của người đó. `ListFilterBar` tự hiện ở mọi
 * danh sách, kể cả của plugin.
 */
final class SavedFilters
{
    /** Tối đa bộ lọc của một nhân viên ở một danh sách. */
    public const int MAX_PER_SCREEN = 20;

    /**
     * @return list<array{id: int, name: string, query: string}>
     */
    public function forScreen(int $staffId, string $screen): array
    {
        return StaffSavedFilter::query()->where('staff_user_id', $staffId)->where('screen', $screen)->orderBy('id')->get()
            ->map(fn (StaffSavedFilter $filter): array => ['id' => $filter->id, 'name' => $filter->name, 'query' => $filter->query])->values()->all();
    }

    /**
     * Lưu bộ lọc; trùng tên ở cùng danh sách thì thay nội dung.
     *
     * @return bool true = thêm mới, false = thay bộ lọc cùng tên
     */
    public function save(int $staffId, string $screen, string $name, string $query): bool
    {
        if (! str_starts_with($screen, 'admin.') || ! Route::has($screen)) {
            throw ValidationException::withMessages(['screen' => __('validation.in', ['attribute' => 'screen'])]);
        }

        return DB::transaction(function () use ($staffId, $screen, $name, $query): bool {
            // Khoá theo nhân viên: bấm Lưu hai lần không tạo hai bộ lọc cùng tên.
            StaffUser::query()->whereKey($staffId)->lockForUpdate()->firstOrFail();
            $filters = StaffSavedFilter::query()->where('staff_user_id', $staffId)->where('screen', $screen)->get();
            $same = $filters->first(fn (StaffSavedFilter $filter): bool => $filter->name === $name);
            if ($same !== null) {
                $same->update(['query' => $query]);

                return false;
            }
            if ($filters->count() >= self::MAX_PER_SCREEN) {
                throw ValidationException::withMessages(['business' => __('identity::staff.saved_filter_limit', ['max' => self::MAX_PER_SCREEN])]);
            }
            StaffSavedFilter::query()->create(['staff_user_id' => $staffId, 'screen' => $screen, 'name' => $name, 'query' => $query]);

            return true;
        });
    }

    /** Xoá bộ lọc của chính nhân viên; đã xoá ở nơi khác thì coi như xong. */
    public function delete(int $staffId, int $id): void
    {
        StaffSavedFilter::query()->where('staff_user_id', $staffId)->whereKey($id)->delete();
    }
}
