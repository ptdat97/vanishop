<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\Seo;

use Illuminate\Support\Facades\Cache;

final class SitemapFilesCache
{
    public const string FILES_KEY = 'vani:sitemap:files';

    public const string DEFAULT_LOCALE_KEY = 'vani:sitemap:files:default-locale';

    public function forget(): void
    {
        Cache::forget(self::FILES_KEY);
        Cache::forget(self::DEFAULT_LOCALE_KEY);
    }
}
