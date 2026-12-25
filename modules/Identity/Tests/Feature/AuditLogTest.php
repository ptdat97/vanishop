<?php

use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Contracts\Settings;

/*
| Admin → Nhật ký thao tác (L155): quyền riêng `audit.view`, lọc theo người, hành động, đối tượng và ngày của cửa hàng; che
| thông tin liên hệ của khách; mã và link đối tượng theo quyền.
*/

beforeEach(function () {
    $this->viewer = StaffUser::factory()->withPermissions(['admin.access', 'audit.view'])->create(['name' => 'Chủ cửa hàng']);
    $this->actingAs($this->viewer, 'staff');
    $this->log = fn (array $attributes = []): AuditLog => AuditLog::query()->create([
        'actor_type' => 'staff', 'actor_id' => $this->viewer->id, 'action' => 'settings.updated', 'created_at' => now(), ...$attributes,
    ]);
    $this->ids = fn (string $query = ''): array => array_column($this->get("/admin/audit{$query}")->assertOk()->inertiaProps('logs'), 'id');
});

it('chỉ người có quyền audit.view mở được; không có route ghi', function () {
    $this->get('/admin/audit')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Identity::Audit/Index'));
    $this->post('/admin/audit')->assertStatus(405);
    $this->delete('/admin/audit')->assertStatus(405);

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'staff.manage'])->create(), 'staff')->get('/admin/audit')->assertForbidden();
});

it('mặc định hiện thao tác của nhân viên, mới nhất trước; lọc theo người, hệ thống và tất cả', function () {
    $other = StaffUser::factory()->create(['name' => 'Lan']);
    $mine = ($this->log)()->id;
    $lan = ($this->log)(['actor_id' => $other->id])->id;
    $system = ($this->log)(['actor_type' => 'system', 'actor_id' => null])->id;

    expect(($this->ids)())->toBe([$lan, $mine])
        ->and(($this->ids)("?actor={$other->id}"))->toBe([$lan])
        ->and(($this->ids)('?actor=system'))->toBe([$system])
        ->and(($this->ids)('?actor=all'))->toBe([$system, $lan, $mine])
        ->and(($this->ids)('?actor=la-lung'))->toBe([$lan, $mine]);
    $this->get('/admin/audit?actor=all')->assertInertia(fn (Assert $page) => $page
        ->where('logs.0.actor', 'Hệ thống')->where('logs.1.actor', 'Lan')->where('logs.0.action', 'Sửa cài đặt')->where('pagination.total', 3));
});

it('lọc theo hành động và theo ngày của cửa hàng, không phải ngày UTC', function () {
    app(Settings::class)->set('core', 'locale.timezone', 'Asia/Ho_Chi_Minh');
    // 23:30 ngày 01 và 00:30 ngày 02 giờ Việt Nam; cả hai cùng là ngày 01 theo UTC.
    $first = ($this->log)(['action' => 'identity.staff.login', 'created_at' => Carbon::parse('2026-12-01 16:30:00', 'UTC')])->id;
    $second = ($this->log)(['created_at' => Carbon::parse('2026-12-01 17:30:00', 'UTC')])->id;

    expect(($this->ids)('?from=2026-12-01&to=2026-12-01'))->toBe([$first])
        ->and(($this->ids)('?from=2026-12-02&to=2026-12-02'))->toBe([$second])
        ->and(($this->ids)('?to=2026-12-02&from=2026-13-45'))->toBe([$second, $first])
        ->and(($this->ids)('?action=identity.staff.login'))->toBe([$first]);
});

it('tìm theo mã đối tượng; link chỉ hiện khi có quyền xem và bản ghi còn', function () {
    $brand = Brand::query()->create(['code' => 'VANI-X', 'name' => 'Vani X', 'slug' => 'vani-x']);
    $found = ($this->log)(['action' => 'catalog.brand.updated', 'subject_type' => 'brand', 'subject_id' => (string) $brand->id])->id;
    ($this->log)(['action' => 'catalog.category.updated', 'subject_type' => 'category', 'subject_id' => '999']);
    $setting = ($this->log)(['subject_type' => 'setting', 'subject_id' => 'core.locale.timezone'])->id;

    expect(($this->ids)('?subject=VANI-X'))->toBe([$found])
        ->and(($this->ids)('?subject=VANI-X&subject_type=product'))->toBe([])
        ->and(($this->ids)('?subject_type=brand'))->toBe([$found])
        ->and(($this->ids)('?subject=core.locale.timezone'))->toBe([$setting]);

    $subject = fn (): array => $this->get('/admin/audit?subject=VANI-X')->inertiaProps('logs.0.subject');
    expect($subject())->toBe(['type' => 'Thương hiệu', 'code' => 'VANI-X', 'url' => null]);

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'audit.view', 'catalog.manage'])->create(), 'staff');
    expect($subject()['url'])->toBe(route('admin.catalog.brands.edit', $brand->id));

    $brand->delete();
    expect($this->get('/admin/audit?subject_type=brand')->inertiaProps('logs.0.subject'))->toBe(['type' => 'Thương hiệu', 'code' => "#{$brand->id}", 'url' => null]);
});

it('che số điện thoại, email, địa chỉ, tên và số tài khoản của khách, kể cả trong ghi chú; giữ số tiền, ngày và mã', function () {
    app(AuditLogger::class)->record('plugin.action', 'order', 5, [
        'phone' => '0912345678',
        'values' => ['email' => 'lan@example.com', 'recipient_name' => 'Nguyễn Thị Lan', 'address' => ['street_line' => '12 Lý Thường Kiệt'], 'account_number' => '19001234567'],
        'filters' => ['q' => 'Nguyễn Thị Lan', 'from' => '2026-12-01'],
        'note' => 'Gọi 0912 345 678 hoặc lan@example.com, đơn VN100200300400, thu 1250000',
        'amount' => 912345678,
        'contacts' => true,
        'lines' => [['sku' => 'AO-DEN-S', 'quantity' => 2]],
    ]);

    $response = $this->get('/admin/audit?actor=all&action=plugin.action')->assertOk();
    $changes = collect($response->inertiaProps('logs.0.changes'))->pluck('value', 'label');
    expect(json_encode($response->inertiaProps('logs'), JSON_UNESCAPED_UNICODE))
        ->not->toContain('0912345678', '0912 345 678', 'lan@example.com', 'Nguyễn Thị Lan', 'Lý Thường Kiệt', '19001234567')
        ->and($changes['Ghi chú'])->toContain('l***@example.com', 'VN100200300400', 'thu 1250000')
        ->and($changes['Số tiền'])->toBe('912345678')
        ->and($changes['Bộ lọc › Từ'])->toBe('2026-12-01')
        ->and($changes['Có thông tin liên hệ'])->toBe('Có')
        ->and($changes['Dòng › 1 › SKU'])->toBe('AO-DEN-S');
});

it('nhật ký do service ghi hiện đủ người làm và nội dung thay đổi', function () {
    StaffUser::factory()->withPermissions(['*'])->create();
    $staff = StaffUser::factory()->create();
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'staff.manage', 'audit.view'])->create(['name' => 'Quản lý']), 'staff');
    $this->post(route('admin.staff.lock', $staff))->assertSessionHas('success');

    $this->get('/admin/audit?action=identity.staff.locked')->assertInertia(fn (Assert $page) => $page
        ->where('logs.0.actor', 'Quản lý')->where('logs.0.action', 'Khoá nhân viên')
        ->where('logs.0.subject', ['type' => 'Nhân viên', 'code' => $staff->name, 'url' => route('admin.staff.edit', $staff)]));
});
