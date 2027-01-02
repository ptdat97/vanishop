{{--
    Nội dung của mục cấp 1 đang chọn. JS dựng panel khi được chọn lần đầu vào [data-cnav-panels]; skeleton / lỗi / trống là
    trạng thái của lần tải dữ liệu. Panel: danh sách mục cấp 2, rồi banner.
--}}
<div class="px-4 pt-3 pb-6" data-cnav-content>
    <div class="space-y-6 pt-3" data-cnav-skeleton aria-busy="true" aria-label="{{ __('theme::common.loading') }}">
        @foreach (['w-40', 'w-52', 'w-36', 'w-48'] as $width)
            <span class="block h-5 {{ $width }} animate-pulse rounded-theme bg-subtle"></span>
        @endforeach
    </div>

    <div class="flex flex-col items-center py-16 text-center text-sm text-muted" data-cnav-error hidden>
        <p>{{ __('theme::catalog.could_not_load_categories') }}</p>
        <button type="button" class="mt-3 inline-flex min-h-11 items-center rounded-theme border border-border px-4 text-sm text-foreground active:bg-subtle" data-cnav-retry>{{ __('theme::catalog.try_again') }}</button>
    </div>
    <p class="py-16 text-center text-sm text-muted" data-cnav-empty-store hidden>{{ __('theme::catalog.store_no_categories') }}</p>

    <div data-cnav-panels></div>

    <template data-cnav-template="panel">
        <div role="tabpanel" tabindex="0" class="focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary motion-safe:animate-fade-in">
            <ul data-cnav-list></ul>
            <ul class="mt-6 space-y-6" data-cnav-banners></ul>
        </div>
    </template>
    @include('theme::partials.mobile-category-nav.entry')
    @include('theme::partials.mobile-category-nav.banner')
    @include('theme::partials.mobile-category-nav.item')
</div>
