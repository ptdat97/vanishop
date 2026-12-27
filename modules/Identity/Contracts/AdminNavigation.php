<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

use Closure;

/**
 * Service contract: menu Admin (mục + nhóm), lọc theo quyền nhân viên và plugin đang bật. Contract ở Identity (vòng 0, đứng trước
 * Extension) để mọi module đăng ký menu mà không phụ thuộc tầng Application của Extension; Extension cài đặt
 * (`AdminMenuRegistry`).
 */
interface AdminNavigation
{
    public const string FALLBACK_GROUP = 'extensions';

    /**
     * @param  (Closure(): bool)|null  $when  điều kiện hiển thị thêm (vd. chỉ hiện "Báo cáo" khi có báo cáo xem được)
     */
    public function add(string $key, string $label, string $route, ?string $permission = null, int $order = 100, ?string $pluginId = null, ?Closure $when = null, ?string $group = null): void;

    /**
     * Nhóm menu (accordion). `order` xếp nhóm xen kẽ với mục không nhóm cùng thang thứ tự; `order` của mục trong nhóm
     * chỉ xếp trong nhóm đó.
     */
    public function group(string $key, string $label, int $order): void;

    /**
     * Trang con của mục menu `$menuKey`: layout Admin vẽ thanh tab ở đầu trang `$route` (trang danh sách) khi mục có từ 2 tab
     * xem được (lọc theo quyền và plugin đang bật như menu). `$routes`: mẫu tên route (`Str::is`) thuộc tab — trang
     * tạo/sửa/chi tiết sáng đúng mục sidebar nhưng không có thanh tab (quay lại bằng mũi tên ở PageHeader); bỏ trống thì suy
     * từ `$route` (`x.index` → `x.*`). Nhiều tab cùng khớp thì mẫu dài nhất thắng.
     *
     * @param  list<string>  $routes
     */
    public function tab(string $menuKey, string $key, string $label, string $route, ?string $permission = null, int $order = 100, ?string $pluginId = null, array $routes = []): void;

    /**
     * Mục menu chứa trang đang mở và các tab xem được của mục đó. `tabs` rỗng khi route không thuộc tab nào hoặc không
     * phải route chính của tab (trang chi tiết/tạo/sửa); `menu` vẫn có để sáng mục sidebar.
     *
     * @return array{menu: string|null, tabs: list<array{key: string, label: string, url: string, current: bool}>}
     */
    public function tabsFor(?string $routeName): array;

    /**
     * Các nhóm có ít nhất một mục trong `$visibleItems` (kết quả `visibleItems()` của request — truyền lại để không tính
     * menu hai lần, 0.5.149), theo thứ tự.
     *
     * @param  list<array{key: string, label: string, url: string, group: string|null}>  $visibleItems
     * @return list<array{key: string, label: string, order: int}>
     */
    public function visibleGroups(array $visibleItems): array;

    /**
     * Màn hình Admin do một plugin thêm vào menu (Admin → Plugin → chi tiết), lọc theo quyền như menu.
     *
     * @return list<array{label: string, url: string}>
     */
    public function forPlugin(string $pluginId): array;

    /**
     * @return list<array{key: string, label: string, url: string, group: string|null}>
     */
    public function visibleItems(): array;

    /**
     * Mọi tab trang con nhân viên xem được (lọc như `tabsFor`), kèm nhãn mục menu chứa tab — cho bảng lệnh Ctrl+K tìm tới
     * trang con ("Danh mục", "Phiếu nhập"…) không có trên sidebar.
     *
     * @return list<array{key: string, label: string, url: string, menu: string|null}>
     */
    public function visibleTabs(): array;
}
