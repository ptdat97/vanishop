<?php

declare(strict_types=1);

namespace Plugin\Cms\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Shared\Http\ListPage;
use Modules\Shared\Support\StoreLocale;
use Plugin\Cms\Application\PolicyPlacements;
use Plugin\Cms\Application\PolicyVersions;

/**
 * Admin → Nội dung → Chính sách: công bố phiên bản các trang khách phải đồng ý, mở lại đúng bản khách đã đồng ý, báo trang thiếu link
 * ở chân trang, form mở tài khoản hoặc trang thanh toán.
 */
final class PolicyController
{
    public function __construct(private readonly PolicyVersions $policies) {}

    public function index(Request $request, PolicyPlacements $placements): Response
    {
        Gate::authorize('cms.view');
        $documents = $this->policies->documents();
        $page = max(1, (int) $request->query('page', 1));
        $perPage = ListPage::perPage($request);
        $history = $this->policies->history($page, $perPage);

        return Inertia::render('Cms::Policies/Index', [
            'urls' => ['index' => route('admin.plugins.vani-cms.policies.index'), 'pages' => route('admin.plugins.vani-cms.pages.index'), 'menus' => Gate::allows('storefront.manage') ? route('admin.storefront.menus.edit') : null],
            'documents' => array_map(fn (array $document): array => ['label' => $document['label'], 'url' => $document['url']], $documents[StoreLocale::default()] ?? []),
            'placements' => array_map(fn (array $page): array => [...$page, 'url' => route('admin.plugins.vani-cms.pages.edit', $page['id'])], $placements->all()),
            'current' => $this->policies->currentNumber(),
            'hasChanges' => $this->policies->changed($documents),
            'versions' => array_map(fn (array $version): array => [...$version, 'url' => route('admin.plugins.vani-cms.policies.show', $version['number'])], $history['data']),
            'pagination' => ListPage::counted($page, $perPage, $history['total']),
            'can' => ['manage' => Gate::allows('cms.manage')],
        ]);
    }

    public function publish(Request $request, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('cms.manage');
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $number = $this->policies->publish($data['note'] ?? null);
        if ($number === null) {
            return back()->with('error', __('vani-cms::texts.policy_controller.nothing_to_publish'));
        }
        $audit->record('cms.policies.published', 'cms_policy_version', $number);

        return back()->with('success', __('vani-cms::texts.policy_controller.published', ['number' => $number]));
    }

    /** Người xem hồ sơ khách mở được bản khách đã đồng ý dù không soạn nội dung. */
    public function show(int $number, Request $request): Response
    {
        abort_unless(Gate::any(['cms.view', 'customers.view']), 403);
        $version = $this->policies->find($number) ?? abort(404);
        $labels = array_column(StoreLocale::options(), 'label', 'code');
        // Ngôn ngữ mặc định của cửa hàng đứng đầu.
        $documents = array_replace(array_intersect_key([StoreLocale::default() => []], $version['documents']), $version['documents']);
        // Mở từ trang khách hoặc từ danh sách phiên bản: quay về đúng nơi đó.
        $previous = url()->previous();

        return Inertia::render('Cms::Policies/Show', [
            'backUrl' => str_starts_with($previous, $request->getSchemeAndHttpHost().'/') && $previous !== $request->fullUrl() ? $previous : null,
            'version' => ['number' => $version['number'], 'note' => $version['note'], 'published_at' => $version['published_at']],
            'documents' => array_map(
                fn (string $locale, array $items): array => ['locale' => $locale, 'label' => $labels[$locale] ?? $locale, 'items' => $items],
                array_keys($documents), $documents,
            ),
        ]);
    }
}
