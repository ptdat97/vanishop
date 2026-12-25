<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Web;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Storefront\Application\CatalogPageResolver;
use Modules\Storefront\Application\CatalogScreens;
use Modules\Storefront\Application\Seo\PageAlternates;
use Modules\Storefront\Contracts\PageSeo;
use Modules\Storefront\View\ProductPage;

final class ProductController
{
    public function show(Request $request, string $slug, PageSeo $seo, ProductPage $page, CatalogPageResolver $pages, CatalogScreens $screens): View|RedirectResponse|Response
    {
        $locale = App::getLocale();
        $now = now()->getTimestamp();
        $found = $pages->product($slug, $locale, $now);
        // Slug đã đổi ở Admin: link cũ → 301 sang slug mới (giữ query, vd. ?sku=).
        if ($found->movedTo !== null) {
            return redirect()->to(LocalizedUrls::route('storefront.product', ['slug' => $found->movedTo] + $request->query()), 301);
        }
        $product = $found->data;
        if ($product === null) {
            // Ngừng bán (lưu trữ) → 410 (công cụ tìm kiếm gỡ nhanh khỏi kết quả) + gợi ý cùng danh mục để khách mua tiếp (L44).
            $gone = $found->discontinued;
            abort_if($gone === null, 404);
            $seo->noindex();

            return response()->view('theme::pages.product-gone', $screens->discontinued($gone, $locale, $now), 410);
        }
        // Trang ngôn ngữ khác mở bằng slug gốc trong khi sản phẩm có slug riêng → 301 sang URL chính (ADR-038 §4).
        if ($product['slug'] !== $slug) {
            return redirect()->to(LocalizedUrls::route('storefront.product', ['slug' => $product['slug']] + $request->query()), 301);
        }
        $seo->alternates(PageAlternates::forSlugs('storefront.product', $product['slugs']), $product['locales']);

        $sku = $request->query('sku');

        // `page`: dữ liệu hiển thị dựng sẵn (metadata, breadcrumb, gallery, bộ chọn biến thể) — theme chỉ in ra.
        return view('theme::pages.product', ['product' => $product, 'page' => $page->for($product, is_string($sku) ? $sku : null)]);
    }
}
