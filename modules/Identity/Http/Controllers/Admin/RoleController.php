<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Application\AdminQueries;
use Modules\Identity\Application\RoleAdministration;
use Modules\Identity\Application\RolePresets;
use Modules\Identity\Application\StaffPhoneLogin;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Identity\Http\Requests\RoleRequest;
use Modules\Identity\Persistence\Models\Role;
use Modules\Identity\Persistence\Models\StaffUser;

/**
 * Admin → Vai trò (reference-parity §3.3-2): quyền nhóm theo tiền tố mã (`catalog.*`, `orders.*`…), gồm quyền plugin.
 */
final class RoleController
{
    public function __construct(private readonly AdminQueries $queries) {}

    public function index(): Response
    {
        Gate::authorize('staff.manage');

        return Inertia::render('Identity::Roles/Index', [
            'baseUrl' => route('admin.staff.roles.index'),
            'roles' => $this->queries->rolesWithUsage()->map(fn (Role $role): array => [
                ...$role->only(['id', 'code', 'name', 'is_system']),
                'permissions_count' => $role->permissions_count,
                'assignments_count' => $role->assignments_count,
            ])->all(),
        ]);
    }

    public function create(PermissionRegistry $registry): Response
    {
        Gate::authorize('staff.manage');

        return $this->form(null, $registry);
    }

    public function store(RoleRequest $request, RoleAdministration $roles): RedirectResponse
    {
        $role = $roles->create($this->actor($request), (string) $request->validated('code'), (string) $request->validated('name'), $request->permissions(), $request->boolean('phone_login'));

        return redirect()->route('admin.staff.roles.edit', $role)->with('success', __('identity::staff.role_saved'));
    }

    public function edit(Role $role, PermissionRegistry $registry): Response
    {
        Gate::authorize('staff.manage');

        return $this->form($role, $registry);
    }

    public function update(Role $role, RoleRequest $request, RoleAdministration $roles): RedirectResponse
    {
        $roles->update($this->actor($request), $role, (string) $request->validated('name'), $request->permissions(), $request->boolean('phone_login'));

        return back()->with('success', __('identity::staff.role_saved'));
    }

    public function destroy(Role $role, RoleAdministration $roles): RedirectResponse
    {
        Gate::authorize('staff.manage');
        $roles->delete($role);

        return redirect()->route('admin.staff.roles.index')->with('success', __('identity::staff.role_deleted'));
    }

    private function form(?Role $role, PermissionRegistry $registry): Response
    {
        $groups = [];
        foreach ($registry->all() as $code => $label) {
            $groups[explode('.', $code)[0]][] = ['code' => $code, 'label' => $label];
        }

        return Inertia::render('Identity::Roles/Form', [
            'baseUrl' => route('admin.staff.roles.index'),
            'role' => $role === null ? null : [
                ...$role->only(['id', 'code', 'name', 'is_system', 'phone_login']),
                'permissions' => $role->permissions()->pluck('permission')->all(),
                'assigned' => $role->assignments()->exists(),
            ],
            'groups' => array_map(fn (string $group, array $permissions): array => ['key' => $group, 'permissions' => $permissions], array_keys($groups), array_values($groups)),
            // Quyền không cho đăng nhập bằng mã: có một quyền trong đây thì ô bật đăng nhập bằng mã bị khoá.
            'passwordOnly' => StaffPhoneLogin::PASSWORD_ONLY,
            // Vai trò mẫu cho từng team — chỉ khi thêm mới; chọn mẫu điền sẵn tên, mã, quyền (vẫn chỉnh được trước khi lưu).
            'presets' => $role === null ? app(RolePresets::class)->all() : [],
        ]);
    }

    private function actor(Request $request): StaffUser
    {
        /** @var StaffUser */
        return $request->user('staff');
    }
}
