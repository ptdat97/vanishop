{{-- CategoryBanner — ảnh dọc 4:5, bo góc nhẹ, slogan ở giữa (tuỳ chọn). Danh mục không có banner → không dựng. --}}
<template data-cnav-template="banner">
    <a class="relative mb-4 block aspect-4/5 overflow-hidden rounded-[var(--radius-theme)] bg-subtle" data-cnav-banner>
        <img alt="" decoding="async" class="size-full object-cover" data-cnav-image>
        <span class="absolute inset-0 flex flex-col items-center justify-center bg-primary/20 px-4 text-center text-surface" data-cnav-banner-text hidden>
            <span class="font-serif text-base font-normal tracking-[0.02em]" data-cnav-banner-title></span>
            <span class="mt-1 text-[11px] tracking-[0.12em] uppercase opacity-90" data-cnav-banner-subtitle></span>
        </span>
    </a>
</template>
