{{-- Menu dạng danh sách dọc ở chân trang: mục không có link là tiêu đề nhóm; cấp con thụt vào. --}}
<ul>
    @foreach ($items as $item)
        <li>
            @if ($item['url'] !== null)
                <a href="{{ $item['url'] }}" class="flex-wrap gap-x-2 py-1 hover:text-primary"><span class="vani-hover-underline">{{ $item['label'] }}</span>@if ($item['badge']) <span class="text-[11px] tracking-[0.12em] uppercase text-muted">{{ $item['badge_label'] ?? ($item['badge'] === 'new' ? __('theme::catalog.new') : __('theme::catalog.sale')) }}</span>@endif</a>
            @else
                <h2 class="vani-panel-title text-primary">{{ $item['label'] }}</h2>
            @endif
            @if ($item['children'] !== [])
                <div class="pl-3">@include('theme::partials.menu-list', ['items' => $item['children']])</div>
            @endif
        </li>
    @endforeach
</ul>
