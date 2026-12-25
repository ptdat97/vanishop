{{-- Thanh thông báo nhiều dòng. HTML render sẵn dòng đầu; JS (announcement.js) xoay vòng, nút trước/sau. --}}
{{-- $product, $scriptSrc: provider dựng sẵn. --}}
<div class="relative flex min-h-11 items-center justify-center bg-subtle px-12 py-2 text-center text-[11px] tracking-[0.16em] uppercase text-foreground [&_a]:underline [&_a]:decoration-gold [&_a]:underline-offset-4" data-vani-store-contents-announcement
     data-pause="{{ $announcement['pause_ms'] }}" data-fade="{{ $announcement['fade_ms'] }}" @if ($announcement['until']) data-until="{{ $announcement['until'] }}" @endif
     @if ($product !== '') style="{{ $product }}" @endif role="region" aria-label="{{ __('vani-store-contents::storefront.announcements') }}">
    @foreach ($announcement['lines'] as $index => $line)
        <p data-line @if ($index > 0) hidden @endif>{!! $line !!}</p>
    @endforeach
    @if (count($announcement['lines']) > 1)
        <button type="button" data-prev hidden class="absolute inset-y-0 left-0 min-w-11 rounded-[var(--radius-full)]" aria-label="{{ __('vani-store-contents::storefront.previous_announcement') }}"><x-theme::chevron-icon direction="left" class="mx-auto size-4" /></button>
        <button type="button" data-next hidden class="absolute inset-y-0 right-0 min-w-11 rounded-[var(--radius-full)]" aria-label="{{ __('vani-store-contents::storefront.next_announcement') }}"><x-theme::chevron-icon direction="right" class="mx-auto size-4" /></button>
    @endif
    @if ($scriptSrc !== '')
        <script src="{{ $scriptSrc }}" defer></script>
    @endif
</div>
