<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Application\Search\SearchSynonyms;
use Modules\Identity\Contracts\AuditLogger;

/** Admin → Sản phẩm → Từ đồng nghĩa của tìm kiếm storefront. */
final class SearchController
{
    public function index(SearchSynonyms $synonyms): Response
    {
        Gate::authorize('catalog.view');

        return Inertia::render('Catalog::Taxonomy/Search', [
            'synonymsUrl' => route('admin.catalog.search.synonyms.update'),
            'synonyms' => $synonyms->text(),
            'canManage' => Gate::allows('catalog.manage'),
        ]);
    }

    public function updateSynonyms(Request $request, SearchSynonyms $synonyms, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('catalog.manage');
        $data = $request->validate(['synonyms' => ['present', 'nullable', 'string', 'max:20000']]);
        $synonyms->save((string) $data['synonyms']);
        $audit->record('catalog.search_synonyms_updated', 'catalog', 'search', ['synonyms' => $synonyms->text()]);

        return back()->with('success', __('catalog::messages.synonyms_saved'));
    }
}
