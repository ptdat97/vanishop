<?php

use Illuminate\Support\Facades\Route;
use Modules\Extension\Http\Controllers\Admin\AdminActionController;
use Modules\Extension\Http\Controllers\Admin\AdminToolController;
use Modules\Extension\Http\Controllers\Admin\CacheController;
use Modules\Extension\Http\Controllers\Admin\FailedJobController;
use Modules\Extension\Http\Controllers\Admin\GuideController;
use Modules\Extension\Http\Controllers\Admin\MarketController;
use Modules\Extension\Http\Controllers\Admin\OperationTaskController;
use Modules\Extension\Http\Controllers\Admin\PluginController;
use Modules\Extension\Http\Controllers\Admin\ReportController;
use Modules\Extension\Http\Controllers\Admin\SearchController;
use Modules\Extension\Http\Controllers\Admin\SettingsController;

Route::get('plugins', [PluginController::class, 'index'])->name('plugins.index');
Route::post('plugins/bulk', [PluginController::class, 'bulk'])->name('plugins.bulk');
// Admin → Plugin (plugin-system §5b). Id plugin dạng vendor.name.
Route::prefix('plugins/{plugin}')->where(['plugin' => '[a-z0-9-]+\\.[a-z0-9-]+'])->name('plugins.')->group(function (): void {
    Route::get('/', [PluginController::class, 'show'])->name('show');
    Route::get('icon', [PluginController::class, 'icon'])->name('icon');
    Route::get('settings', [PluginController::class, 'settings'])->name('settings');
    Route::put('settings', [PluginController::class, 'updateSettings'])->name('settings.update');
    Route::post('install', [PluginController::class, 'install'])->name('install');
    Route::post('enable', [PluginController::class, 'enable'])->name('enable');
    Route::post('disable', [PluginController::class, 'disable'])->name('disable');
    Route::post('uninstall', [PluginController::class, 'uninstall'])->name('uninstall');
    Route::post('upgrade', [PluginController::class, 'upgrade'])->name('upgrade');
});
Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
// Trước `settings/{group}`: nhóm cài đặt nhận mọi chữ thường.
Route::get('settings/markets', [MarketController::class, 'index'])->name('settings.markets');
Route::post('settings/markets', [MarketController::class, 'store'])->name('settings.markets.store');
Route::put('settings/markets/{market}', [MarketController::class, 'update'])->where('market', '[a-z0-9-]{1,16}')->name('settings.markets.update');
Route::delete('settings/markets/{market}', [MarketController::class, 'destroy'])->where('market', '[a-z0-9-]{1,16}')->name('settings.markets.destroy');
Route::post('settings/markets/{market}/prefer', [MarketController::class, 'prefer'])->where('market', '[a-z0-9-]{1,16}')->name('settings.markets.prefer');
Route::post('settings/markets/{market}/rates', [MarketController::class, 'addRate'])->where('market', '[a-z0-9-]{1,16}')->name('settings.markets.rates');
Route::get('settings/cache', [CacheController::class, 'index'])->name('settings.cache.index');
Route::post('settings/cache/page', [CacheController::class, 'clearPage'])->name('settings.cache.page');
Route::post('settings/cache/parts', [CacheController::class, 'clearParts'])->name('settings.cache.parts');
Route::post('settings/cache/pending', [CacheController::class, 'applyPending'])->name('settings.cache.pending');
Route::post('settings/cache/clear', [CacheController::class, 'clearAll'])->name('settings.cache.clear');
Route::get('settings/{group}', [SettingsController::class, 'system'])->where('group', '[a-z]+')->name('settings.system');
Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
Route::delete('settings/storefront-keys/{id}', [SettingsController::class, 'revokeStorefrontKey'])->where('id', '[a-f0-9]{24}')->name('settings.storefront-key.revoke');
Route::post('extensions/{resource}/tools/{plugin}/{key}', AdminToolController::class)
    ->where(['resource' => '[a-z_]+', 'plugin' => '[a-z0-9.-]+', 'key' => '[a-z0-9_.-]+'])
    ->name('extensions.tool');
Route::post('extensions/{resource}/actions/{plugin}/{key}', AdminActionController::class)
    ->where(['resource' => '[a-z_]+', 'plugin' => '[a-z0-9.-]+', 'key' => '[a-z0-9_.-]+'])
    ->name('extensions.action');
Route::get('search', SearchController::class)->middleware('throttle:120,1,admin-search')->name('search');
Route::get('guide', [GuideController::class, 'index'])->name('guide.index');
Route::get('guide/{section}', [GuideController::class, 'show'])->where('section', '[a-z0-9-]+')->name('guide.show');
Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
Route::get('reports/{key}', [ReportController::class, 'show'])->where('key', '[a-z0-9_-]+')->name('reports.show');
Route::get('reports/{key}/export', [ReportController::class, 'export'])->where('key', '[a-z0-9_-]+')->name('reports.export');
Route::get('operations', [OperationTaskController::class, 'index'])->name('operations.index');
Route::post('operations/run', [OperationTaskController::class, 'run'])->name('operations.run');
Route::get('operations/failed-jobs', [FailedJobController::class, 'index'])->name('operations.failed-jobs.index');
Route::post('operations/failed-jobs/retry', [FailedJobController::class, 'retry'])->name('operations.failed-jobs.retry');
Route::post('operations/failed-jobs/dismiss', [FailedJobController::class, 'dismiss'])->name('operations.failed-jobs.dismiss');
Route::get('operations/{task}', [OperationTaskController::class, 'show'])->where('task', '[a-z0-9][a-z0-9._-]*')->name('operations.show');
