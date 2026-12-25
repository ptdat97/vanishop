<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Application\AdminQueries;
use Modules\Identity\Application\StaffAdministration;
use Modules\Identity\Http\Requests\StaffRequest;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Http\ListSort;
use Modules\Shared\Support\Phones;

/**
 * Admin → Nhân viên (reference-parity §3.3-1): mời, sửa tên + vai trò theo phạm vi, khoá/mở khoá. Không xoá cứng.
 */
final class StaffController
{
    public function __construct(private readonly AdminQueries $queries) {}

    public function index(Request $request): Response
    {
        Gate::authorize('staff.manage');
        $perPage = ListPage::perPage($request);
        $search = trim((string) $request->query('q', ''));
        $role = (int) $request->query('role', 0);
        $status = (string) $request->query('status', '');

        $sort = ListSort::fromRequest($request, ['name' => 'name', 'last_login_at' => 'last_login_at']);
        $staff = $this->queries->staff($search, $role, $status, $perPage, $sort);

        return Inertia::render('Identity::Staff/Index', [
            'baseUrl' => route('admin.staff.index'),
            'labels' => __('identity::labels'),
            'filters' => ['q' => $search, 'role' => $role ?: null, 'status' => $status ?: null],
            'sort' => $sort?->toArray(),
            'roles' => $this->queries->roleOptions(['id', 'name']),
            'pagination' => ListPage::props($staff),
            'staff' => $staff->getCollection()->map(fn (StaffUser $member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'status' => $member->status,
                'roles' => $member->roleAssignments->map(fn (mixed $assignment): string => $assignment->role->name)->unique()->values()->all(),
                'last_login_at' => $member->last_login_at?->toIso8601String(),
            ])->all(),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('staff.manage');

        return $this->form(null, []);
    }

    public function store(StaffRequest $request, StaffAdministration $administration): RedirectResponse
    {
        $staff = $administration->invite($this->actor($request), (string) $request->validated('name'), (string) $request->validated('email'), $request->assignments());

        return redirect()->route('admin.staff.edit', $staff)->with('success', __('identity::staff.invited', ['email' => $staff->email]));
    }

    public function edit(StaffUser $staff, StaffAdministration $administration): Response
    {
        Gate::authorize('staff.manage');

        return $this->form($staff, $administration->assignmentsOf($staff));
    }

    public function update(StaffUser $staff, StaffRequest $request, StaffAdministration $administration): RedirectResponse
    {
        $administration->update($this->actor($request), $staff, (string) $request->validated('name'), $request->assignments());

        return back()->with('success', __('identity::staff.saved'));
    }

    public function lock(StaffUser $staff, Request $request, StaffAdministration $administration): RedirectResponse
    {
        Gate::authorize('staff.manage');
        $administration->lock($this->actor($request), $staff);

        return back()->with('success', __('identity::staff.locked'));
    }

    public function unlock(StaffUser $staff, Request $request, StaffAdministration $administration): RedirectResponse
    {
        Gate::authorize('staff.manage');
        $administration->unlock($this->actor($request), $staff);

        return back()->with('success', __('identity::staff.unlocked'));
    }

    public function resendInvite(StaffUser $staff, StaffAdministration $administration): RedirectResponse
    {
        Gate::authorize('staff.manage');
        $administration->resendInvite($staff);

        return back()->with('success', __('identity::staff.invite_resent'));
    }

    /**
     * @param  list<array{role_id: int}>  $assignments
     */
    private function form(?StaffUser $staff, array $assignments): Response
    {
        return Inertia::render('Identity::Staff/Form', [
            'baseUrl' => route('admin.staff.index'),
            'labels' => __('identity::labels'),
            'staff' => $staff === null ? null : [
                ...$staff->only(['id', 'name', 'email', 'status']),
                'phone' => $staff->phone === null ? null : Phones::display($staff->phone),
                'last_login_at' => $staff->last_login_at?->toIso8601String(),
                'is_self' => $staff->is(request()->user('staff')),
            ],
            'assignments' => $assignments,
            'roles' => $this->queries->roleOptions(['id', 'code', 'name']),
        ]);
    }

    private function actor(Request $request): StaffUser
    {
        /** @var StaffUser */
        return $request->user('staff');
    }
}
