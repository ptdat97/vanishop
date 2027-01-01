<?php

declare(strict_types=1);

namespace Modules\Extension\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Extension\Application\Settings\CacheMaintenance;
use Modules\Extension\Contracts\SettingPermissions;

/**
 * Admin → Cài đặt → Bộ nhớ đệm. Xem và làm mới từng phần: `settings.cache` (hoặc `settings.manage`); xoá toàn bộ chỉ `settings.manage`.
 */
final class CacheController
{
    public function index(CacheMaintenance $cache): Response
    {
        abort_unless(Gate::any([SettingPermissions::ALL, SettingPermissions::CACHE]), 403);

        return Inertia::render('Extension::Settings/Cache', [
            'backUrl' => route('admin.settings.index'),
            'baseUrl' => route('admin.settings.cache.index'),
            'clearAllUrl' => Gate::allows(SettingPermissions::ALL) ? route('admin.settings.cache.clear') : null,
            'clearAllBlocked' => $cache->clearAllBlocked(),
            'labels' => __('extension::labels'),
            'status' => $cache->status(),
            'groups' => $cache->rows(),
        ]);
    }

    public function clearParts(Request $request, CacheMaintenance $cache): RedirectResponse
    {
        abort_unless(Gate::any([SettingPermissions::ALL, SettingPermissions::CACHE]), 403);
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
        abort_unless(Gate::any([SettingPermissions::ALL, SettingPermissions::CACHE]), 403);
        $data = $request->validate(['url' => ['required', 'string', 'max:2048']]);

        return back()->with('success', __('extension::messages.cache_page_cleared', ['path' => $cache->clearPage($data['url'])]));
    }

    public function applyPending(CacheMaintenance $cache): RedirectResponse
    {
        abort_unless(Gate::any([SettingPermissions::ALL, SettingPermissions::CACHE]), 403);

        return back()->with('success', __('extension::messages.cache_pending_applied', ['count' => $cache->applyPending()]));
    }

    public function clearAll(CacheMaintenance $cache): RedirectResponse
    {
        Gate::authorize(SettingPermissions::ALL);
        $cache->clearAll();

        return back()->with('success', __('extension::messages.cache_cleared'));
    }
}
