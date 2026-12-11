{{-- Trạng thái lỗi dùng chung cho trang lỗi (404/403/419/429/500/503).
     Tham số: $code (mã lỗi), $icon (SVG inline), $title, $message (đã dịch), $primaryUrl/$primaryLabel, $secondaryUrl/$secondaryLabel (tuỳ chọn). --}}
<section class="flex flex-col items-center px-4 py-12 text-center sm:py-16">
    <div class="text-accent [&>svg]:size-16" aria-hidden="true">{!! $icon !!}</div>
    <p class="vani-overline mt-6 text-accent">{{ __('theme::errors.code', ['code' => $code]) }}</p>
    <h1 class="mt-2 text-3xl font-normal tracking-tight text-primary sm:text-4xl">{{ $title }}</h1>
    <p class="mt-4 max-w-md text-slate-500">{{ $message }}</p>
    <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
        <x-theme::button :href="$primaryUrl" variant="primary">{{ $primaryLabel }}</x-theme::button>
        @if (($secondaryUrl ?? null) !== null)
            <a href="{{ $secondaryUrl }}" class="inline-flex min-h-12 items-center justify-center rounded-[var(--radius-theme)] border border-border px-6 text-sm font-medium hover:bg-subtle">{{ $secondaryLabel }}</a>
        @endif
    </div>
</section>
