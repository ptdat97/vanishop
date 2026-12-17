<?php

declare(strict_types=1);

namespace Modules\Extension\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Modules\Extension\Application\Admin\AdminSearch;

/**
 * Bảng lệnh Ctrl+K (ADR-039, 2026-12-18): `GET /{admin}/search?q=` → trang Admin và kết quả theo nhóm của các
 * `AdminSearchProvider`.
 */
final class SearchController
{
    public function __invoke(Request $request, AdminSearch $search): JsonResponse
    {
        Gate::authorize('admin.access');
        $term = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 100);

        return response()->json(['pages' => $search->pages($term), 'groups' => $search->records($term)]);
    }
}
