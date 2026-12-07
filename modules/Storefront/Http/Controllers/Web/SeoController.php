<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Web;

use Illuminate\Http\Response;
use Modules\Storefront\Application\Seo\SeoDocuments;

final class SeoController
{
    public function __construct(private readonly SeoDocuments $documents) {}

    public function robots(): Response
    {
        return response($this->documents->robots(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(): Response
    {
        return $this->xml($this->documents->sitemap());
    }

    public function sitemapPage(int $page): Response
    {
        $file = $this->documents->sitemapPage($page);
        abort_if($file === null, 404);

        return $this->xml($file);
    }

    private function xml(string $body): Response
    {
        return response($body, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
