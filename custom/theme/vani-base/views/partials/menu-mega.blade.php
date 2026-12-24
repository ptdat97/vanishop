{{--
    Panel mega-menu của mục cấp 1 ($item: children, banners), neo theo đầu trang (`header` sticky) nên rộng hết màn hình.
    Nội dung canh giữa như menu: các cột link rồi tới banner. Cột đầu: "Xem tất cả …" và mục cấp 2 không có con (tối đa 7 mục mỗi
    cột); sau đó mỗi nhóm cấp 2 một cột. Banner giữ tỉ lệ gốc: ảnh dọc hẹp, ảnh ngang rộng hơn; dưới `lg` chỉ hiện banner đầu.
    `before:` phủ khe giữa nút và panel để rê chuột xuống không làm đóng panel.
--}}
@php([$groups, $links] = collect($item['children'])->partition(fn (array $child): bool => $child['children'] !== []))
@php($linkColumns = $links->isEmpty() && $item['url'] !== null ? collect([collect()]) : $links->chunk(7)->values())
<div data-popover data-vani-mega-menu class="absolute inset-x-0 top-full z-20 hidden border-y border-border bg-surface text-sm font-normal normal-case tracking-normal before:absolute before:inset-x-0 before:bottom-full before:h-4 group-hover:block group-focus-within:block aria-hidden:hidden aria-[hidden=false]:block">
    <div class="container flex max-h-[calc(100dvh-8rem)] justify-center gap-8 overflow-y-auto py-8 lg:gap-10 xl:gap-16">
        @if ($linkColumns->isNotEmpty() || $groups->isNotEmpty())
            <div class="flex min-w-0 flex-wrap content-start gap-x-5 gap-y-6 xl:gap-x-10" data-vani-mega-columns>
                @foreach ($linkColumns as $column)
                    <ul class="w-40 xl:w-44">
                        @if ($loop->first && $item['url'] !== null)
                            <li>@include('theme::partials.menu-mega-link', ['item' => ['label' => __('theme::catalog.view_all_name', ['name' => $item['label']]), 'url' => $item['url'], 'badge' => null], 'heading' => true])</li>
                        @endif
                        @foreach ($column as $link)
                            <li>@include('theme::partials.menu-mega-link', ['item' => $link])</li>
                        @endforeach
                    </ul>
                @endforeach
                @foreach ($groups as $group)
                    <div class="w-40 xl:w-44">
                        @include('theme::partials.menu-mega-link', ['item' => $group, 'heading' => true])
                        <ul>
                            @foreach ($group['children'] as $link)
                                <li>@include('theme::partials.menu-mega-link', ['item' => $link])</li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        @endif
        @if ($item['banners'] !== [])
            <ul class="flex shrink-0 gap-4 lg:max-w-3/5" data-vani-mega-banners>
                @foreach ($item['banners'] as $banner)
                    @php($portrait = $banner['image']['height'] >= $banner['image']['width'])
                    <li @class(['min-w-0', 'w-40 lg:w-44 xl:w-52' => $portrait, 'w-52 lg:w-60 xl:w-80' => ! $portrait, 'max-lg:hidden' => ! $loop->first])>
                        @if ($banner['url'] !== null)<a href="{{ $banner['url'] }}" class="block">@endif
                            @include('theme::partials.image', [
                                'src' => $banner['image']['url'], 'srcset' => $banner['image']['srcset'],
                                'width' => $banner['image']['width'], 'height' => $banner['image']['height'],
                                'alt' => $banner['label'] === null ? $banner['alt'] : '', 'layout' => [1440, $portrait ? 6 : 4, 4],
                                'class' => 'h-auto w-full rounded-[var(--radius-theme)]',
                            ])
                            @if ($banner['label'] !== null)
                                <span class="mt-3 block text-primary">{{ $banner['label'] }}</span>
                            @endif
                        @if ($banner['url'] !== null)</a>@endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
