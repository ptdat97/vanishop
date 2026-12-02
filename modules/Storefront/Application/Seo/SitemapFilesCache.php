<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\Seo;

use Illuminate\Support\Facades\Cache;

final class SitemapFilesCache
{
    public const FILES_KEY = 'vani:sitemap:files';

    public function forget(): void
    {
        Cache::forget(self::FILES_KEY);
    }
}
