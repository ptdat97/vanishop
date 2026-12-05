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

        if ($configured !== null) {
            return view('theme::pages.home', ['blocks' => $pageBlocks->render($configured)]);
        }

        return view('theme::pages.home', ['blocks' => null, ...$screens->homeFallback(App::getLocale(), now()->getTimestamp())]);
    }
}
