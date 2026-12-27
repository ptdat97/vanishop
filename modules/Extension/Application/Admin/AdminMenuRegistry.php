<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Admin;

use Closure;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Identity\Contracts\AdminNavigation;

/**
 * Registry menu Admin (singleton, đăng ký lúc boot). Mục hiển thị được tính theo từng request:
 * quyền của nhân viên và trạng thái bật của plugin trong phạm vi hiện tại.
 *
 * Mục có thể thuộc một nhóm (accordion trên sidebar, Core 0.3.38). Mục không nhóm hiện ở cấp trên cùng. Mục khai
 * báo nhóm chưa đăng ký rơi vào nhóm `extensions` ("Mở rộng").
 */
final class AdminMenuRegistry implements AdminNavigation
{
    /** @var array<string, array{key: string, label: string, route: string, permission: string|null, order: int, plugin: string|null, group: string|null, when: (Closure(): bool)|null}> */
    private array $items = [];

    /** @var array<string, array{menu: string, key: string, label: string, route: string, permission: string|null, order: int, plugin: string|null, routes: list<string>}> */
    private array $tabs = [];

    /** @var array<string, array{key: string, label: string, order: int}> */
    private array $groups = [self::FALLBACK_GROUP => ['key' => self::FALLBACK_GROUP, 'label' => 'extension::texts.admin_menu_registry.extensions', 'order' => 900]];

    /**
     * @param  Closure(): PluginActivation  $activation
     */
    public function __construct(private readonly Closure $activation) {}

    /**
     * @param  (Closure(): bool)|null  $when  điều kiện hiển thị thêm (vd. chỉ hiện "Báo cáo" khi có báo cáo xem được)
     */
    public function add(string $key, string $label, string $route, ?string $permission = null, int $order = 100, ?string $pluginId = null, ?Closure $when = null, ?string $group = null): void
    {
        $this->items[$key] = compact('key', 'label', 'route', 'permission', 'order', 'when', 'group') + ['plugin' => $pluginId];
    }

    /**
     * Nhóm menu (accordion). `order` xếp nhóm xen kẽ với mục không nhóm cùng thang thứ tự.
     */
    public function group(string $key, string $label, int $order): void
    {
        $this->groups[$key] = compact('key', 'label', 'order');
    }

    public function tab(string $menuKey, string $key, string $label, string $route, ?string $permission = null, int $order = 100, ?string $pluginId = null, array $routes = []): void
    {
        $routes = $routes !== [] ? $routes : (str_ends_with($route, '.index') ? [substr($route, 0, -6).'.*'] : [$route, $route.'.*']);
        $this->tabs[$menuKey.'.'.$key] = ['menu' => $menuKey, 'key' => $key, 'label' => $label, 'route' => $route, 'permission' => $permission,
            'order' => $order, 'plugin' => $pluginId, 'routes' => $routes];
    }

    public function tabsFor(?string $routeName): array
    {
        $current = null;
        $best = -1;
        foreach ($routeName === null ? [] : $this->tabs as $id => $tab) {
            foreach ($tab['routes'] as $pattern) {
                if (strlen($pattern) > $best && Str::is($pattern, $routeName)) {
                    [$current, $best] = [$id, strlen($pattern)];
                }
            }
        }
        if ($current === null) {
            return ['menu' => null, 'tabs' => []];
        }
        $menu = $this->tabs[$current]['menu'];
        if ($routeName !== $this->tabs[$current]['route']) {
            // Trang chi tiết/tạo/sửa thuộc tab: chỉ giữ mục sidebar, không vẽ thanh tab (quay lại bằng mũi tên ở PageHeader).
            return ['menu' => $menu, 'tabs' => []];
        }
        $tabs = array_filter($this->tabs, fn (array $tab, string $id): bool => $tab['menu'] === $menu && ($id === $current || $this->allowed($tab)), ARRAY_FILTER_USE_BOTH);
        uksort($tabs, fn (string $a, string $b): int => [$tabs[$a]['order'], $a] <=> [$tabs[$b]['order'], $b]);

        return ['menu' => $menu, 'tabs' => array_map(fn (array $tab, string $id): array => [
            'key' => $tab['key'],
            'label' => __($tab['label']),
            'url' => route($tab['route']),
            'current' => $id === $current,
        ], $tabs, array_keys($tabs))];
    }

    public function visibleGroups(array $visibleItems): array
    {
        $used = array_unique(array_filter(array_column($visibleItems, 'group')));
        $groups = array_values(array_filter($this->groups, fn (array $group): bool => in_array($group['key'], $used, true)));
        usort($groups, fn (array $a, array $b): int => [$a['order'], $a['key']] <=> [$b['order'], $b['key']]);

        return array_map(fn (array $group): array => [...$group, 'label' => __($group['label'])], $groups);
    }

    /**
     * Màn hình Admin do một plugin thêm vào menu (Admin → Plugin → chi tiết), lọc theo quyền như menu.
     *
     * @return list<array{label: string, url: string}>
     */
    public function forPlugin(string $pluginId): array
    {
        $items = array_filter($this->items, fn (array $item): bool => $item['plugin'] === $pluginId && Route::has($item['route'])
            && ($item['permission'] === null || Gate::allows($item['permission'])));

        return array_values(array_map(fn (array $item): array => ['label' => __($item['label']), 'url' => route($item['route'])], $items));
    }

    /**
     * @return list<array{key: string, label: string, url: string, group: string|null}>
     */
    public function visibleItems(): array
    {
        $items = array_filter($this->items, fn (array $item): bool => $this->allowed($item) && ($item['when'] === null || ($item['when'])()));

        $items = array_map(fn (array $item): array => [...$item, 'group' => $item['group'] === null || isset($this->groups[$item['group']]) ? $item['group'] : self::FALLBACK_GROUP], $items);
        // Mục trong nhóm đi liền nhau ở vị trí của nhóm: `order` của mục chỉ xếp trong nhóm, không kéo cả nhóm lên hay xuống.
        $position = fn (array $item): array => [$item['group'] === null ? $item['order'] : $this->groups[$item['group']]['order'], (string) $item['group'], $item['order'], $item['key']];
        usort($items, fn (array $a, array $b): int => $position($a) <=> $position($b));

        return array_map(fn (array $item): array => [
            'key' => $item['key'],
            'label' => __($item['label']),
            'url' => route($item['route']),
            'group' => $item['group'],
        ], $items);
    }

    public function visibleTabs(): array
    {
        $tabs = array_filter($this->tabs, fn (array $tab): bool => $this->allowed($tab));
        uasort($tabs, fn (array $a, array $b): int => [$a['menu'], $a['order'], $a['key']] <=> [$b['menu'], $b['order'], $b['key']]);

        return array_values(array_map(fn (array $tab): array => [
            'key' => $tab['key'],
            'label' => __($tab['label']),
            'url' => route($tab['route']),
            'menu' => isset($this->items[$tab['menu']]) ? __($this->items[$tab['menu']]['label']) : null,
        ], $tabs));
    }

    /**
     * Route có, nhân viên có quyền, plugin (nếu có) đang bật.
     *
     * @param  array{route: string, permission: string|null, plugin: string|null}  $entry
     */
    private function allowed(array $entry): bool
    {
        return Route::has($entry['route'])
            && ($entry['permission'] === null || Gate::allows($entry['permission']))
            && ($entry['plugin'] === null || ($this->activation)()->isActive($entry['plugin']));
    }
}
