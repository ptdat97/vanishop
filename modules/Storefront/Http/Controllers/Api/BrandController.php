<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\App;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Storefront\Application\CatalogPageUnavailable;
use Modules\Storefront\Application\MovedCatalogPages;
use Modules\Storefront\Application\Seo\SeoPresenter;

/**
 * Thương hiệu (thuộc tính catalog, ADR-028): danh sách và chi tiết cho trang brand.
 * Sản phẩm của brand: GET /products?brand={slug}.
 */
final class BrandController
{
    public function index(CatalogReader $catalog): JsonResponse
    {
        return response()->json(['data' => $catalog->brands()]);
    }

    /** Slug cũ → `storefront.slug_moved` (404, `details.slug`), như trang Blade 301. */
    public function show(string $slug, CatalogReader $catalog, MovedCatalogPages $moved, SeoPresenter $seo): JsonResponse
    {
        $brand = $catalog->brand($slug);
        if ($brand === null) {
            $current = $moved->brand($slug, App::getLocale());
            if ($current !== null) {
                throw CatalogPageUnavailable::moved($current);
            }
            abort(404, __('storefront::messages.brand_not_found'));
        }

        return response()->json(['data' => [...$brand, 'seo' => $seo->brand($brand)]]);
    }
}
