{{--
    Panel mega-menu của mục cấp 1 ($item: children, banners), neo theo đầu trang (`header` sticky) nên rộng hết màn hình.
    Trái: nhóm cấp 2 thành cột, mục cấp 2 không có con gom chung (đứng trước). Phải: banner ảnh. `before:` phủ khe giữa
    nút và panel để rê chuột xuống không làm đóng panel.
--}}
@php([$groups, $links] = collect($item['children'])->partition(fn (array $child): bool => $child['children'] !== []))
@php($bannerCount = count($item['banners']))
<div data-popover data-vani-mega-menu class="absolute inset-x-0 top-full z-20 hidden border-y border-border bg-surface text-sm font-normal normal-case tracking-normal before:absolute before:inset-x-0 before:bottom-full before:h-4 group-hover:block group-focus-within:block aria-hidden:hidden aria-[hidden=false]:block">
    <div class="container flex max-h-[calc(100dvh-8rem)] gap-8 overflow-y-auto py-6">
        @if ($item['children'] !== [] || $item['url'] !== null)
            <div class="min-w-0 flex-1">
                @if ($item['url'] !== null)
                    <a href="{{ $item['url'] }}" class="inline-flex min-h-11 items-center font-medium text-primary"><span class="vani-hover-underline">{{ __('theme::catalog.view_all_name', ['name' => $item['label']]) }}</span></a>
                @endif
                <div class="grid grid-cols-2 gap-x-6 gap-y-4 lg:grid-cols-3">
                    @if ($groups->isEmpty())
                        @foreach ($links as $link)
                            @include('theme::partials.menu-mega-link', ['item' => $link])
                        @endforeach
                    @else
                        @if ($links->isNotEmpty())
                            <ul>
                                @foreach ($links as $link)
                                    <li>@include('theme::partials.menu-mega-link', ['item' => $link])</li>
                                @endforeach
                            </ul>
                        @endif
                        @foreach ($groups as $group)
                            <div class="min-w-0">
                                @include('theme::partials.menu-mega-link', ['item' => $group, 'heading' => true])
                                <ul>
                                    @foreach ($group['children'] as $link)
                                        <li>@include('theme::partials.menu-mega-link', ['item' => $link])</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    @endif
                </div>
            </div>
        @endif
        @if ($bannerCount > 0)
            <ul @class(['flex shrink-0 gap-4', 'w-1/4' => $bannerCount === 1, 'w-1/2' => $bannerCount > 1])>
                @foreach ($item['banners'] as $banner)
                    <li class="min-w-0 flex-1">
                        @if ($banner['url'] !== null)<a href="{{ $banner['url'] }}" class="block">@endif
                            @include('theme::partials.image', [
                                'src' => $banner['image']['url'], 'srcset' => $banner['image']['srcset'],
                                'width' => $banner['image']['width'], 'height' => $banner['image']['height'],
                                'alt' => $banner['label'] === null ? $banner['alt'] : '', 'layout' => [1440, 4, 4],
                                'class' => 'h-auto max-h-80 w-full rounded-[var(--radius-theme)] object-cover',
                            ])
                            @if ($banner['label'] !== null)
                                <span class="mt-2 block font-medium text-primary">{{ $banner['label'] }}</span>
                            @endif
                        @if ($banner['url'] !== null)</a>@endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
