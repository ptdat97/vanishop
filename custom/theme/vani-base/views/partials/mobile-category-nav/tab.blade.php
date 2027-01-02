{{-- Một tab: đang chọn (aria-selected="true") in đậm, có gạch chân. Mục có huy hiệu Sale in đỏ. --}}
<template data-cnav-template="tab">
    <button type="button" role="tab" aria-selected="false" tabindex="-1"
        class="relative flex h-13 items-center gap-1 text-base whitespace-nowrap text-foreground [-webkit-tap-highlight-color:transparent] after:absolute after:inset-x-0 after:bottom-0 after:h-0.5 after:bg-primary after:opacity-0 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary aria-selected:font-semibold aria-selected:text-primary aria-selected:after:opacity-100 data-[badge=sale]:text-danger *:data-cnav-badge:mt-3">
        <span data-cnav-name></span>
        @include('theme::partials.mobile-category-nav.badge')
    </button>
</template>
