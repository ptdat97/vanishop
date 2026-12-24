<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Modules\Identity\Application\SavedFilters;
use Modules\Identity\Persistence\Models\StaffUser;

/**
 * Bộ lọc danh sách của chính nhân viên đang đăng nhập (L116): chỉ lưu tham số trên URL, quyền xem dữ liệu vẫn do từng danh
 * sách kiểm.
 */
final class SavedFilterController
{
    public function __construct(private readonly SavedFilters $filters) {}

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('admin.access');
        $data = $request->validate([
            'screen' => ['required', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:60'],
            'query' => ['required', 'string', 'max:2000', 'not_regex:/[#\s]/'],
        ]);
        $created = $this->filters->save($this->staffId($request), $data['screen'], $data['name'], $data['query']);

        return back()->with('success', __($created ? 'identity::staff.saved_filter_created' : 'identity::staff.saved_filter_replaced', ['name' => $data['name']]));
    }

    public function destroy(Request $request, int $filter): RedirectResponse
    {
        Gate::authorize('admin.access');
        $this->filters->delete($this->staffId($request), $filter);

        return back()->with('success', __('identity::staff.saved_filter_deleted'));
    }

    private function staffId(Request $request): int
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 403);

        return $staff->id;
    }
}
