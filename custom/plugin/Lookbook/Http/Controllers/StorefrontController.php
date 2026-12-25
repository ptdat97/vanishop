<?php

declare(strict_types=1);

namespace Plugin\Lookbook\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Contracts\PageSeo;
use Plugin\Lookbook\Application\LookbookQueries;
use Plugin\Lookbook\Infrastructure\LookbookPresenter;
use Plugin\Lookbook\LookbookServiceProvider;
use Plugin\Lookbook\Persistence\Lookbook;

/**
 * /lookbook, /lookbook/{slug} (trang công khai, cache CDN được) và Storefront API cho headless. Lookbook tắt → 404.
 */
final class StorefrontController
{
    public function __construct(
        private readonly LookbookPresenter $presenter,
        private readonly PageSeo $seo,
        private readonly Settings $settings,
        private readonly LookbookQueries $lookbooks,
    ) {}

    public function index(): View
    {
        $paginator = $this->lookbooks->publishedPage($this->perPage())->withQueryString();

        return view('vani-lookbook::pages.index', [
            'lookbooks' => $this->presenter->summaries($paginator->getCollection()->all(), App::getLocale()),
            'paginator' => $paginator,
        ]);
    }

    public function show(string $slug): View
    {
        $lookbook = $this->lookbooks->published($slug) ?? abort(404);
        // Bản ngôn ngữ chưa dịch: hiện bản mặc định, noindex (ADR-038 §5).
        $urls = [];
        foreach (StoreLocale::supported() as $locale) {
            $urls[$locale] = LocalizedUrls::route('storefront.p.vani-lookbook.show', $slug, $locale);
        }
        $this->seo->alternates($urls, $lookbook->translatedLocales());

        $detail = $this->presenter->detail($lookbook, App::getLocale());
        // Breadcrumb dựng sẵn (partial breadcrumb của theme thêm Trang chủ, JSON-LD).
        $crumbs = [['label' => __('vani-lookbook::storefront.lookbook'), 'url' => LocalizedUrls::route('storefront.p.vani-lookbook.index')], ['label' => (string) $detail['name']]];

        return view('vani-lookbook::pages.show', ['lookbook' => $detail, 'crumbs' => $crumbs]);
    }

    public function apiIndex(Request $request): JsonResponse
    {
        $paginator = $this->lookbooks->publishedPage(min(48, max(1, (int) $request->query('per_page', $this->perPage()))));

        return response()->json([
            'data' => $this->presenter->summaries($paginator->getCollection()->all(), App::getLocale()),
            'meta' => ['page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total()],
        ]);
    }

    public function apiShow(string $slug): JsonResponse
    {
        $lookbook = $this->lookbooks->published($slug) ?? abort(404);

        return response()->json(['data' => $this->presenter->detail($lookbook, App::getLocale())]);
    }

    private function perPage(): int
    {
        return max(6, min(48, (int) $this->settings->get(LookbookServiceProvider::ID, 'per_page', 12)));
    }
}
