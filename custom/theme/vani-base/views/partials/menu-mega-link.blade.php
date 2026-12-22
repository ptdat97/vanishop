{{-- Một mục trong mega-menu: $item = {label, url|null, badge}; $heading = tiêu đề cột. Không có link thì là chữ. --}}
@php($class = 'flex min-h-11 items-center gap-1.5 '.(($heading ?? false) ? 'font-medium text-primary' : ''))
@if ($item['url'] !== null)<a href="{{ $item['url'] }}" class="{{ $class }}">@else<span class="{{ $class }}">@endif
<span @class(['vani-hover-underline' => $item['url'] !== null])>{{ $item['label'] }}</span>
@if ($item['badge'])
    <span class="rounded-[var(--radius-theme)] bg-subtle px-1.5 text-[10px] tracking-[0.12em] uppercase text-muted">{{ $item['badge'] === 'new' ? __('theme::catalog.new') : __('theme::catalog.sale') }}</span>
@endif
@if ($item['url'] !== null)</a>@else</span>@endif
