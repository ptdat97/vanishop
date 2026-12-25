{{-- Thanh phụ trên đầu trang (máy tính): menu "topbar" bên trái, ngôn ngữ bên phải. Không có mục nào thì không hiện; điện thoại có ngôn ngữ ở chân trang. --}}
@php($languages = count($seo['switcher'] ?? []) > 1 ? $seo['switcher'] : [])
@if ($shell['menus']['topbar'] !== [] || $languages !== [])
    <div class="hidden bg-subtle text-xs text-muted md:block" data-vani-topbar>
        <div class="container flex min-h-9 items-center justify-between gap-6">
            <nav class="flex min-w-0 flex-wrap gap-x-5" aria-label="{{ __('theme::layout.quick_links') }}">
                @foreach ($shell['menus']['topbar'] as $item)
                    @if ($item['url'] !== null)
                        <a href="{{ $item['url'] }}" class="inline-flex min-h-9 items-center hover:text-primary">{{ $item['label'] }}</a>
                    @endif
                @endforeach
            </nav>
            @if ($languages !== [])
                <nav aria-label="{{ __('theme::layout.language') }}" class="flex shrink-0 gap-4">
                    @foreach ($languages as $option)
                        <a href="{{ $option['url'] }}" hreflang="{{ $option['locale'] }}" lang="{{ $option['locale'] }}" @if ($option['current']) aria-current="true" class="inline-flex min-h-9 items-center font-medium text-primary" @else class="inline-flex min-h-9 items-center hover:text-primary" @endif>{{ $option['label'] }}</a>
                    @endforeach
                </nav>
            @endif
        </div>
    </div>
@endif
