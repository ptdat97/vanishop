{{-- Mục cấp 2 cỡ lớn: có con (`group`) → nút mở tầng con; không con (`leaf`) → link; `all` → "Xem tất cả" của mục cấp 1. --}}
<template data-cnav-template="group">
    <li>
        <button type="button" class="flex min-h-13 w-full items-center gap-1.5 text-left text-xl font-semibold text-primary [-webkit-tap-highlight-color:transparent] active:opacity-70 focus-visible:outline-2 focus-visible:outline-primary" data-cnav-open>
            <span class="min-w-0 wrap-break-word" data-cnav-name></span>
            @include('theme::partials.mobile-category-nav.badge')
            @include('theme::partials.mobile-category-nav.arrow')
        </button>
    </li>
</template>
<template data-cnav-template="leaf">
    <li>
        <a class="flex min-h-13 items-center gap-1.5 text-xl font-semibold text-primary [-webkit-tap-highlight-color:transparent] active:opacity-70" data-cnav-link>
            <span class="min-w-0 wrap-break-word" data-cnav-name></span>
            @include('theme::partials.mobile-category-nav.badge')
        </a>
    </li>
</template>
<template data-cnav-template="all">
    <li>
        <a class="flex min-h-13 items-center text-xl font-semibold text-primary [-webkit-tap-highlight-color:transparent] active:opacity-70" data-cnav-link>
            <span class="min-w-0 wrap-break-word">{!! __('theme::catalog.view_all_name', ['name' => '<span data-cnav-name></span>']) !!}</span>
        </a>
    </li>
</template>
