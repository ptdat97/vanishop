{{-- SubcategoryItem — ảnh vuông + tên (12px); dẫn tới trang danh sách sản phẩm. Thiếu ảnh → chữ cái đầu. --}}
<template data-cnav-template="item">
    <li class="min-w-0">
        <a class="flex flex-col items-center gap-2 text-center [-webkit-tap-highlight-color:transparent] active:opacity-70" data-cnav-link>
            <span class="relative block aspect-square w-[72%] overflow-hidden rounded-[var(--radius-theme)] bg-subtle" data-cnav-thumb>
                <img alt="" loading="lazy" decoding="async" class="size-full object-cover" data-cnav-image>
                <span class="absolute inset-0 flex items-center justify-center font-serif text-base font-normal text-muted" data-cnav-initial hidden aria-hidden="true"></span>
                <span class="absolute left-0 top-0 rounded-[var(--radius-theme)] bg-surface px-1 text-[9px] font-medium leading-4 text-foreground" data-cnav-badge="new" hidden>{{ __('theme::catalog.new') }}</span>
                <span class="absolute left-0 top-0 rounded-[var(--radius-theme)] bg-surface px-1 text-[9px] font-medium leading-4 text-foreground" data-cnav-badge="sale" hidden>{{ __('theme::catalog.sale') }}</span>
            </span>
            <span class="line-clamp-2 w-full break-words text-xs leading-snug text-foreground" data-cnav-name></span>
        </a>
    </li>
</template>
