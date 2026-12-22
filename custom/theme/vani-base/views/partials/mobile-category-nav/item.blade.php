{{-- Ô lưới: ảnh dọc 4:5 + tên. Mục thiếu ảnh trong nhóm có ảnh → chữ cái đầu. --}}
<template data-cnav-template="item">
    <li class="min-w-0">
        <a class="block [-webkit-tap-highlight-color:transparent] active:opacity-70" data-cnav-link>
            <span class="relative block aspect-4/5 overflow-hidden rounded-[var(--radius-theme)] bg-subtle" data-cnav-thumb>
                <img alt="" loading="lazy" decoding="async" class="size-full object-cover" data-cnav-image>
                <span class="absolute inset-0 flex items-center justify-center text-xl text-muted" data-cnav-initial hidden aria-hidden="true"></span>
            </span>
            <span class="mt-2 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[13px] leading-snug text-foreground">
                <span class="line-clamp-2 break-words" data-cnav-name></span>
                @include('theme::partials.mobile-category-nav.badge')
            </span>
        </a>
    </li>
</template>
{{-- Mục dạng chữ, dùng khi cả nhóm không có ảnh (vd. cây danh mục chưa gắn ảnh). --}}
<template data-cnav-template="text-item">
    <li class="min-w-0">
        <a class="flex min-h-11 items-center gap-1.5 text-[15px] leading-snug text-foreground [-webkit-tap-highlight-color:transparent] active:opacity-70" data-cnav-link>
            <span class="min-w-0 break-words" data-cnav-name></span>
            @include('theme::partials.mobile-category-nav.badge')
        </a>
    </li>
</template>
