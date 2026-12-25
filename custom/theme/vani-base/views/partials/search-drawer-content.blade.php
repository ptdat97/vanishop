{{--
    Tìm kiếm toàn màn hình (off-canvas, layout/header): ô nhập cố định ở trên, phần dưới cuộn. Chưa gõ: từ khoá phổ biến; gõ từ 2
    ký tự: gợi ý (js/header.js — mountSearchSuggestions) thay chỗ từ khoá phổ biến.
--}}
<form
    action="{{ vani_route('storefront.search') }}"
    method="get"
    role="search"
    class="flex min-h-0 flex-1 flex-col"
    data-vani-suggest="{{ route('api.storefront.v1.search.suggestions') }}"
    data-locale="{{ app()->getLocale() }}"
>
    <div class="mx-auto w-full max-w-6xl shrink-0 px-5 pt-4 sm:px-6 md:pt-10">
        <label for="vani-search-q" class="sr-only">{{ __('theme::common.search') }}</label>
        <div class="flex items-center border-b border-border transition-colors focus-within:border-primary focus-within:shadow-[0_1px_0_var(--color-primary)]">
            <input
                id="vani-search-q"
                name="q"
                type="search"
                value="{{ $shell['search_query'] ?? '' }}"
                placeholder="{{ __('theme::catalog.search_prompt') }}"
                class="min-w-0 flex-1 border-0 bg-transparent py-3 text-lg text-foreground focus-visible:outline-none md:py-4 [&::-webkit-search-cancel-button]:cursor-pointer [&::-webkit-search-cancel-button]:[filter:grayscale(1)] md:text-2xl"
                autocomplete="off"
                enterkeyhint="search"
                autofocus
            >
            <button type="submit" aria-label="{{ __('theme::common.search') }}"
                class="flex size-11 shrink-0 items-center justify-center rounded-[var(--radius-full)] text-foreground transition-colors hover:text-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.35" class="size-5" aria-hidden="true">
                    <circle cx="11" cy="11" r="7"/>
                    <path stroke-linecap="round" d="m20 20-4-4"/>
                </svg>
            </button>
        </div>
    </div>

    <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain">
        <div class="mx-auto w-full max-w-6xl px-5 pt-6 pb-[max(2rem,env(safe-area-inset-bottom))] text-sm sm:px-6 md:pt-8">
            <p role="status" class="text-muted empty:hidden" data-vani-suggest-status></p>
            <div data-vani-suggest-box hidden class="space-y-6 md:space-y-8"></div>

            @if (($popularSearches ?? []) !== [])
                <section data-vani-search-popular>
                    <h3 class="vani-panel-title mb-4">{{ __('theme::catalog.popular_searches_heading') }}</h3>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($popularSearches as $term)
                            <a href="{{ vani_route('storefront.search', ['q' => $term]) }}"
                                class="inline-flex min-h-11 items-center rounded-[var(--radius-theme)] bg-subtle px-4 py-2 text-foreground transition-colors hover:bg-border">{{ $term }}</a>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </div>
</form>
