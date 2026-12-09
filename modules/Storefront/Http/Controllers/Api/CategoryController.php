<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\App;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Storefront\Application\CatalogPageResolver;
use Modules\Storefront\Application\Enrichment;
use Modules\Storefront\Application\Seo\SeoPresenter;

final class CategoryController
{
    public function index(CatalogReader $catalog): JsonResponse
    {
        return response()->json(['data' => $catalog->categoryTree(App::getLocale())]);
    }

    /** Slug cũ → `storefront.slug_moved` (404, `details.slug`), như trang Blade 301. */
    public function show(string $slug, CatalogPageResolver $pages, SeoPresenter $seo, Enrichment $enrichment): JsonResponse
    {
        $category = $enrichment->applyOne('category', $pages->category($slug, App::getLocale())->orFail(__('storefront::messages.category_not_found')));

        return response()->json(['data' => [...$category, 'seo' => $seo->category($category)]]);
    }
}
