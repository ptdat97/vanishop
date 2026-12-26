<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Catalog\Contracts\ProductViewRecorder;
use Modules\Customer\Contracts\CustomerSessions;
use Modules\Storefront\Http\AnonymousViewer;

/**
 * Storefront API `POST /products/views` (ADR-044, thay `/_vani/xem`): beacon lượt xem PDP (§3.5-2), JS gửi sau khi trang
 * tải (trang cache CDN được, không ghi DB lúc render). Lọc trùng theo {@see AnonymousViewer}. Miễn CSRF — chỉ cộng lượt xem,
 * đã lọc trùng. Luôn 204.
 */
final class ProductViewController
{
    public function __invoke(Request $request, ProductViewRecorder $views): Response
    {
        $productId = (int) $request->input('product_id');
        if ($productId > 0) {
            $customer = $request->attributes->get(CustomerSessions::REQUEST_ATTRIBUTE);
            $views->record($productId, AnonymousViewer::of($request), $customer === null ? null : (int) $customer->id);
        }

        return response()->noContent()->header('Cache-Control', 'private, no-store');
    }
}
