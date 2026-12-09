<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\App;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Storefront\Application\CatalogPageResolver;
use Modules\Storefront\Application\Enrichment;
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
    public function show(string $slug, CatalogPageResolver $pages, SeoPresenter $seo, Enrichment $enrichment): JsonResponse
    {
        $brand = $enrichment->applyOne('brand', $pages->brand($slug, App::getLocale())->orFail(__('storefront::messages.brand_not_found')));

        return response()->json(['data' => [...$brand, 'seo' => $seo->brand($brand)]]);
    }
}
