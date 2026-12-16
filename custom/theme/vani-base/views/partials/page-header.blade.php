{{-- Phần đầu trang mặc định của theme (tiêu đề h1 + giới thiệu) — dùng làm nội dung dự phòng của slot đầu trang
     (`categories.header`, `collections.header`, `brands.header`, `plp.header`) khi không plugin nào trả banner. Banner có ảnh do plugin dựng (vd. vani.store-contents).
     $titleId, $heading; tuỳ chọn: $intro, $introHtml (đã làm sạch). --}}
<header class="mb-8 md:mb-12" aria-labelledby="{{ $titleId }}" data-page-header>
    <h1 id="{{ $titleId }}" class="vani-page-title">{{ $heading }}</h1>
    @if (! empty($introHtml))
        <div class="vani-prose mt-3 max-w-prose text-sm leading-relaxed text-accent sm:text-base">{!! $introHtml !!}</div>
    @elseif (! empty($intro))
        <p class="mt-3 max-w-prose text-sm leading-relaxed text-accent sm:text-base">{{ $intro }}</p>
    @endif
</header>
