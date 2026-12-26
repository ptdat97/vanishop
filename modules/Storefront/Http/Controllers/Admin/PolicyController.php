<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Customer\Contracts\PolicyVersions;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Support\StoreClock;
use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Application\PolicyDocuments;

/**
 * Admin → Giao diện → Chính sách: công bố phiên bản điều khoản và chính sách mà khách đồng ý.
 */
final class PolicyController
{
    public function index(Request $request, PolicyDocuments $documents, PolicyVersions $versions): Response
    {
        Gate::authorize('storefront.manage');
        $current = $versions->current();
        $live = $documents->current();
        $perPage = ListPage::perPage($request);
        $page = max(1, (int) $request->query('page', 1));
        $history = $versions->history($page, $perPage);

        return Inertia::render('Storefront::Design/Policies', [
            'baseUrl' => route('admin.storefront.policies.index'),
            'menuUrl' => route('admin.storefront.menus.edit', ['location' => PolicyDocuments::LOCATION]),
            'documents' => array_map(
                fn (array $document): array => ['label' => $document['label'], 'url' => $document['url'], 'has_content' => $document['html'] !== null],
                $live[StoreLocale::default()] ?? [],
            ),
            'current' => $current === null ? null : ['number' => $current->number, 'important' => $current->important],
            'hasChanges' => $current === null || ! $versions->isCurrent($live),
            'versions' => array_map(fn (array $version): array => [
                ...$version, 'published_at' => StoreClock::format($version['published_at']), 'url' => route('admin.policy-versions.show', $version['number']),
            ], $history['data']),
            'pagination' => ListPage::counted($page, $perPage, $history['total']),
        ]);
    }

    public function publish(Request $request, PolicyDocuments $documents, PolicyVersions $versions, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('storefront.manage');
        $data = $request->validate(['important' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:500']]);
        $version = $versions->publish($documents->current(), (bool) $data['important'], $data['note'] ?? null);
        $audit->record('storefront.policies_published', 'storefront', 'policies', ['version' => $version->number, 'important' => $version->important]);

        return back()->with('success', __('storefront::messages.policies_published', ['number' => $version->number]));
    }
}
