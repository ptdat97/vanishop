{{-- Mục "Yêu thích" ở thanh điều hướng đáy điện thoại (slot vani.storefront.bottom_nav.items); class của theme. Số món: wishlist.js. --}}
<li class="vani-bottom-nav-tab">
    <a href="{{ vani_route('storefront.p.vani-wishlist.guest') }}" class="vani-bottom-nav-item" data-vani-wishlist-link>
        <span class="vani-bottom-nav-icon">
            <i data-lucide="heart" aria-hidden="true"></i>
            <span data-vani-wishlist-count hidden class="vani-bottom-nav-badge"></span>
        </span>
        <span class="max-w-full truncate">{{ __('vani-wishlist::storefront.wishlist') }}</span>
    </a>
</li>
