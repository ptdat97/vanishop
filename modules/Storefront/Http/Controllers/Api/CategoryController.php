<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\App;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Storefront\Application\CatalogPageUnavailable;
use Modules\Storefront\Application\MovedCatalogPages;
use Modules\Storefront\Application\Seo\SeoPresenter;

final class CategoryController
{
    public function index(CatalogReader $catalog): JsonResponse
    {
        return response()->json(['data' => $catalog->categoryTree(App::getLocale())]);
    }

    /** Slug cũ → `storefront.slug_moved` (404, `details.slug`), như trang Blade 301. */
    public function show(string $slug, CatalogReader $catalog, MovedCatalogPages $moved, SeoPresenter $seo): JsonResponse
    {
        $category = $catalog->category($slug, App::getLocale());
        if ($category === null) {
            $current = $moved->category($slug, App::getLocale());
            if ($current !== null) {
                throw CatalogPageUnavailable::moved($current);
            }
            abort(404, __('storefront::messages.category_not_found'));
        }

        return response()->json(['data' => [...$category, 'seo' => $seo->category($category)]]);
    }
}
