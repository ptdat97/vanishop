<?php

declare(strict_types=1);

namespace Plugin\Bundles\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Modules\Extension\Contracts\PluginDirectory;
use Plugin\Bundles\BundlesServiceProvider;
use Plugin\Bundles\Infrastructure\BundlePresenter;

final class BundlePageController
{
    public function __invoke(BundlePresenter $presenter, PluginDirectory $plugins): View
    {
        return view('vani-bundles::pages.index', [
            ...$presenter->listing(App::getLocale()),
            'scriptSrc' => $plugins->asset(BundlesServiceProvider::ID, 'bundles.js') ?? '',
        ]);
    }

    /** `?product=<id>`: combo đang chạy chứa sản phẩm, như khung "Mua trọn bộ" của trang sản phẩm (tối đa 3, một trang). */
    public function apiIndex(Request $request, BundlePresenter $presenter): JsonResponse
    {
        $product = $request->validate(['product' => ['nullable', 'integer', 'min:1']])['product'] ?? null;
        if ($product !== null) {
            return response()->json([
                'data' => $presenter->forProduct((int) $product, App::getLocale()),
                'meta' => ['page' => 1, 'per_page' => BundlePresenter::PER_PRODUCT, 'has_next_page' => false],
            ]);
        }

        ['bundles' => $bundles, 'paginator' => $paginator] = $presenter->listing(App::getLocale());

        return response()->json([
            'data' => $bundles,
            'meta' => ['page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(), 'has_next_page' => $paginator->hasMorePages()],
        ]);
    }
}
