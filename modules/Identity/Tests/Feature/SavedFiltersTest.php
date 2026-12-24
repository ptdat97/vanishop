<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Identity\Application\SavedFilters;
use Modules\Identity\Persistence\Models\StaffSavedFilter;
use Modules\Identity\Persistence\Models\StaffUser;

/*
| Bộ lọc danh sách Admin lưu theo nhân viên (L116): mỗi người chỉ thấy, thay và xoá bộ lọc của mình; lưu theo tên route của
| danh sách.
*/

beforeEach(function () {
    $this->staff = StaffUser::factory()->withPermissions(['admin.access', 'staff.manage'])->create();
    $this->actingAs($this->staff, 'staff');
    $this->payload = ['screen' => 'admin.staff.index', 'name' => 'Đang khoá', 'query' => 'status=locked'];
    $this->items = fn (string $url = '/admin/staff'): ?array => $this->get($url)->assertOk()->inertiaProps('savedFilters.items');
});

it('lưu bộ lọc và chỉ hiện ở đúng danh sách đó; trang có tham số trên đường dẫn thì không có', function () {
    $this->from('/admin/staff?status=locked')->post(route('admin.saved-filters.store'), $this->payload)
        ->assertRedirect('/admin/staff?status=locked')->assertSessionHas('success', 'Đã lưu bộ lọc "Đang khoá".');

    $id = StaffSavedFilter::query()->sole()->id;
    expect(($this->items)())->toBe([['id' => $id, 'name' => 'Đang khoá', 'query' => 'status=locked']])
        ->and(($this->items)('/admin/staff/roles'))->toBe([]);
    $this->get("/admin/staff/{$this->staff->id}/edit")->assertInertia(fn (Assert $page) => $page->where('savedFilters', null));
});

it('trùng tên thì thay nội dung; tên khác dấu là bộ lọc khác', function () {
    $url = route('admin.saved-filters.store');
    $this->post($url, [...$this->payload, 'name' => 'Đơn mới']);
    $this->post($url, [...$this->payload, 'name' => 'Đơn mời', 'query' => 'q=b']);
    $this->post($url, [...$this->payload, 'name' => 'Đơn mới', 'query' => 'q=a'])->assertSessionHas('success', 'Đã thay bộ lọc "Đơn mới".');

    expect(collect(($this->items)())->pluck('query', 'name')->all())->toBe(['Đơn mới' => 'q=a', 'Đơn mời' => 'q=b']);
});

it('không thấy và không xoá được bộ lọc của người khác', function () {
    $other = StaffUser::factory()->withPermissions(['admin.access'])->create();
    app(SavedFilters::class)->save($other->id, 'admin.staff.index', 'Của người khác', 'q=x');
    $filter = StaffSavedFilter::query()->sole();

    expect(($this->items)())->toBe([]);
    $this->delete(route('admin.saved-filters.destroy', $filter->id));
    expect($filter->fresh())->not->toBeNull();

    $this->actingAs($other, 'staff')->delete(route('admin.saved-filters.destroy', $filter->id))->assertSessionHas('success');
    expect($filter->fresh())->toBeNull();
});

it('từ chối danh sách không có thật, thiếu tên, query hỏng và quá số bộ lọc', function () {
    $url = route('admin.saved-filters.store');
    foreach (['admin.khong-co', 'storefront.home'] as $screen) {
        $this->post($url, [...$this->payload, 'screen' => $screen])->assertSessionHasErrors('screen');
    }
    $this->post($url, [...$this->payload, 'name' => ' ', 'query' => 'a=1#b'])->assertSessionHasErrors(['name', 'query']);

    foreach (range(1, SavedFilters::MAX_PER_SCREEN) as $number) {
        app(SavedFilters::class)->save($this->staff->id, 'admin.staff.index', "Lọc {$number}", 'q=1');
    }
    $this->post($url, $this->payload)->assertSessionHasErrors('business');
    $this->post($url, [...$this->payload, 'name' => 'Lọc 1', 'query' => 'q=2'])->assertSessionHasNoErrors();
    expect(StaffSavedFilter::query()->count())->toBe(SavedFilters::MAX_PER_SCREEN);
});

it('chưa đăng nhập hoặc không có quyền vào Admin thì không lưu được', function () {
    $this->actingAs(StaffUser::factory()->create(), 'staff')->post(route('admin.saved-filters.store'), $this->payload)->assertForbidden();
    auth('staff')->logout();
    $this->post(route('admin.saved-filters.store'), $this->payload)->assertRedirect(route('admin.login'));
    expect(StaffSavedFilter::query()->count())->toBe(0);
});
