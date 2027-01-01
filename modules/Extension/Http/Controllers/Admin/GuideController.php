<?php

declare(strict_types=1);

namespace Modules\Extension\Http\Controllers\Admin;

use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Extension\Application\Admin\AdminGuide;

/**
 * Admin → Hướng dẫn: cách làm từng việc và xử lý sự cố. Mọi nhân viên xem được; tài liệu tự khai quyền riêng nếu cần.
 */
final class GuideController
{
    public function index(AdminGuide $guide): Response
    {
        return $this->show((string) $guide->firstKey(), $guide);
    }

    public function show(string $section, AdminGuide $guide): Response
    {
        Gate::authorize('admin.access');
        $current = $guide->find($section);
        abort_if($current === null, 404);

        return Inertia::render('Extension::Guide/Show', [
            'documents' => $guide->contents(),
            'section' => $current,
            'translated' => $guide->translated(),
        ]);
    }
}
