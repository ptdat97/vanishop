<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Extension\Contracts\PluginDirectory;
use Plugin\ProductReviews\Infrastructure\ReviewReader;
use Plugin\ProductReviews\Infrastructure\ReviewSettings;
use Plugin\ProductReviews\ProductReviewsServiceProvider;

/** Trang viết đánh giá từ link trong tin mời và trang trong tài khoản; mọi thao tác ghi đi qua Storefront API. */
final class ReviewPageController
{
    public function __construct(
        private readonly ReviewReader $reader,
        private readonly ReviewSettings $settings,
        private readonly PluginDirectory $plugins,
    ) {}

    public function write(Request $request): Response
    {
        $token = $request->string('token')->toString();
        $items = $this->reader->invitation($token);

        return response()->view('vani-product-reviews::write', ['items' => $items, 'token' => $token, ...$this->form()], $items === [] ? 404 : 200)
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex')->header('Referrer-Policy', 'same-origin');
    }

    public function account(Request $request): View
    {
        $customerId = (int) $request->attributes->get('customer')->id;

        return view('vani-product-reviews::account', [
            'pending' => $this->reader->pending($customerId), 'reviewed' => $this->reader->mine($customerId), 'token' => null, ...$this->form(),
        ]);
    }

    /**
     * @return array{maxPhotos: int, asksFit: bool, storeUrl: string, scriptSrc: string}
     */
    private function form(): array
    {
        return [
            'maxPhotos' => $this->settings->maxPhotos(),
            'asksFit' => $this->settings->asksFit(),
            'storeUrl' => route('api.storefront.x.vani-product-reviews.reviews.store'),
            'scriptSrc' => $this->plugins->asset(ProductReviewsServiceProvider::ID, 'product-reviews.js') ?? '',
        ];
    }
}
