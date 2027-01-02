{{-- Mục cấp 1 không có mục con: link trong dải tab (cạnh tablist, không phải tab), mở trang ngay. --}}
<div class="group-data-links-only:w-full" data-cnav-rows-box hidden>
    <ul class="flex gap-6 group-data-links-only:flex-col group-data-links-only:gap-0" data-cnav-rows></ul>
    <template data-cnav-template="row">
        <li class="group-data-links-only:border-b group-data-links-only:border-border">
            <a class="flex h-13 items-center gap-1 text-base whitespace-nowrap text-foreground active:text-primary data-[badge=sale]:text-danger group-data-links-only:text-xl group-data-links-only:font-semibold *:data-cnav-badge:mt-3" data-cnav-link>
                <span data-cnav-name></span>
                @include('theme::partials.mobile-category-nav.badge')
            </a>
        </li>
    </template>
</div>
