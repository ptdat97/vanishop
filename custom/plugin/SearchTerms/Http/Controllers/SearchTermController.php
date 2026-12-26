<?php

declare(strict_types=1);

namespace Plugin\SearchTerms\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Shared\Http\ListPage;
use Plugin\SearchTerms\Infrastructure\SearchTermStats;

/** Admin → Sản phẩm → Từ khoá khách tìm, gồm từ khoá không ra sản phẩm. */
final class SearchTermController
{
    public function __invoke(Request $request, SearchTermStats $stats): Response
    {
        Gate::authorize('catalog.view');
        $days = in_array((int) $request->query('days'), SearchTermStats::PERIODS, true) ? (int) $request->query('days') : 30;
        $withoutResults = $request->boolean('without_results');
        $search = mb_substr(trim((string) $request->string('q')), 0, 80);
        $page = $stats->page($days, $withoutResults, $search, ListPage::perPage($request));

        return Inertia::render('SearchTerms::Index', [
            'baseUrl' => route('admin.plugins.vani-search-terms.index'),
            'filters' => ['days' => $days, 'without_results' => $withoutResults, 'q' => $search],
            'periods' => SearchTermStats::PERIODS,
            'terms' => $page->items(),
            'pagination' => ListPage::props($page),
        ]);
    }
}
