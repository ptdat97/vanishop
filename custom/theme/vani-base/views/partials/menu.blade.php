{{--
    Menu đã xuất bản (MenuPresenter): $items = list<{label, url|null, badge, image_url, children}>, $level (1 = cấp trên cùng).
    Desktop: cấp 1 nằm ngang. Mục cấp 1 có con là nút mở panel cấp 2–3 ([data-popover]); link của mục đó nằm đầu panel ("Xem tất cả …").
    Mục cấp 1 kiểu mega-menu (`display` = mega, có mục con hoặc `banners`): panel rộng hết đầu trang — partial menu-mega.
    Ảnh của mục (`image_url`) không hiện ở đây: dành cho banner của menu di động.
    Có JS: Basecoat navigation-menu (lớp móc .navigation-menu) điều khiển panel qua aria-hidden — rê chuột, Enter / mũi tên, Escape trả focus.
    Không JS: panel mở khi rê chuột hoặc focus (group-hover / group-focus-within).
--}}
@php($level ??= 1)
@if ($level === 1)
  <div class="navigation-menu">
@endif
<ul @class([
    'flex flex-wrap items-center justify-center gap-x-6 gap-y-1' =>
        $level === 1,
    'absolute left-0 top-full z-20 hidden min-w-52 rounded-[var(--radius-theme)] border border-border bg-surface p-2 text-sm font-normal normal-case tracking-normal shadow-none group-hover:block group-focus-within:block aria-hidden:hidden aria-[hidden=false]:block' =>
        $level === 2,
    'pl-3' => $level > 2,
]) @if ($level === 2) data-popover @endif>
  @if ($level === 2 && ($parent['url'] ?? null) !== null)
    <li><a href="{{ $parent['url'] }}"
        class="flex min-h-11 items-center rounded-[var(--radius-theme)] px-3 py-1.5 font-medium text-primary hover:bg-subtle">{{ __('theme::catalog.view_all_name', ['name' => $parent['label']]) }}</a>
    </li>
  @endif
  @foreach ($items as $item)
    @php($mega = $level === 1 && ($item['display'] ?? null) === 'mega' && ($item['children'] !== [] || $item['banners'] !== []))
    @php($opensPanel = $mega || ($level === 1 && $item['children'] !== []))
    <li @class(['group' => $opensPanel, 'relative' => $opensPanel && !$mega])>
      @if ($opensPanel)
        <button type="button" @class([
            'inline-flex min-h-11 cursor-pointer items-center gap-1.5 tracking-heading uppercase',
            'font-medium' => $item['url'] === null,
        ])>
        @elseif ($item['url'] !== null)
          <a href="{{ $item['url'] }}" @class([
              'inline-flex min-h-11 items-center gap-1.5',
              'tracking-heading uppercase' => $level === 1,
              'flex min-h-11 items-center rounded-[var(--radius-theme)] px-3 py-1.5 hover:bg-subtle' =>
                  $level > 1,
          ])>
          @else
            <span @class([
                'inline-flex min-h-11 items-center gap-1.5 font-medium',
                'block px-3 py-1.5 text-[11px] tracking-[0.14em] uppercase text-muted' =>
                    $level > 1,
            ])>
      @endif
      <span @class([
          'vani-hover-underline' =>
              $level === 1 && ($opensPanel || $item['url'] !== null),
      ])>{{ $item['label'] }}</span>
      @if ($item['badge'])
        <span
          class="rounded-[var(--radius-theme)] bg-subtle px-1.5 text-[10px] tracking-[0.12em] uppercase text-muted">{{ $item['badge'] === 'new' ? __('theme::catalog.new') : __('theme::catalog.sale') }}</span>
      @endif
      @if ($opensPanel)
        </button>
      @elseif ($item['url'] !== null)
      </a>@else</span>
      @endif
      @if ($mega)
        @include('theme::partials.menu-mega', ['item' => $item])
      @elseif ($item['children'] !== [])
        @include('theme::partials.menu', [
            'items' => $item['children'],
            'level' => $level + 1,
            'parent' => $item,
        ])
      @endif
    </li>
  @endforeach
</ul>
@if ($level === 1)
  </div>
@endif
