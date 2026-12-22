{{--
    Dải ngang mục cấp 1: tab (mục có con) rồi link (mục không có con, partial rows). Mép phải mờ dần báo còn mục để vuốt.
    Menu chỉ có link → `data-links-only`: xếp thành danh sách dọc. Skeleton hiện tới khi dữ liệu về.
--}}
<div class="group relative shrink-0 overflow-x-auto overscroll-contain border-b border-border [scrollbar-width:none] [mask-image:linear-gradient(to_right,#000_calc(100%-2rem),transparent)] data-links-only:border-0 data-links-only:[mask-image:none] [&::-webkit-scrollbar]:hidden" data-cnav-tab-strip>
    <div class="flex w-max gap-6 pr-8 pl-4 group-data-links-only:w-full group-data-links-only:pr-4">
        <div role="tablist" class="flex gap-6 empty:hidden" aria-label="{{ __('theme::common.categories') }}" data-cnav-tabs>
            <div class="flex h-13 items-center gap-6" data-cnav-skeleton aria-hidden="true">
                @foreach (range(1, 4) as $index)
                    <span class="block h-3.5 w-16 animate-pulse rounded-[var(--radius-theme)] bg-subtle"></span>
                @endforeach
            </div>
        </div>
        @include('theme::partials.mobile-category-nav.rows')
    </div>
    @include('theme::partials.mobile-category-nav.tab')
</div>
