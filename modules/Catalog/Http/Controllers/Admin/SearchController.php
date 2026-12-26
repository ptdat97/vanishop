<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Application\Search\SearchSynonyms;
use Modules\Catalog\Application\Search\SearchTerms;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Shared\Http\ListPage;

/**
 * Admin → Sản phẩm → Tìm kiếm: từ khoá khách tìm (gồm từ không ra sản phẩm) và từ đồng nghĩa.
 */
final class SearchController
{
    public function index(Request $request, SearchTerms $terms, SearchSynonyms $synonyms): Response
    {
        Gate::authorize('catalog.view');
        $days = in_array((int) $request->query('days'), SearchTerms::PERIODS, true) ? (int) $request->query('days') : 30;
        $withoutResults = $request->boolean('without_results');
        $search = mb_substr(trim((string) $request->string('q')), 0, 80);
        $page = $terms->page($days, $withoutResults, $search, ListPage::perPage($request));

        return Inertia::render('Catalog::Taxonomy/Search', [
            'baseUrl' => route('admin.catalog.search.index'),
            'synonymsUrl' => route('admin.catalog.search.synonyms.update'),
            'synonyms' => $synonyms->text(),
            'filters' => ['days' => $days, 'without_results' => $withoutResults, 'q' => $search],
            'periods' => SearchTerms::PERIODS,
            'terms' => $page->items(),
            'pagination' => ListPage::props($page),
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
