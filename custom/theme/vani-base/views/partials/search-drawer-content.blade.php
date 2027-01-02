{{--
    Khung tìm kiếm (layout/header; từ md là hộp nổi giữa màn hình, điện thoại phủ kín): tiêu đề, ô nhập cố định, phần dưới cuộn.
    - Chưa gõ `[data-vani-search-default]`: từ khoá phổ biến (Cài đặt), liên kết nhanh (menu vị trí "search") và dải sản phẩm mới
      nhất, tải qua Storefront API ở lần mở đầu (js/header.js) nên trang không phải truy vấn thêm.
    - Gõ từ 2 ký tự: gợi ý thay chỗ toàn bộ phần trên. Cùng bố cục: danh sách chữ hai cột, rồi dải sản phẩm.
--}}
@php($quickLinks = array_filter($shell['menus']['search'], fn (array $item): bool => $item['url'] !== null))
<div class="flex shrink-0 items-center justify-between pt-[env(safe-area-inset-top)] pr-2 pl-5 md:pt-2">
    <h2 id="vani-search-drawer-title" class="text-base font-semibold text-primary">{{ __('theme::common.search') }}</h2>
    <button type="button" data-vani-drawer-close aria-label="{{ __('theme::common.close') }}"
        class="inline-flex size-12 items-center justify-center text-foreground transition-colors hover:text-primary focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-primary">
        <x-theme::icon name="x" />
    </button>
</div>
<form
    action="{{ vani_route('storefront.search') }}"
    method="get"
    role="search"
    class="flex min-h-0 flex-1 flex-col"
    data-vani-suggest="{{ route('api.storefront.v1.search.suggestions') }}"
    data-products="{{ route('api.storefront.v1.products.index') }}"
    data-product-url="{{ vani_route('storefront.product', '__vani_slug__') }}"
    data-locale="{{ app()->getLocale() }}"
>
    <div class="shrink-0 px-5 pt-1 pb-5">
        <label for="vani-search-q" class="sr-only">{{ __('theme::common.search') }}</label>
        <div class="flex items-center rounded-theme border border-primary bg-surface focus-within:ring-1 focus-within:ring-primary">
            <button type="submit" aria-label="{{ __('theme::common.search') }}"
                class="flex size-12 shrink-0 items-center justify-center text-foreground transition-colors hover:text-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.35" class="size-5" aria-hidden="true">
                    <circle cx="11" cy="11" r="7"/>
                    <path stroke-linecap="round" d="m20 20-4-4"/>
                </svg>
            </button>
            {{-- 16px: iOS không phóng to khi focus. --}}
            <input
                id="vani-search-q"
                name="q"
                type="search"
                value="{{ $shell['search_query'] ?? '' }}"
                placeholder="{{ __('theme::catalog.search_prompt') }}"
                class="h-12 min-w-0 flex-1 border-0 bg-transparent pr-3 text-base text-foreground placeholder:text-muted focus-visible:outline-none [&::-webkit-search-cancel-button]:cursor-pointer [&::-webkit-search-cancel-button]:[filter:grayscale(1)]"
                autocomplete="off"
                enterkeyhint="search"
                autofocus
            >
        </div>
    </div>

    <div class="vani-search-scroll min-h-0 flex-1 overflow-y-auto overscroll-contain pb-[max(1.25rem,env(safe-area-inset-bottom))] text-base">
        <p role="status" class="px-5 pb-5 text-sm text-muted empty:hidden" data-vani-suggest-status></p>
        <div data-vani-suggest-box hidden class="space-y-6"></div>

        <div class="space-y-8" data-vani-search-default>
            @if (($popularSearches ?? []) !== [] || $quickLinks !== [])
                <div class="grid grid-cols-2 gap-x-5 px-5">
                    @if (($popularSearches ?? []) !== [])
                        <section data-vani-search-popular>
                            <h3 class="mb-1 text-muted">{{ __('theme::catalog.popular_searches_heading') }}</h3>
                            <ul>
                                @foreach ($popularSearches as $term)
                                    <li><a href="{{ vani_route('storefront.search', ['q' => $term]) }}" class="vani-search-link"><span class="vani-hover-underline">{{ $term }}</span></a></li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                    @if ($quickLinks !== [])
                        <section data-vani-search-links>
                            <h3 class="mb-1 text-muted">{{ __('theme::catalog.quick_links_heading') }}</h3>
                            <ul>
                                @foreach ($quickLinks as $item)
                                    <li><a href="{{ $item['url'] }}" class="vani-search-link"><span class="vani-hover-underline">{{ $item['label'] }}</span></a></li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                </div>
            @endif
            <ul class="grid grid-cols-3 gap-x-px gap-y-6" aria-label="{{ __('theme::common.products') }}" aria-busy="true" data-vani-search-products>
                @foreach (range(1, 3) as $index)
                    <li class="aspect-2/3 animate-pulse bg-subtle" aria-hidden="true"></li>
                @endforeach
            </ul>
        </div>
    </div>
</form>
