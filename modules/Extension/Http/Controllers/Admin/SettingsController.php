<?php

declare(strict_types=1);

namespace Modules\Extension\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Extension\Application\Settings\SettingsAdmin;
use Modules\Extension\Contracts\SettingActions;
use Modules\Extension\Contracts\SettingPermissions;
use Modules\Shared\Contracts\Data\SettingGroup;

/**
 * Admin → Cài đặt: "Cài đặt hệ thống" (namespace `core`, chia nhóm nhỏ theo SettingGroup — mỗi nhóm một trang).
 * Cấu hình plugin nằm ở trang riêng của plugin (`admin.plugins.settings`), không lặp lại ở đây.
 */
final class SettingsController
{
    public function __construct(
        private readonly SettingsAdmin $admin,
        private readonly SettingActions $actions,
    ) {}

    public function index(): Response
    {
        abort_unless($this->admin->canOpenAny(), 403);

        return Inertia::render('Extension::Settings/Index', [
            'system' => $this->withPages(array_map(fn (array $group): array => [
                ...$this->groupLink($group['group']),
                'description' => __("extension::texts.setting_groups.{$group['group']->value}.description"),
                'labels' => $group['labels'],
                'count' => $group['count'],
                'customized' => $group['customized'],
            ], $this->manageableGroups())),
        ]);
    }

    /** Một nhóm của Cài đặt hệ thống. */
    public function system(string $group): Response
    {
        $current = $this->authorizedGroup($group);
        $fields = $this->admin->form('core', $current);
        abort_if($fields === [], 404);

        return Inertia::render('Extension::Settings/Show', [
            'baseUrl' => route('admin.settings.index'),
            'action' => route('admin.settings.update'),
            'namespace' => 'core',
            'title' => __("extension::texts.setting_groups.{$current->value}.title"),
            'fields' => $fields,
            'actions' => $this->actions->for($current),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'namespace' => ['required', 'string', 'max:64'],
            'values' => ['required', 'array'],
        ]);
        $this->admin->authorizeSave($data['namespace'], $data['values']);
        $this->admin->save($data['namespace'], $data['values']);

        return back()->with('success', __('extension::texts.settings_controller.settings_saved'));
    }

    public function revokeStorefrontKey(string $id): RedirectResponse
    {
        Gate::authorize(SettingPermissions::ALL);
        $this->admin->revokeStorefrontKey($id);

        return back()->with('success', __('extension::texts.settings_controller.settings_saved'));
    }

    private function authorizedGroup(string $group): SettingGroup
    {
        $current = SettingGroup::tryFrom($group) ?? abort(404);
        abort_unless($this->admin->canManage('core', $current), 403);

        return $current;
    }

    /**
     * Nhóm Cài đặt hệ thống người dùng sửa được.
     *
     * @return list<array{group: SettingGroup, labels: list<string>, count: int, customized: int}>
     */
    private function manageableGroups(): array
    {
        return array_values(array_filter($this->admin->systemGroups(), fn (array $group): bool => $this->admin->canManage('core', $group['group'])));
    }

    /**
     * Trang riêng trong Cài đặt, không phải nhóm cấu hình khoá–giá trị: thị trường và tỷ giá (MarketController), bộ nhớ
     * đệm (CacheController). Đứng trước nhóm "Khác".
     *
     * @param  list<array<string, mixed>>  $groups
     * @return list<array<string, mixed>>
     */
    private function withPages(array $groups): array
    {
        $pages = [];
        if ($this->admin->canManageMarkets()) {
            $pages[] = $this->pageLink('markets', route('admin.settings.markets'), ['countries', 'rate']);
        }
        if ($this->admin->canManageCache()) {
            $pages[] = $this->pageLink('cache', route('admin.settings.cache.index'), Gate::allows(SettingPermissions::ALL) ? ['page', 'parts', 'all'] : ['page', 'parts']);
        }
        $other = array_search('system:'.SettingGroup::Other->value, array_column($groups, 'code'), true);
        array_splice($groups, $other === false ? count($groups) : $other, 0, $pages);

        return $groups;
    }

    /**
     * @param  list<string>  $labels  khoá chữ trong `extension::texts.<code>`, dùng cho ô tìm
     * @return array<string, mixed>
     */
    private function pageLink(string $code, string $url, array $labels): array
    {
        return [
            'code' => $code, 'icon' => $code, 'title' => __("extension::texts.{$code}.title"), 'url' => $url,
            'description' => __("extension::texts.{$code}.description"),
            'labels' => array_map(static fn (string $label): string => __("extension::texts.{$code}.{$label}"), $labels),
            'count' => 0, 'customized' => 0,
        ];
    }

    /**
     * @return array{code: string, icon: string, title: string, url: string}
     */
    private function groupLink(SettingGroup $group): array
    {
        return [
            'code' => "system:{$group->value}",
            'icon' => $group->value,
            'title' => __("extension::texts.setting_groups.{$group->value}.title"),
            'url' => route('admin.settings.system', $group->value),
        ];
    }
}
