<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Catalog\Contracts\SearchTermRecorder;
use Modules\Storefront\Http\AnonymousViewer;

/**
 * Storefront API `POST /search/terms`: beacon từ khoá, JS gửi sau khi trang kết quả tìm kiếm tải. Lọc trùng theo
 * {@see AnonymousViewer}; miễn CSRF vì chỉ cộng số lượt. Luôn 204.
 */
final class SearchTermController
{
    public function __invoke(Request $request, SearchTermRecorder $terms): Response
    {
        $text = $request->input('q');
        if (is_string($text) && mb_strlen($text) <= 200) {
            $terms->record($text, AnonymousViewer::of($request));
        }

        return response()->noContent()->header('Cache-Control', 'private, no-store');
    }
}
