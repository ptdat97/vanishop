{{--
    Menu đã xuất bản (MenuPresenter): $items = list<{label, url|null, badge, image_url, children}>, $level (1 = cấp trên cùng).
    Desktop: cấp 1 nằm ngang. Mục cấp 1 có con là nút mở panel cấp 2–3 ([data-popover]); link của mục đó nằm đầu panel ("Xem tất cả …").
    Có JS: Basecoat navigation-menu (lớp móc .navigation-menu) điều khiển panel qua aria-hidden — rê chuột, Enter / mũi tên, Escape trả focus.
    Không JS: panel mở khi rê chuột hoặc focus (group-hover / group-focus-within).
--}}
@php($level ??= 1)
@if ($level === 1)<div class="navigation-menu">@endif
<ul @class(['flex flex-wrap items-center gap-4' => $level === 1, 'absolute left-0 top-full z-20 hidden min-w-48 rounded-[var(--radius-theme)] border border-slate-200 bg-white p-2 shadow-lg group-hover:block group-focus-within:block aria-hidden:hidden aria-[hidden=false]:block' => $level === 2, 'pl-3' => $level > 2]) @if ($level === 2) data-popover @endif>
    @if ($level === 2 && ($parent['url'] ?? null) !== null)
        <li><a href="{{ $parent['url'] }}" class="block rounded px-3 py-1.5 font-medium hover:bg-slate-50">{{ __('theme::catalog.view_all_name', ['name' => $parent['label']]) }}</a></li>
    @endif
    @foreach ($items as $item)
        @php($opensPanel = $level === 1 && $item['children'] !== [])
        <li @class(['group relative' => $opensPanel])>
            @if ($opensPanel)
                <button type="button" @class(['inline-flex cursor-pointer items-center gap-1', 'font-medium' => $item['url'] === null])>
            @elseif ($item['url'] !== null)
                <a href="{{ $item['url'] }}" @class(['inline-flex items-center gap-1', 'block rounded px-3 py-1.5 hover:bg-slate-50' => $level > 1])>
            @else
                <span @class(['inline-flex items-center gap-1 font-medium', 'block px-3 py-1.5 text-xs uppercase text-slate-500' => $level > 1])>
            @endif
                @if ($level === 1 && $item['image_url'])<img src="{{ $item['image_url'] }}" alt="" class="h-6 w-6 rounded object-cover">@endif
                {{ $item['label'] }}
                @if ($item['badge'])
                    <span @class(['-translate-y-2 self-start rounded-full px-1.5 text-[10px] font-semibold uppercase text-white', 'bg-emerald-600' => $item['badge'] === 'new', 'bg-red-600' => $item['badge'] === 'sale'])>{{ $item['badge'] === 'new' ? __('theme::catalog.new') : 'Sale' }}</span>
                @endif
            @if ($opensPanel)</button>@elseif ($item['url'] !== null)</a>@else</span>@endif
            @if ($item['children'] !== [])
                @include('theme::partials.menu', ['items' => $item['children'], 'level' => $level + 1, 'parent' => $item])
            @endif
        </li>
    @endforeach
</ul>
@if ($level === 1)</div>@endif
