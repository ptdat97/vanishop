<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Identity\Persistence\Models\Role;
use Modules\Identity\Persistence\Models\StaffUser;

/*
| reference-parity §3.3-1/2/4 (R1): Admin → Nhân viên, Vai trò, quên mật khẩu Admin.
*/

/** Link trong email gửi đi (lấy từ nội dung mail đã chặn). */
function sentLinks(): array
{
    return array_map(fn (MessageSending $event): string => (string) preg_replace('/.*?(https?:\/\/\S+).*/s', '$1', $event->message->getTextBody()), Event::dispatched(MessageSending::class)->map(fn (array $args) => $args[0])->all());
}

function ownerRole(): Role
{
    $role = Role::query()->firstOrCreate(['code' => 'owner_admin'], ['name' => 'Owner Admin', 'is_system' => true]);
    $role->syncPermissions([PermissionRegistry::WILDCARD]);

    return $role;
}

function makeOwner(array $attributes = []): StaffUser
{
    $staff = StaffUser::factory()->create($attributes);
    $staff->roleAssignments()->create(['role_id' => ownerRole()->id]);

    return $staff;
}

beforeEach(function () {
    Event::fake([MessageSending::class]);
    $this->owner = makeOwner(['name' => 'Chủ shop', 'email' => 'owner@example.com']);
    $this->clerk = Role::query()->create(['code' => 'ban_hang', 'name' => 'Bán hàng']);
    $this->clerk->syncPermissions(['admin.access', 'orders.view']);
});

describe('nhân viên', function () {
    it('danh sách: tìm theo tên/email, lọc vai trò và trạng thái; cần quyền staff.manage', function () {
        StaffUser::factory()->create(['name' => 'Lan Bán Hàng', 'status' => 'locked'])->roleAssignments()->create(['role_id' => $this->clerk->id]);

        $this->actingAs($this->owner, 'staff')->get('/admin/staff?q=lan&status=locked&role='.$this->clerk->id.'&per_page=50')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Identity::Staff/Index')->where('pagination.total', 1)->where('staff.0.roles', ['Bán hàng'])->where('pagination.per_page', 50));
        $this->get('/admin/staff?per_page=101')->assertOk()->assertInertia(fn (Assert $page) => $page->where('pagination.per_page', 30));

        $this->actingAs(StaffUser::factory()->withPermissions(['admin.access'])->create(), 'staff')->get('/admin/staff')->assertForbidden();
    });

    it('L33: danh sách sắp theo tên / đăng nhập gần nhất ở server, giữ bộ lọc; khoá lạ về thứ tự mặc định', function () {
        StaffUser::factory()->create(['name' => 'An Kho', 'status' => 'active', 'last_login_at' => now()->subDays(3)]);
        StaffUser::factory()->create(['name' => 'Bình Kho', 'status' => 'active', 'last_login_at' => now()->subDay()]);
        $this->actingAs($this->owner, 'staff');
        $names = fn (string $query): array => array_column($this->get("/admin/staff{$query}")->assertOk()->viewData('page')['props']['staff'], 'name');

        expect($names('?q=kho&sort=name&direction=desc'))->toBe(['Bình Kho', 'An Kho'])
            ->and($names('?q=kho&sort=last_login_at&direction=asc'))->toBe(['An Kho', 'Bình Kho'])
            ->and($names('?q=kho&sort=email'))->toBe(['An Kho', 'Bình Kho']);
        $this->get('/admin/staff?sort=name&direction=desc&status=active')->assertInertia(fn (Assert $page) => $page
            ->where('sort', ['key' => 'name', 'direction' => 'desc'])->where('filters.status', 'active'));
    });

    it('mời: tạo ở trạng thái invited, gửi link 24 giờ; nhận lời mời → đặt mật khẩu, active, đăng nhập được', function () {
        $this->actingAs($this->owner, 'staff')->post('/admin/staff', [
            'name' => 'Minh Kho', 'email' => 'minh@example.com',
            'assignments' => [['role_id' => $this->clerk->id]],
        ])->assertRedirect()->assertSessionHas('success');

        $staff = StaffUser::query()->where('email', 'minh@example.com')->sole();
        expect($staff->status)->toBe('invited')
            ->and($staff->roleAssignments()->count())->toBe(1)
            ->and(AuditLog::query()->where('action', 'identity.staff.invited')->where('subject_id', $staff->id)->exists())->toBeTrue();

        $link = sentLinks()[0];
        expect($link)->toContain('/admin/loi-moi/');
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
        $token = basename((string) parse_url($link, PHP_URL_PATH));

        auth('staff')->logout();
        $this->post('/admin/login', ['email' => 'minh@example.com', 'password' => 'mat-khau-moi-123'])->assertSessionHasErrors('email');

        // Hết 24 giờ → link không còn hiệu lực.
        $this->travel(25)->hours();
        $this->post('/admin/loi-moi', ['token' => $token, 'email' => $query['email'], 'password' => 'mat-khau-moi-123', 'password_confirmation' => 'mat-khau-moi-123'])->assertSessionHasErrors('email');
        $this->travelBack();

        $this->get($link)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Identity::Auth/SetPassword')->where('email', 'minh@example.com'));
        $this->post('/admin/loi-moi', ['token' => $token, 'email' => $query['email'], 'password' => 'mat-khau-moi-123', 'password_confirmation' => 'mat-khau-moi-123'])
            ->assertRedirect(route('admin.login'));
        expect($staff->refresh()->status)->toBe('active');

        // Link chỉ dùng một lần.
        $this->post('/admin/loi-moi', ['token' => $token, 'email' => $query['email'], 'password' => 'mat-khau-khac-456', 'password_confirmation' => 'mat-khau-khac-456'])->assertSessionHasErrors('email');
        $this->post('/admin/login', ['email' => 'minh@example.com', 'password' => 'mat-khau-moi-123'])->assertRedirect(route('admin.dashboard'));
    });

    it('gán nhiều vai trò cho một nhân viên (trùng thì gộp); vai trò không tồn tại bị từ chối', function () {
        $other = Role::query()->create(['code' => 'kho', 'name' => 'Kho']);

        $this->actingAs($this->owner, 'staff')
            ->post('/admin/staff', ['name' => 'A', 'email' => 'a@example.com', 'assignments' => [['role_id' => 999_999]]])
            ->assertSessionHasErrors('assignments.0.role_id');
        $this->post('/admin/staff', ['name' => 'A', 'email' => 'a@example.com', 'assignments' => [['role_id' => $this->clerk->id], ['role_id' => $other->id], ['role_id' => $this->clerk->id]]])
            ->assertSessionHasNoErrors();

        expect(StaffUser::query()->where('email', 'a@example.com')->sole()->roleAssignments()->orderBy('role_id')->pluck('role_id')->all())->toBe([$this->clerk->id, $other->id]);
    });

    it('khoá: bị đăng xuất, không đăng nhập, không nhận link đặt lại; mở khoá được; có audit', function () {
        $staff = StaffUser::factory()->withPermissions(['admin.access'])->create(['password' => 'mat-khau-cu-12345', 'last_login_at' => now()]);

        $this->actingAs($this->owner, 'staff')->post("/admin/staff/{$staff->id}/lock")->assertSessionHas('success');
        expect($staff->refresh()->status)->toBe('locked');

        $this->actingAs($staff, 'staff')->get('/admin')->assertRedirect(route('admin.login'));
        $this->post('/admin/login', ['email' => $staff->email, 'password' => 'mat-khau-cu-12345'])->assertSessionHasErrors('email');
        $this->post('/admin/quen-mat-khau', ['email' => $staff->email])->assertSessionHas('success');
        expect(sentLinks())->toBe([]);

        $this->actingAs($this->owner, 'staff')->post("/admin/staff/{$staff->id}/unlock");
        expect($staff->refresh()->status)->toBe('active')
            ->and(AuditLog::query()->whereIn('action', ['identity.staff.locked', 'identity.staff.unlocked'])->count())->toBe(2);
    });

    it('không tự khoá, không tự đổi vai trò; vẫn tự đổi tên được', function () {
        $this->actingAs($this->owner, 'staff')->post("/admin/staff/{$this->owner->id}/lock")->assertSessionHasErrors('business');
        $this->put("/admin/staff/{$this->owner->id}", ['name' => 'Chủ', 'assignments' => [['role_id' => $this->clerk->id]]])->assertSessionHasErrors('business');
        $this->put("/admin/staff/{$this->owner->id}", ['name' => 'Chủ cửa hàng', 'assignments' => [['role_id' => ownerRole()->id]]])->assertSessionHasNoErrors();

        expect($this->owner->refresh()->status)->toBe('active')->and($this->owner->name)->toBe('Chủ cửa hàng');
    });

    it('chỉ thao tác nhân viên có quyền nằm trong quyền của mình: quản lý không khoá, mở khoá, hạ quyền Owner hay người có quyền mình không có', function () {
        $manager = StaffUser::factory()->withPermissions(['admin.access', 'staff.manage', 'orders.view'])->create();
        $secondOwner = makeOwner(); // còn Owner khác: luật "Owner cuối" không chặn, chỉ luật thứ bậc
        $warehouse = StaffUser::factory()->withPermissions(['admin.access', 'inventory.manage'])->create(['last_login_at' => now()]);
        $clerk = StaffUser::factory()->create();
        $clerk->roleAssignments()->create(['role_id' => $this->clerk->id]);
        $outranks = ['business' => 'Nhân viên này có quyền mà bạn không có — chỉ người có đủ các quyền đó mới thao tác được.'];

        $this->actingAs($manager, 'staff')->post("/admin/staff/{$secondOwner->id}/lock")->assertSessionHasErrors($outranks);
        $this->put("/admin/staff/{$secondOwner->id}", ['name' => 'Chủ 2', 'assignments' => [['role_id' => $this->clerk->id]]])->assertSessionHasErrors($outranks);
        $this->post("/admin/staff/{$warehouse->id}/lock")->assertSessionHasErrors($outranks);
        $warehouse->forceFill(['status' => 'locked'])->save();
        $this->post("/admin/staff/{$warehouse->id}/unlock")->assertSessionHasErrors($outranks);
        expect($secondOwner->refresh()->status)->toBe('active')->and(ownerRole()->id)->toBeIn($secondOwner->roleAssignments()->pluck('role_id')->all())
            ->and($warehouse->refresh()->status)->toBe('locked');

        // Nhân viên có quyền nằm trong quyền của mình → thao tác được; Owner thao tác được mọi người.
        $this->post("/admin/staff/{$clerk->id}/lock")->assertSessionHasNoErrors();
        $this->actingAs($this->owner, 'staff')->post("/admin/staff/{$warehouse->id}/unlock")->assertSessionHasNoErrors();
        $this->post("/admin/staff/{$secondOwner->id}/lock")->assertSessionHasNoErrors();
        expect($clerk->refresh()->status)->toBe('locked')->and($warehouse->refresh()->status)->toBe('active')->and($secondOwner->refresh()->status)->toBe('locked');
    });

    it('không cấp vai trò có quyền mình không có (vai trò `*` chỉ Owner cấp được)', function () {
        $manager = StaffUser::factory()->withPermissions(['admin.access', 'staff.manage'])->create();

        $this->actingAs($manager, 'staff')->post('/admin/staff', ['name' => 'X', 'email' => 'x@example.com', 'assignments' => [['role_id' => ownerRole()->id]]])
            ->assertSessionHasErrors(['business' => 'Không thể cấp quyền mà bạn không có.']);
        $this->post('/admin/staff', ['name' => 'X', 'email' => 'x@example.com', 'assignments' => [['role_id' => $this->clerk->id]]])
            ->assertSessionHasErrors('business'); // thiếu orders.view
        expect(StaffUser::query()->where('email', 'x@example.com')->exists())->toBeFalse();
    });
});

describe('vai trò', function () {
    it('tạo vai trò với quyền plugin; sửa chỉ thêm được quyền mình có; không cấp `*`; có audit', function () {
        app(PermissionRegistry::class)->register('plugin.demo', 'Quyền của plugin');

        $this->actingAs($this->owner, 'staff')->get('/admin/staff/roles/create')
            ->assertInertia(fn (Assert $page) => $page->component('Identity::Roles/Form')->where('groups', fn (mixed $groups) => collect($groups)->contains('key', 'plugin')));
        $this->post('/admin/staff/roles', ['code' => 'kho', 'name' => 'Kho', 'permissions' => ['*']])->assertSessionHasErrors('permissions.0');
        $this->post('/admin/staff/roles', ['code' => 'kho', 'name' => 'Kho', 'permissions' => ['admin.access', 'plugin.demo']])->assertSessionHasNoErrors();
        $role = Role::query()->where('code', 'kho')->sole();

        $manager = StaffUser::factory()->withPermissions(['admin.access', 'staff.manage'])->create();
        $this->actingAs($manager, 'staff')->put("/admin/staff/roles/{$role->id}", ['name' => 'Kho', 'permissions' => ['admin.access', 'plugin.demo', 'orders.view']])
            ->assertSessionHasErrors('business');
        $this->put("/admin/staff/roles/{$role->id}", ['name' => 'Kho tổng', 'permissions' => ['admin.access', 'plugin.demo']])->assertSessionHasNoErrors();

        expect($role->refresh()->name)->toBe('Kho tổng')
            ->and(AuditLog::query()->whereIn('action', ['identity.role.created', 'identity.role.updated'])->count())->toBe(2);
    });

    it('vai trò hệ thống không sửa/xoá được; vai trò đang gán không xoá được', function () {
        $system = ownerRole();
        StaffUser::factory()->create()->roleAssignments()->create(['role_id' => $this->clerk->id]);
        $unused = Role::query()->create(['code' => 'tam', 'name' => 'Tạm']);

        $this->actingAs($this->owner, 'staff')->put("/admin/staff/roles/{$system->id}", ['name' => 'X', 'permissions' => []])->assertSessionHasErrors('business');
        $this->delete("/admin/staff/roles/{$system->id}")->assertSessionHasErrors('business');
        $this->delete("/admin/staff/roles/{$this->clerk->id}")->assertSessionHasErrors(['business' => 'Vai trò đang được gán cho nhân viên, không xoá được.']);
        $this->delete("/admin/staff/roles/{$unused->id}")->assertRedirect(route('admin.staff.roles.index'));

        expect(Role::query()->whereKey($unused->id)->exists())->toBeFalse()
            ->and($system->refresh()->permissions()->pluck('permission')->all())->toBe(['*']);
    });
});

describe('quên mật khẩu Admin', function () {
    it('gửi link một lần; không tiết lộ email; đặt lại xong đăng nhập bằng mật khẩu mới; có audit', function () {
        $this->post('/admin/quen-mat-khau', ['email' => 'khong-ton-tai@example.com'])->assertSessionHas('success', 'Nếu email thuộc một nhân viên đang hoạt động, link đặt lại mật khẩu đã được gửi.');
        expect(sentLinks())->toBe([]);

        $this->post('/admin/quen-mat-khau', ['email' => $this->owner->email])->assertSessionHas('success', 'Nếu email thuộc một nhân viên đang hoạt động, link đặt lại mật khẩu đã được gửi.');
        $link = sentLinks()[0];
        expect($link)->toContain('/admin/dat-lai-mat-khau/')->toStartWith(config('app.url'));
        $token = basename((string) parse_url($link, PHP_URL_PATH));

        $this->post('/admin/dat-lai-mat-khau', ['token' => $token, 'email' => $this->owner->email, 'password' => 'ngan', 'password_confirmation' => 'ngan'])->assertSessionHasErrors('password');
        $this->post('/admin/dat-lai-mat-khau', ['token' => 'sai', 'email' => $this->owner->email, 'password' => 'mat-khau-moi-123', 'password_confirmation' => 'mat-khau-moi-123'])->assertSessionHasErrors('email');
        $this->post('/admin/dat-lai-mat-khau', ['token' => $token, 'email' => $this->owner->email, 'password' => 'mat-khau-moi-123', 'password_confirmation' => 'mat-khau-moi-123'])
            ->assertRedirect(route('admin.login'));

        $this->post('/admin/login', ['email' => $this->owner->email, 'password' => 'mat-khau-moi-123'])->assertRedirect(route('admin.dashboard'));
        expect(AuditLog::query()->whereIn('action', ['identity.staff.password_reset_requested', 'identity.staff.password_reset'])->count())->toBe(2);
    });

    it('link hết hạn sau 60 phút', function () {
        $this->post('/admin/quen-mat-khau', ['email' => $this->owner->email]);
        $token = basename((string) parse_url(sentLinks()[0], PHP_URL_PATH));

        $this->travel(61)->minutes();
        $this->post('/admin/dat-lai-mat-khau', ['token' => $token, 'email' => $this->owner->email, 'password' => 'mat-khau-moi-123', 'password_confirmation' => 'mat-khau-moi-123'])
            ->assertSessionHasErrors(['email' => 'Link không hợp lệ hoặc đã hết hạn. Vui lòng yêu cầu link mới.']);
    });

    it('giữ phản hồi chung và chỉ gửi một link khi yêu cầu lại trong thời gian chờ', function () {
        $this->freezeTime();
        $locked = StaffUser::factory()->create(['status' => StaffUser::STATUS_LOCKED]);
        $invited = StaffUser::factory()->create(['status' => StaffUser::STATUS_INVITED]);

        foreach ([$this->owner, $this->owner, $locked, $invited] as $staff) {
            $this->post('/admin/quen-mat-khau', ['email' => $staff->email])
                ->assertSessionHas('success', __('identity::staff.reset_link_sent'));
        }

        expect(sentLinks())->toHaveCount(1);
        $this->assertDatabaseCount('staff_password_reset_tokens', 1);
        expect(AuditLog::query()->where('action', 'identity.staff.password_reset_requested')->count())->toBe(1);
    });

    it('giới hạn theo email + IP (chung một thông báo cho email có và không có)', function () {
        foreach (range(1, 3) as $attempt) {
            $this->post('/admin/quen-mat-khau', ['email' => 'ai-do@example.com'])->assertSessionHasNoErrors();
        }

        $this->post('/admin/quen-mat-khau', ['email' => 'ai-do@example.com'])->assertSessionHasErrors('email');
        $this->post('/admin/quen-mat-khau', ['email' => $this->owner->email])->assertSessionHasNoErrors();
    });
});

it('lên lịch dọn token hết hạn theo từng broker Admin và giữ token còn hạn', function (string $broker, string $table, int $expiredMinutes) {
    $this->freezeTime();
    $oldStaff = StaffUser::factory()->create();
    Password::broker($broker)->createToken($oldStaff);
    Password::broker($broker)->createToken($this->owner);
    DB::table($table)->where('email', $oldStaff->email)->update(['created_at' => now()->subMinutes($expiredMinutes)]);

    $scheduled = collect(app(Schedule::class)->events())->first(fn (mixed $event): bool => str_ends_with((string) $event->command, "auth:clear-resets '{$broker}'"));
    expect($scheduled)->not->toBeNull();
    $this->artisan('auth:clear-resets', ['name' => $broker])->assertSuccessful();

    $this->assertDatabaseMissing($table, ['email' => $oldStaff->email]);
    $this->assertDatabaseHas($table, ['email' => $this->owner->email]);
})->with([
    'đặt lại mật khẩu' => ['staff', 'staff_password_reset_tokens', 61],
    'lời mời' => ['staff_invites', 'staff_invite_tokens', 1441],
]);
