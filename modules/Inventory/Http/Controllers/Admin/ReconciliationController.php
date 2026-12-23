<?php

declare(strict_types=1);

namespace Modules\Inventory\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Inventory\Application\HeldReservationSettler;
use Modules\Inventory\Application\ReconciliationQueries;
use Modules\Inventory\Contracts\Data\HeldAction;
use Modules\Inventory\Persistence\Models\InventoryReconciliation;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Http\ListSort;

/**
 * Màn hình "Đối soát tồn kho": dữ liệu do `vani:inventory:verify` (nội bộ), `vani:orders:verify-holds` (hàng giữ của đơn đã
 * đóng) và nguồn ngoài ghi. Thao tác duy nhất là nhả / trừ kho hàng giữ của đơn đã đóng.
 */
final class ReconciliationController
{
    public function index(Request $request, ReconciliationQueries $queries): Response
    {
        Gate::authorize('inventory.view');
        $sources = $queries->sources();
        $source = $request->query('source');
        $source = is_string($source) && array_key_exists($source, $sources) ? $source : null;
        $onlyOpen = $request->boolean('open');
        $sort = ListSort::fromRequest($request, ['started_at' => 'started_at', 'checked' => 'checked', 'discrepancies' => 'discrepancies']);
        $page = $queries->page(ListPage::perPage($request), $source, $onlyOpen, $sort);

        return Inertia::render('Inventory::Reconciliations/Index', [
            'baseUrl' => route('admin.inventory.reconciliations.index'),
            'filters' => ['source' => $source ?? '', 'open' => $onlyOpen],
            'sources' => $sources,
            'sort' => $sort?->toArray(),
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
            'holds' => $queries->holds($reconciliation->id),
            'settleUrl' => Gate::allows('inventory.adjust') ? route('admin.inventory.reconciliations.holds', $reconciliation) : null,
        ]);
    }

    public function settleHold(InventoryReconciliation $reconciliation, Request $request, HeldReservationSettler $settler): RedirectResponse
    {
        Gate::authorize('inventory.adjust');
        $data = $request->validate(['key' => ['required', 'string', 'max:191'], 'action' => ['required', Rule::enum(HeldAction::class)]]);
        $action = HeldAction::from($data['action']);

        return $settler->settle($reconciliation, $data['key'], $action)
            ? back()->with('success', __($action === HeldAction::Release ? 'inventory::messages.hold_released' : 'inventory::messages.hold_committed'))
            : back()->with('success', __('inventory::messages.hold_already_settled'));
    }
}
