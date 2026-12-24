
<div class="relative z-20 px-5 pb-6 pt-2 sm:px-7">

    <form
        action="{{ vani_route('storefront.search') }}"
        method="get"
        role="search"
        class="relative z-20"
        data-vani-suggest="{{ route('api.storefront.v1.search.suggestions') }}"
        data-locale="{{ app()->getLocale() }}"
    >
        <label for="vani-search-modal-q" class="sr-only">
            {{ __('theme::common.search') }}
        </label>

        <div class="flex items-center border-b border-border
                    transition focus-within:border-primary focus-within:shadow-[0_1px_0_var(--color-primary)]">
            <input
                id="vani-search-modal-q"
                name="q"
                type="search"
                value="{{ $shell['search_query'] ?? '' }}"
                placeholder="{{ __('theme::catalog.search_prompt') }}"
                class="min-w-0 flex-1 border-0 bg-transparent px-3 py-4
                       text-base text-foreground focus-visible:outline-none sm:text-sm"
                autocomplete="off"
                enterkeyhint="search"
                autofocus
            >

            <button type="submit" aria-label="{{ __('theme::common.search') }}"
                    class="flex size-11 items-center justify-center rounded-[var(--radius-full)] text-foreground transition-colors hover:text-primary">
                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.35"
                     class="size-5">
                    <circle cx="11" cy="11" r="7"/>
                    <path stroke-linecap="round" d="m20 20-4-4"/>
                </svg>
            </button>
        </div>

        {{-- Suggestions --}}
        <div
            data-vani-suggest-box
            hidden
            class="relative mt-3 w-full
           rounded-[var(--radius-theme)] border border-border
           bg-surface p-2 text-sm shadow-none"
        ></div>
    </form>

    {{-- Popular searches --}}
    @if (($popularSearches ?? []) !== [])
        <section class="mt-8">
            <h3 class="vani-panel-title mb-4">
                {{ __('theme::catalog.popular_searches_heading') }}
            </h3>

            <div class="flex flex-wrap gap-2">
                @foreach ($popularSearches as $term)
                    <a href="{{ vani_route('storefront.search', ['q' => $term]) }}"
                       class="inline-flex min-h-11 items-center rounded-[var(--radius-theme)] bg-subtle px-4 py-2
                              text-xs tracking-[0.12em] uppercase text-muted transition-colors
                              hover:bg-border hover:text-primary">
                        {{ $term }}
                    </a>
                @endforeach
            </div>
        </section>
    @endif

</div>
