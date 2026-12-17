<?php

declare(strict_types=1);

namespace Modules\Extension\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Extension\Application\Operations\OperationTaskOverview;
use Modules\Extension\Application\Operations\OperationTaskRunner;
use Modules\Identity\Contracts\CurrentStaff;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Http\ListPage;

/**
 * Admin → Hệ thống → Tác vụ vận hành (production.md §14): xem lịch, lượt chạy gần nhất của tác vụ vận hành và chạy ngay.
 * Xem: `system.monitor` (như Horizon/Pulse); chạy: `system.operations.run`.
 */
final class OperationTaskController
{
    public const string RUN_PERMISSION = 'system.operations.run';

    public function index(OperationTaskOverview $overview): Response
    {
        Gate::authorize('system.monitor');

        return Inertia::render('Extension::Operations/Index', [
            'baseUrl' => route('admin.operations.index'),
            'runUrl' => route('admin.operations.run'),
            'runLimit' => OperationTaskRunner::MAX_SELECTION,
            'worker' => ['command' => OperationTaskOverview::WORKER_COMMAND, 'minutes' => OperationTaskOverview::QUEUE_WAIT_WARNING_MINUTES],
            'canRun' => Gate::allows(self::RUN_PERMISSION),
            'labels' => __('extension::labels'),
            'groups' => OperationTask::GROUPS,
            'tasks' => $overview->rows(),
        ]);
    }

    public function show(Request $request, string $task, OperationTaskOverview $overview): Response
    {
        Gate::authorize('system.monitor');
        $definition = $overview->find($task);
        abort_if($definition === null, 404);
        $runs = $overview->runs($definition, ListPage::perPage($request));

        return Inertia::render('Extension::Operations/Show', [
            'baseUrl' => route('admin.operations.index'),
            'runUrl' => route('admin.operations.run'),
            'canRun' => Gate::allows(self::RUN_PERMISSION),
            'worker' => ['command' => OperationTaskOverview::WORKER_COMMAND, 'minutes' => OperationTaskOverview::QUEUE_WAIT_WARNING_MINUTES],
            'labels' => __('extension::labels'),
            'task' => $overview->detail($definition),
            'runs' => $runs['rows'],
            'pagination' => ListPage::props($runs['page']),
        ]);
    }

    public function run(Request $request, OperationTaskRunner $runner, CurrentStaff $staff): RedirectResponse
    {
        Gate::authorize(self::RUN_PERMISSION);
        $data = $request->validate([
            'keys' => ['required', 'array', 'list', 'min:1', 'max:'.OperationTaskRunner::MAX_SELECTION],
            'keys.*' => ['required', 'string', 'max:128', 'distinct'],
        ]);
        $result = $runner->run($data['keys'], $staff->id());

        if ($result['succeeded'] === [] && $result['failed'] === [] && $result['queued'] === []) {
            return back()->with('error', __('extension::messages.operations_nothing_run', ['tasks' => implode(', ', $result['skipped'])]));
        }
        $sentences = [];
        foreach (['succeeded' => 'operations_done', 'failed' => 'operations_failed', 'queued' => 'operations_queued', 'skipped' => 'operations_skipped'] as $outcome => $message) {
            if ($result[$outcome] !== []) {
                $sentences[] = __('extension::messages.'.$message, ['count' => count($result[$outcome]), 'tasks' => implode(', ', $result[$outcome])]);
            }
        }

        return back()->with($result['failed'] === [] ? 'success' : 'error', implode(' ', $sentences));
    }
}
