<?php

declare(strict_types=1);

namespace Modules\Extension\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Extension\Application\Operations\CacheMaintenance;
use Modules\Extension\Contracts\SettingPermissions;

/**
 * Admin → Hệ thống → Tác vụ vận hành → Bộ nhớ đệm. Xem: `system.monitor`; làm mới từng phần: `system.cache.clear`; xoá toàn bộ
 * (nút này cũng có ở trang Cài đặt): `settings.manage`.
 */
final class CacheController
{
    public const string CLEAR_PERMISSION = 'system.cache.clear';

    public function index(CacheMaintenance $cache): Response
    {
        Gate::authorize('system.monitor');

        return Inertia::render('Extension::Operations/Cache', [
            'baseUrl' => route('admin.operations.cache.index'),
            'clearAllUrl' => Gate::allows(SettingPermissions::ALL) ? route('admin.settings.cache.clear') : null,
            'clearAllBlocked' => $cache->clearAllBlocked(),
            'canClear' => Gate::allows(self::CLEAR_PERMISSION),
            'labels' => __('extension::labels'),
            'status' => $cache->status(),
            'groups' => $cache->rows(),
        ]);
    }

    public function clear(Request $request, CacheMaintenance $cache): RedirectResponse
    {
        Gate::authorize(self::CLEAR_PERMISSION);
        $data = $request->validate([
            'keys' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'keys.*' => ['required', 'string', 'max:64', 'distinct'],
        ]);
        $result = $cache->clear($data['keys']);

        return $result['failed'] === []
            ? back()->with('success', __('extension::messages.cache_groups_cleared', ['groups' => implode(', ', $result['cleared'])]))
            : back()->with('error', __('extension::messages.cache_groups_failed', ['groups' => implode(', ', $result['failed'])]));
    }

    public function clearPage(Request $request, CacheMaintenance $cache): RedirectResponse
    {
        Gate::authorize(self::CLEAR_PERMISSION);
        $data = $request->validate(['url' => ['required', 'string', 'max:2048']]);

        return back()->with('success', __('extension::messages.cache_page_cleared', ['path' => $cache->clearPage($data['url'])]));
    }

    public function applyPending(CacheMaintenance $cache): RedirectResponse
    {
        Gate::authorize(self::CLEAR_PERMISSION);

        return back()->with('success', __('extension::messages.cache_pending_applied', ['count' => $cache->applyPending()]));
    }

    public function clearAll(CacheMaintenance $cache): RedirectResponse
    {
        Gate::authorize(SettingPermissions::ALL);
        $cache->clearAll();

        return back()->with('success', __('extension::messages.cache_cleared'));
    }
}
