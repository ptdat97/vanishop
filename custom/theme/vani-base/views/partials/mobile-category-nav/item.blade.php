{{--
    Dòng của danh sách có ảnh (tầng con, hoặc mục cấp 1 không có nhóm): ảnh tròn + tên, kẻ mảnh giữa các dòng. Mục thiếu ảnh
    trong danh sách có ảnh → chữ cái đầu; cả danh sách không có ảnh → JS bỏ ô ảnh. `item-all` = "Xem tất cả" cuối danh sách.
--}}
<template data-cnav-template="item">
    <li class="border-b border-border last:border-b-0">
        <a class="flex min-h-14 items-center gap-4 py-3 text-base text-foreground [-webkit-tap-highlight-color:transparent] active:opacity-70" data-cnav-link>
            <span class="relative block size-14 shrink-0 overflow-hidden rounded-full bg-subtle" data-cnav-thumb>
                <img alt="" loading="lazy" decoding="async" class="size-full object-cover object-top" data-cnav-image>
                <span class="absolute inset-0 flex items-center justify-center text-lg text-muted" data-cnav-initial hidden aria-hidden="true"></span>
            </span>
            <span class="flex min-w-0 items-center gap-1.5">
                <span class="line-clamp-2 wrap-break-word" data-cnav-name></span>
                @include('theme::partials.mobile-category-nav.badge')
            </span>
        </a>
    </li>
</template>
<template data-cnav-template="item-all">
    <li>
        <a class="flex min-h-14 items-center py-3 text-base text-foreground [-webkit-tap-highlight-color:transparent] active:opacity-70" data-cnav-link>
            <span class="min-w-0 wrap-break-word">{!! __('theme::catalog.view_all_name', ['name' => '<span data-cnav-name></span>']) !!}</span>
        </a>
    </li>
</template>
