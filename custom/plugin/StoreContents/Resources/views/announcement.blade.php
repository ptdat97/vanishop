{{-- Thanh thông báo nhiều dòng. HTML render sẵn dòng đầu; JS (announcement.js) xoay vòng, nút trước/sau. --}}
{{-- $product, $scriptSrc: provider dựng sẵn. --}}
<div class="relative bg-primary px-10 py-2 text-center text-[11px] tracking-[0.16em] uppercase text-surface [&_a]:underline [&_a]:decoration-gold [&_a]:underline-offset-4" data-vani-store-contents-announcement
     data-pause="{{ $announcement['pause_ms'] }}" data-fade="{{ $announcement['fade_ms'] }}" @if ($announcement['until']) data-until="{{ $announcement['until'] }}" @endif
     @if ($product !== '') style="{{ $product }}" @endif role="region" aria-label="{{ __('vani-store-contents::storefront.announcements') }}">
    @foreach ($announcement['lines'] as $index => $line)
        <p data-line @if ($index > 0) hidden @endif>{!! $line !!}</p>
    @endforeach
    @if (count($announcement['lines']) > 1)
        <button type="button" data-prev hidden class="absolute inset-y-0 left-2 px-2" aria-label="{{ __('vani-store-contents::storefront.previous_announcement') }}">‹</button>
        <button type="button" data-next hidden class="absolute inset-y-0 right-2 px-2" aria-label="{{ __('vani-store-contents::storefront.next_announcement') }}">›</button>
    @endif
    @if ($scriptSrc !== '')
        <script src="{{ $scriptSrc }}" defer></script>
    @endif
</div>
