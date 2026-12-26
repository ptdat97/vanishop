<?php

declare(strict_types=1);

namespace Plugin\Wishlist\Infrastructure;

use Modules\Customer\Contracts\Data\PersonalDataEntry;
use Modules\Customer\Contracts\PersonalDataProvider;
use Plugin\Wishlist\Persistence\WishlistItem;
use Plugin\Wishlist\WishlistServiceProvider;

/**
 * Sản phẩm yêu thích trong bản sao dữ liệu cá nhân của khách.
 */
final class WishlistPersonalData implements PersonalDataProvider
{
    public function __construct(private readonly Wishlists $wishlists) {}

    public function code(): string
    {
        return WishlistServiceProvider::ID;
    }

    public function label(): string
    {
        return __('vani-wishlist::storefront.wishlist_products');
    }

    public function entries(int $customerId): array
    {
        $items = WishlistItem::query()->where('customer_id', $customerId)->orderBy('id')->get();
        $cards = $this->wishlists->cardsFor(array_values($items->pluck('product_id')->all()));

        return array_values($items->map(fn (WishlistItem $item): PersonalDataEntry => new PersonalDataEntry(
            '#'.$item->product_id, (string) ($cards[$item->product_id]['name'] ?? __('vani-wishlist::storefront.no_longer_available')), $item->created_at,
        ))->all());
    }
}
