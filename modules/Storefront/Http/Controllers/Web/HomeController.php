<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Web;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\App;
use Modules\Storefront\Application\Builder\BuilderEngine;
use Modules\Storefront\Application\CatalogScreens;
use Modules\Storefront\Application\PageBlocks;

final class HomeController
{
    public function __invoke(BuilderEngine $builder, PageBlocks $pageBlocks, CatalogScreens $screens): View
    {
        $configured = $builder->blocks();
        $blocks = $configured === null ? null : $pageBlocks->render($configured);

        // Không khối nào đã lưu còn dùng được (vd. plugin của khối đã tắt) thì hiện trang mặc định, không để trang trống.
        if ($blocks !== null && ($blocks !== [] || $configured === [])) {
            return view('theme::pages.home', ['blocks' => $blocks]);
        }

        return view('theme::pages.home', ['blocks' => null, ...$screens->homeFallback(App::getLocale(), now()->getTimestamp())]);
    }
}
