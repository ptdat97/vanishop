<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\App;
use Modules\Catalog\Contracts\CollectionPages;
use Modules\Storefront\Application\Enrichment;
use Modules\Storefront\Application\Seo\SeoPresenter;

final class CollectionController
{
    /** Bộ sưu tập đang hiện cho trang tất cả bộ sưu tập (theo thứ tự ở Admin); sản phẩm: `GET /products?collection={slug}`. */
    public function index(CollectionPages $pages): JsonResponse
    {
        return response()->json(['data' => $pages->listed(App::getLocale())]);
    }

    /**
     * Thông tin trang bộ sưu tập (tên, mô tả, SEO, ảnh bìa); sản phẩm lấy qua `GET /products?collection={slug}`.
     */
    public function show(string $slug, CollectionPages $pages, SeoPresenter $seo, Enrichment $enrichment): JsonResponse
    {
        $page = $pages->published($slug, App::getLocale());
        abort_if($page === null, 404);
        unset($page['status']);
        $page = $enrichment->applyOne('collection', $page);

        return response()->json(['data' => [...$page, 'seo' => $seo->collection($page)]]);
    }
}
