{{--
    Nội dung của tab đang chọn. JS dựng panel của từng danh mục cấp 1 khi được chọn (lần đầu) vào [data-cnav-panels];
    skeleton / lỗi / trống là trạng thái của lần tải dữ liệu.
--}}
<div class="px-4 pt-4 pb-6" data-cnav-content>
    <div data-cnav-skeleton aria-busy="true" aria-label="{{ __('theme::common.loading') }}">
        <span class="mb-6 block h-4 w-32 animate-pulse rounded-[var(--radius-theme)] bg-subtle"></span>
        <span class="grid grid-cols-3 gap-x-2.5 gap-y-4">
            @foreach (range(1, 6) as $index)
                <span class="block aspect-4/5 animate-pulse rounded-[var(--radius-theme)] bg-subtle"></span>
            @endforeach
        </span>
    </div>

    <div class="flex flex-col items-center py-16 text-center text-sm text-muted" data-cnav-error hidden>
        <p>{{ __('theme::catalog.could_not_load_categories') }}</p>
        <button type="button" class="mt-3 inline-flex min-h-11 items-center rounded-[var(--radius-theme)] border border-border px-4 text-sm text-foreground active:bg-subtle" data-cnav-retry>{{ __('theme::catalog.try_again') }}</button>
    </div>
    <p class="py-16 text-center text-sm text-muted" data-cnav-empty-store hidden>{{ __('theme::catalog.store_no_categories') }}</p>

    <div data-cnav-panels></div>

    <template data-cnav-template="panel">
        <div role="tabpanel" tabindex="0" class="focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary motion-safe:animate-fade-in"></div>
    </template>
    <template data-cnav-template="all">
        <a class="mb-3 flex min-h-11 items-center justify-between gap-3 text-base font-medium text-primary active:opacity-70" data-cnav-link>
            <span class="min-w-0 truncate">{!! __('theme::catalog.view_all_name', ['name' => '<span data-cnav-name></span>']) !!}</span>
            @include('theme::partials.mobile-category-nav.arrow')
        </a>
    </template>
    @include('theme::partials.mobile-category-nav.banner')
    @include('theme::partials.mobile-category-nav.section')
    @include('theme::partials.mobile-category-nav.item')
</div>
