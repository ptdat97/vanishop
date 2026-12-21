{{-- CategorySidebarItem — mục đang chọn: aria-selected="true" (màu nhấn, vạch bên trái); huy hiệu Mới/Sale của menu. --}}
<template data-cnav-template="tab">
    <button type="button" role="tab" aria-selected="false" tabindex="-1"
        class="relative flex min-h-12 w-full items-center justify-center px-1.5 py-2 text-center text-[14px] leading-snug text-muted [-webkit-tap-highlight-color:transparent] before:absolute before:inset-y-3 before:left-0 before:w-0.5 before:bg-gold before:opacity-0 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary aria-selected:font-medium aria-selected:text-primary aria-selected:before:opacity-100">
        <span class="line-clamp-2 break-words" data-cnav-name></span>
        <span class="absolute right-1 top-1.5 rounded-[var(--radius-theme)] bg-subtle px-0.5 text-[8px] font-medium leading-3 text-foreground" data-cnav-badge="new" hidden>{{ __('theme::catalog.new') }}</span>
        <span class="absolute right-1 top-1.5 rounded-[var(--radius-theme)] bg-subtle px-0.5 text-[8px] font-medium leading-3 text-foreground" data-cnav-badge="sale" hidden>{{ __('theme::catalog.sale') }}</span>
    </button>
</template>
