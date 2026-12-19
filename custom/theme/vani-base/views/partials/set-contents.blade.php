{{-- "Set gồm": các món của biến thể bán theo set. Mỗi biến thể một danh sách; JS hiện danh sách của biến thể đang chọn. Chưa chọn
     đủ cỡ/màu thì hiện các món của biến thể mặc định, ẩn cỡ/màu của món. --}}
@php($sets = array_values(array_filter($variants, fn (array $variant): bool => $variant['is_active'] && $variant['components'] !== [])))
@if ($sets !== [])
    @php($shown = $selected['id'] ?? (collect($sets)->firstWhere('is_default', true) ?? $sets[0])['id'])
    <section class="group/set mt-6 border-t border-border pt-5" aria-labelledby="vani-set-title" data-set-contents @if ($choosable && $selected === null) data-unselected @endif @if (! in_array($shown, array_column($sets, 'id'), true)) hidden @endif>
        <h2 id="vani-set-title" class="vani-overline text-muted">{{ __('theme::product.set_contents') }}</h2>
        @foreach ($sets as $variant)
            <ul class="mt-3 space-y-3" data-set-variant="{{ $variant['id'] }}" @if ($variant['id'] !== $shown) hidden @endif>
                @foreach ($variant['components'] as $component)
                    <li class="flex items-center gap-3 text-sm">
                        @if ($component['image_url'])
                            <img src="{{ $component['image_url'] }}" alt="" width="48" height="64" loading="lazy" decoding="async" class="h-16 w-12 shrink-0 rounded-[var(--radius-theme)] bg-subtle object-cover">
                        @endif
                        <span class="min-w-0">
                            @if ($component['slug'])
                                <a href="{{ vani_route('storefront.product', $component['slug']) }}" class="vani-text-link text-foreground">{{ $component['name'] }}</a>
                            @else
                                <span class="text-foreground">{{ $component['name'] }}</span>
                            @endif
                            @if ($component['quantity'] > 1)
                                <span class="tabular-nums text-muted">× {{ $component['quantity'] }}</span>
                            @endif
                            @if ($component['options'] !== [])
                                <span class="block text-xs text-muted group-data-unselected/set:hidden">{{ implode(' / ', array_column($component['options'], 'value')) }}</span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        @endforeach
    </section>
@endif
