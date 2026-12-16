<?php

declare(strict_types=1);

namespace Modules\Inventory\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Inventory\Application\ReconciliationQueries;
use Modules\Inventory\Persistence\Models\InventoryReconciliation;
use Modules\Shared\Http\ListPage;

/**
 * Màn hình "Đối soát tồn kho" — chỉ đọc, dữ liệu do `vani:inventory:verify`
 * (nội bộ) và `vani:warehouse:reconcile` (nguồn ngoài, plugin vani.warehouse) ghi.
 */
final class ReconciliationController
{
    public function index(Request $request, ReconciliationQueries $queries): Response
    {
        Gate::authorize('inventory.view');
        $page = $queries->page(ListPage::perPage($request));

        return Inertia::render('Inventory::Reconciliations/Index', [
            'baseUrl' => route('admin.inventory.reconciliations.index'),
            'runs' => $page->items(),
            'pagination' => ListPage::props($page),
        ]);
    }

    public function show(InventoryReconciliation $reconciliation, ReconciliationQueries $queries): Response
    {
        Gate::authorize('inventory.view');

        return Inertia::render('Inventory::Reconciliations/Show', [
            'labels' => __('inventory::labels'),
            'backUrl' => route('admin.inventory.reconciliations.index'),
            'run' => $queries->run($reconciliation),
            'lines' => $queries->lines($reconciliation->id),
        ]);
    }
}
