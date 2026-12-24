<?php

declare(strict_types=1);

namespace Plugin\BackInStock\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Extension\Contracts\PluginDirectory;
use Plugin\BackInStock\BackInStockServiceProvider;
use Plugin\BackInStock\Infrastructure\Subscriptions;

/** Trang trong tài khoản và trang huỷ từ link trong tin; mọi thao tác ghi đi qua Storefront API. */
final class SubscriptionPageController
{
    public function __construct(private readonly PluginDirectory $plugins) {}

    public function account(Request $request, Subscriptions $subscriptions): View
    {
        return view('vani-back-in-stock::account', [
            'items' => $subscriptions->ofCustomer((int) $request->attributes->get('customer')->id),
            'destroyUrl' => route('api.storefront.x.vani-back-in-stock.subscriptions.index'),
            'scriptSrc' => $this->script(),
        ]);
    }

    /** Mở trang chưa huỷ gì: phần mềm quét thư tự mở link sẽ không huỷ thay khách. */
    public function unsubscribe(): Response
    {
        return response()->view('vani-back-in-stock::unsubscribe', [
            'unsubscribeUrl' => route('api.storefront.x.vani-back-in-stock.unsubscribe'), 'scriptSrc' => $this->script(),
        ])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex')->header('Referrer-Policy', 'same-origin');
    }

    private function script(): string
    {
        return $this->plugins->asset(BackInStockServiceProvider::ID, 'back-in-stock.js') ?? '';
    }
}
