{{--
    Cột chân trang: <x-theme::footer-section as="nav" :title="$title">…</x-theme::footer-section>
    Điện thoại (< md): <details> đóng sẵn, bấm tiêu đề để mở. Từ md: tiêu đề chữ và nội dung luôn hiện, ẩn <summary> (css/app.css).
    Cột của plugin ở slot `vani.storefront.footer.columns` dùng component này để cùng kiểu.
--}}
@props(['title', 'as' => 'div'])
<{{ $as }} {{ $attributes->class('vani-footer-column')->merge($as === 'nav' ? ['aria-label' => $title] : []) }}>
    <h2 class="vani-footer-heading max-md:hidden">{{ $title }}</h2>
    <details data-vani-footer-section>
        <summary class="vani-summary min-h-12 md:hidden"><h2 class="vani-footer-heading">{{ $title }}</h2><svg class="size-4 shrink-0 text-muted transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.35" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" data-chevron><path d="m6 9 6 6 6-6"/></svg></summary>
        <div class="max-md:pb-3">{{ $slot }}</div>
    </details>
</{{ $as }}>
