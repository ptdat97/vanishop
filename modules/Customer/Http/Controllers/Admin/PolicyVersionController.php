<?php

declare(strict_types=1);

namespace Modules\Customer\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Customer\Application\PolicyVersionService;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreLocale;

/**
 * Nội dung một phiên bản chính sách đã công bố — đúng bản khách đã đồng ý.
 */
final class PolicyVersionController
{
    public function show(int $number, Request $request, PolicyVersionService $policies): Response
    {
        abort_unless(Gate::any(['customers.view', 'storefront.manage']), 403);
        $version = $policies->find($number) ?? abort(404);
        $labels = array_column(StoreLocale::options(), 'label', 'code');
        // Ngôn ngữ mặc định của cửa hàng đứng đầu.
        $documents = array_replace(array_intersect_key([StoreLocale::default() => []], $version->documents), $version->documents);
        // Mở từ trang khách hoặc từ danh sách phiên bản: quay về đúng nơi đó.
        $previous = url()->previous();
        $backUrl = str_starts_with($previous, $request->getSchemeAndHttpHost().'/') && $previous !== $request->fullUrl() ? $previous : null;

        return Inertia::render('Customer::PolicyVersions/Show', [
            'backUrl' => $backUrl,
            'version' => [
                'number' => $version->number, 'important' => $version->important, 'note' => $version->note,
                'published_at' => StoreClock::format($version->publishedAt),
            ],
            'documents' => array_map(
                fn (string $locale, array $documents): array => ['locale' => $locale, 'label' => $labels[$locale] ?? $locale, 'items' => $documents],
                array_keys($documents), $documents,
            ),
        ]);
    }
}
