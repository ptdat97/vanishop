{{-- Menu dạng danh sách dọc (chân trang, di động): mục không có link là tiêu đề nhóm; cấp con thụt vào. --}}
<ul class="space-y-1">
    @foreach ($items as $item)
        <li>
            @if ($item['url'] !== null)
                <a href="{{ $item['url'] }}" class="block py-1 underline-offset-4 hover:underline">{{ $item['label'] }}@if ($item['badge']) <span class="text-xs text-slate-600">{{ $item['badge'] === 'new' ? __('theme::catalog.new') : 'Sale' }}</span>@endif</a>
            @else
                <h2 class="vani-panel-title mb-2 text-primary">{{ $item['label'] }}</h2>
            @endif
            @if ($item['children'] !== [])
                <div class="pl-3">@include('theme::partials.menu-list', ['items' => $item['children']])</div>
            @endif
        </li>
    @endforeach
</ul>
