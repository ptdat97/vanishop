<?php

declare(strict_types=1);

namespace Modules\Extension\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Extension\Application\Operations\FailedJobs;
use Modules\Shared\Http\ListPage;

/**
 * Admin → Hệ thống → Tác vụ vận hành → Việc nền bị lỗi. Quyền như trang tác vụ: xem `system.monitor`, thao tác `system.operations.run`.
 */
final class FailedJobController
{
    public function index(Request $request, FailedJobs $jobs): Response
    {
        Gate::authorize('system.monitor');
        $list = $jobs->page(ListPage::perPage($request));

        return Inertia::render('Extension::Operations/FailedJobs', [
            'baseUrl' => route('admin.operations.failed-jobs.index'),
            'canRun' => Gate::allows(OperationTaskController::RUN_PERMISSION),
            'jobs' => $list['rows'],
            'pagination' => ListPage::props($list['page']),
        ]);
    }

    public function retry(Request $request, FailedJobs $jobs): RedirectResponse
    {
        Gate::authorize(OperationTaskController::RUN_PERMISSION);
        $count = $jobs->retry($this->ids($request));

        return $count === 0
            ? back()->with('error', __('extension::messages.failed_jobs_none_retried'))
            : back()->with('success', __('extension::messages.failed_jobs_retried', ['count' => $count]));
    }

    public function dismiss(Request $request, FailedJobs $jobs): RedirectResponse
    {
        Gate::authorize(OperationTaskController::RUN_PERMISSION);

        return back()->with('success', __('extension::messages.failed_jobs_dismissed', ['count' => $jobs->dismiss($this->ids($request))]));
    }

    /**
     * @return list<string>
     */
    private function ids(Request $request): array
    {
        return $request->validate([
            'ids' => ['required', 'array', 'list', 'min:1', 'max:'.max(ListPage::PER_PAGE_OPTIONS)],
            'ids.*' => ['required', 'uuid', 'distinct'],
        ])['ids'];
    }
}
