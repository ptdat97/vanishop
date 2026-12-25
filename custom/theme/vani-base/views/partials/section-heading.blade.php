{{-- Tiêu đề khối: $title, $links = list<{label, url}> (nút bo tròn, xuống dòng dưới tiêu đề trên điện thoại), $overline (nhãn nhỏ phía trên), $class. --}}
@php($links = array_values(array_filter($links ?? [], fn (array $link): bool => ($link['label'] ?? '') !== '' && ($link['url'] ?? '') !== '')))
@if (($title ?? '') !== '' || ($overline ?? '') !== '' || $links !== [])
    <div class="mb-6 flex flex-wrap items-end justify-between gap-x-6 gap-y-3 md:mb-8 {{ $class ?? '' }}" data-vani-section-heading>
        <div class="min-w-0">
            @if (($overline ?? '') !== '')
                <p class="vani-overline mb-2">{{ $overline }}</p>
            @endif
            @if (($title ?? '') !== '')
                <h2 class="vani-section-title">{{ $title }}</h2>
            @endif
        </div>
        @if ($links !== [])
            <div class="flex flex-wrap gap-2">
                @foreach ($links as $link)
                    <a href="{{ $link['url'] }}" class="vani-pill">{{ $link['label'] }}<x-theme::icon name="arrow-right" class="size-4 shrink-0" /></a>
                @endforeach
            </div>
        @endif
    </div>
@endif
