{{-- Một mục trong mega-menu: $item = {label, url|null, badge}; $heading = tiêu đề cột. Không có link thì là chữ. --}}
@php($class = 'flex items-center gap-1.5 pointer-coarse:min-h-11 '.(($heading ?? false) ? 'mb-2 min-h-6 text-[11px] tracking-[0.14em] uppercase text-muted hover:text-primary' : 'min-h-9 text-primary'))
@if ($item['url'] !== null)<a href="{{ $item['url'] }}" class="{{ $class }}">@else<span class="{{ $class }}">@endif
<span @class(['vani-hover-underline' => $item['url'] !== null])>{{ $item['label'] }}</span>
@if ($item['badge'])
    <span class="rounded-theme bg-subtle px-1.5 text-[11px] tracking-[0.06em] uppercase text-muted">{{ $item['badge_label'] ?? ($item['badge'] === 'new' ? __('theme::catalog.new') : __('theme::catalog.sale')) }}</span>
@endif
@if ($item['url'] !== null)</a>@else</span>@endif
