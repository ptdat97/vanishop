{{-- Một combo: $bundle (BundlePresenter). Chọn phân loại từng món rồi thêm cả bộ bằng window.vani.cart.addItems (bundles.js). --}}
<section class="border border-border p-4 sm:p-5" data-vani-bundle="{{ $bundle['id'] }}" aria-label="{{ $bundle['name'] }}">
    @if ($bundle['image_url'] !== null)
        <img src="{{ $bundle['image_url'] }}" alt="" class="mb-4 h-40 w-full object-cover" loading="lazy">
    @endif
    <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
        @if ($pageHeading ?? false)
            <h2 class="text-lg font-medium">{{ $bundle['name'] }}</h2>
        @else
            <h3 class="text-lg font-medium">{{ $bundle['name'] }}</h3>
        @endif
        <span class="rounded-[var(--radius-theme)] bg-primary px-2 py-0.5 text-[11px] font-medium tracking-[0.12em] uppercase tabular-nums text-surface">{{ __('vani-bundles::texts.save_percent', ['percent' => $bundle['discount_percent']]) }}</span>
    </div>
    @if (! empty($bundle['description_html']))
        <div class="vani-prose mb-4 text-sm text-muted">{!! $bundle['description_html'] !!}</div>
    @elseif ($bundle['description'] !== '')
        <p class="mb-4 text-sm text-muted">{{ $bundle['description'] }}</p>
    @endif
    <form action="{{ vani_route('storefront.cart.add') }}" method="post" data-vani-bundle-form>
        <ul class="divide-y divide-border">
            @foreach ($bundle['items'] as $index => ['product' => $product, 'quantity' => $quantity, 'variants' => $variants, 'available' => $available, 'selected_variant_id' => $selectedVariantId])
                <li class="flex gap-3 py-3" data-vani-bundle-item>
                    @if (! empty($product['image_url']))
                        <img src="{{ $product['image_url'] }}" alt="" class="h-20 w-16 shrink-0 object-cover" loading="lazy" width="64" height="80">
                    @endif
                    <div class="min-w-0 flex-1">
                        <a href="{{ vani_route('storefront.product', $product['slug']) }}" class="text-sm font-normal underline-offset-4 hover:underline hover:decoration-gold">{{ $product['name'] }}</a>
                        @if ($quantity > 1)<span class="text-sm tabular-nums text-muted"> × {{ $quantity }}</span>@endif
                        <div class="mt-1 text-sm">@include('theme::partials.price', ['price' => $product['price'] ?? null, 'product' => $product])</div>
                        <label class="mt-2 block text-xs text-muted">
                            <span class="sr-only">{{ __('vani-bundles::texts.choose_variant_for', ['name' => $product['name']]) }}</span>
                            <input type="hidden" name="items[{{ $index }}][quantity]" value="{{ $quantity }}">
                            <select name="items[{{ $index }}][variant_id]" class="mt-1 min-h-11 w-full rounded-[var(--radius-theme)] border border-border bg-surface px-2.5 py-1.5 text-sm text-foreground focus:border-primary focus:outline-none" required @disabled(! $available)>
                                <option value="">{{ __('vani-bundles::texts.choose_variant') }}</option>
                                @foreach ($variants as $variant)
                                    <option value="{{ $variant['id'] }}" @disabled(! $variant['available']) @selected($selectedVariantId === $variant['id'])>
                                        {{ $variant['label'] }}@if (! $variant['available']) — {{ __('vani-bundles::texts.out_of_stock') }}@endif
                                    </option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
            @if ($bundle['total'] !== null)
                <p class="text-sm">
                    <span class="text-muted">{{ __('vani-bundles::texts.total_from') }}</span>
                    <span class="ms-1 text-lg font-medium tabular-nums text-primary" data-vani-bundle-total data-vani-amount="{{ $bundle['total']['amount'] }}">{{ $bundle['total']['formatted'] }}</span>
                    <s class="ms-1 text-sm tabular-nums text-muted">{{ $bundle['compare_at']['formatted'] }}</s>
                    <span class="block text-xs tabular-nums text-muted">{{ __('vani-bundles::texts.saving', ['amount' => $bundle['saving']['formatted']]) }}</span>
                </p>
            @endif
            <button type="submit" class="vani-button-primary" @disabled(! $bundle['available'])>
                {{ __('vani-bundles::texts.' . ($bundle['available'] ? 'add_all' : 'bundle_unavailable')) }}
            </button>
        </div>
        <p class="mt-2 text-xs text-danger" data-vani-bundle-error role="alert" hidden></p>
    </form>
</section>
@if (($scriptSrc ?? '') !== '')
    @once('vani-bundles-script')
        <script src="{{ $scriptSrc }}" defer></script>
    @endonce
@endif
