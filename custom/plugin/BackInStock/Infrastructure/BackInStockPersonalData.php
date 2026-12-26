<?php

declare(strict_types=1);

namespace Plugin\BackInStock\Infrastructure;

use Modules\Customer\Contracts\Data\PersonalDataEntry;
use Modules\Customer\Contracts\PersonalDataProvider;
use Plugin\BackInStock\BackInStockServiceProvider;
use Plugin\BackInStock\Persistence\Subscription;

/**
 * Đăng ký báo có hàng trong bản sao dữ liệu cá nhân: chỉ đăng ký đã gắn với tài khoản của khách.
 */
final class BackInStockPersonalData implements PersonalDataProvider
{
    public function __construct(private readonly Subscriptions $subscriptions) {}

    public function code(): string
    {
        return BackInStockServiceProvider::ID;
    }

    public function label(): string
    {
        return __('vani-back-in-stock::storefront.menu');
    }

    public function entries(int $customerId): array
    {
        $subscriptions = Subscription::query()->where('customer_id', $customerId)->orderBy('id')->get();
        $cards = $this->subscriptions->productCards(array_values($subscriptions->pluck('product_id')->all()));

        return array_values($subscriptions->map(fn (Subscription $subscription): PersonalDataEntry => PersonalDataEntry::of(
            (string) ($cards[$subscription->product_id]['name'] ?? __('vani-back-in-stock::storefront.no_longer_available')),
            [$subscription->variant_label, $subscription->email, $subscription->phone, __("vani-back-in-stock::storefront.status.{$subscription->status}")],
            $subscription->created_at,
        ))->all());
    }
}
