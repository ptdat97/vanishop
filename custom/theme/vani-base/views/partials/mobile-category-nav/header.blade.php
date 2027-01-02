{{--
    Thanh đầu: logo giữa, nút đóng phải, cùng chiều cao header điện thoại. $id/$title do layout truyền khi include
    mobile-menu-content (drawer `header=false`).
--}}
<div class="grid min-h-14 shrink-0 grid-cols-[1fr_auto_1fr] items-center px-1 pt-[env(safe-area-inset-top)]">
    <h2 id="{{ $id }}-title" class="sr-only">{{ $title }}</h2>
    <a href="{{ vani_route('storefront.home') }}" class="col-start-2 max-w-[55vw] truncate text-center font-serif text-xl font-semibold text-primary">
        @if ($shell['logo'])
            <img src="{{ $shell['logo'] }}" alt="{{ config('app.name') }}" class="mx-auto max-h-10 max-w-[55vw] object-contain">
        @else
            {{ config('app.name') }}
        @endif
    </a>
    <button type="button" data-vani-drawer-close autofocus aria-label="{{ __('theme::common.close') }}"
        class="col-start-3 inline-flex size-11 items-center justify-center justify-self-end text-foreground active:bg-subtle focus-visible:outline-2 focus-visible:outline-primary">
        <x-theme::icon name="x" />
    </button>
</div>
