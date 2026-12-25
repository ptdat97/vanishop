<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Application\AdminQueries;
use Modules\Identity\Application\AuditFilter;
use Modules\Identity\Application\AuditTexts;
use Modules\Identity\Application\AuditTrail;
use Modules\Shared\Http\ListPage;

/**
 * Admin → Nhật ký thao tác (L155): chỉ đọc.
 */
final class AuditLogController
{
    public const string PERMISSION = 'audit.view';

    public function index(Request $request, AuditTrail $trail, AuditTexts $texts, AdminQueries $queries): Response
    {
        Gate::authorize(self::PERMISSION);
        $filter = AuditFilter::fromRequest($request);
        $page = $trail->page($filter, ListPage::perPage($request));

        return Inertia::render('Identity::Audit/Index', [
            'baseUrl' => route('admin.audit.index'),
            'filters' => $filter->toArray(),
            'staff' => $queries->staffOptions(),
            'actors' => ['all' => __('identity::audit.actors.all'), 'system' => __('identity::audit.actors.system'), 'customer' => __('identity::audit.actors.customer'), 'integration' => __('identity::audit.actors.integration')],
            'actions' => $texts->actions(),
            'subjects' => $texts->subjects(),
            'logs' => $trail->rows($page->items()),
            'pagination' => ListPage::props($page),
        ]);
    }
}
