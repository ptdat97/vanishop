<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Storefront\Application\Seo\SeoDocuments;

final class SeoController
{
    public function __construct(private readonly SeoDocuments $documents) {}

    public function robots(): Response
    {
        return response($this->documents->robots(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(Request $request): Response
    {
        $input = $request->validate([
            'page' => ['sometimes', 'required', 'integer', 'min:1'],
            'default_locale_only' => ['sometimes', 'required', 'boolean'],
        ]);
        $defaultOnly = (bool) ($input['default_locale_only'] ?? false);
        $body = isset($input['page']) ? $this->documents->sitemapPage((int) $input['page'], $defaultOnly) : $this->documents->sitemap($defaultOnly);
        abort_if($body === null, 404);

        return response($body, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
