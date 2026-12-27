<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Modules\Storefront\Application\Builder\BuilderDrafts;

/** Nhập JSON vào bản nháp Builder trang chủ. */
final class BuilderDraftController
{
    public function __invoke(Request $request, BuilderDrafts $drafts): JsonResponse
    {
        Gate::authorize('storefront.manage');

        return $drafts->import($request);
    }
}
