<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Identity\Application\RolePresets;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Identity\Persistence\Models\Role;
use Modules\Identity\Persistence\Models\StaffUser;

/**
 * Bốn vai trò mẫu theo team (Vận hành đơn, Marketing, Nội dung, Phân tích) và nhân viên demo: mỗi team một người, thêm một
 * người mới được mời và một người đã khoá. Máy dev (mật khẩu biết trước) có thêm chủ cửa hàng `chu-shop@example.com`; môi trường
 * khác tạo bằng `vani:staff:create-owner`.
 *
 * Đăng nhập Admin: `chu-shop@example.com`, `don-hang@example.com`, `marketing@example.com`, `noi-dung@example.com`, `phan-tich@example.com`; mật khẩu
 * {@see DemoPassword::LOCAL} ở máy dev, ngẫu nhiên ở môi trường khác.
 */
final class StaffSeeder extends Seeder
{
    public const ORDER_OPS = 'don-hang@example.com';

    public const OWNER = 'chu-shop@example.com';

    /** email => [tên, mã vai trò mẫu, trạng thái]. */
    private const STAFF = [
        self::ORDER_OPS => ['Ngô Bảo Châu (demo)', 'order_ops', StaffUser::STATUS_ACTIVE],
        'marketing@example.com' => ['Hồ Gia Hân (demo)', 'marketing', StaffUser::STATUS_ACTIVE],
        'noi-dung@example.com' => ['Đặng Quỳnh Như (demo)', 'content', StaffUser::STATUS_ACTIVE],
        'phan-tich@example.com' => ['Bùi Đức Huy (demo)', 'analyst', StaffUser::STATUS_ACTIVE],
        'nhan-vien-moi@example.com' => ['Lý Thanh Trúc (demo)', 'order_ops', StaffUser::STATUS_INVITED],
        'da-nghi@example.com' => ['Mai Anh Tuấn (demo)', 'content', StaffUser::STATUS_LOCKED],
    ];

    public function run(RolePresets $presets): void
    {
        DB::transaction(function () use ($presets): void {
            $roles = [];
            foreach ($presets->all() as $preset) {
                $role = Role::query()->where('code', $preset['code'])->first();
                if ($role === null) {
                    $role = Role::query()->create(['code' => $preset['code'], 'name' => $preset['name'], 'is_system' => false]);
                    $role->syncPermissions($preset['permissions']);
                }
                $roles[$preset['key']] = $role;
            }

            foreach (self::STAFF as $email => [$name, $preset, $status]) {
                if (StaffUser::query()->where('email', $email)->exists()) {
                    continue;
                }
                $staff = StaffUser::query()->create(['name' => $name, 'email' => $email, 'status' => $status,
                    'password' => $status === StaffUser::STATUS_ACTIVE ? DemoPassword::value() : Str::random(64)]);
                $staff->roleAssignments()->create(['role_id' => $roles[$preset]->id]);
            }
            $this->seedOwner();
        });
    }

    /** Chỉ khi chưa có chủ cửa hàng nào và mật khẩu demo không phải chuỗi ngẫu nhiên. */
    private function seedOwner(): void
    {
        if (! DemoPassword::isKnown() || StaffUser::query()->whereHas('roleAssignments.role', fn (Builder $query) => $query->where('is_system', true))->exists()) {
            return;
        }
        $role = Role::query()->firstOrCreate(['code' => 'owner_admin'], ['name' => 'Owner Admin', 'is_system' => true]);
        $role->syncPermissions([PermissionRegistry::WILDCARD]);
        $owner = StaffUser::query()->create(['name' => 'Trần Vani (demo)', 'email' => self::OWNER, 'status' => StaffUser::STATUS_ACTIVE, 'password' => DemoPassword::value()]);
        $owner->roleAssignments()->create(['role_id' => $role->id]);
    }
}
