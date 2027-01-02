{{-- HTML render sẵn các tab xếp dọc (mỗi tab có tiêu đề); JS (extras.js) chuyển thành tab. --}}
@if ($tabs !== [])
    <section class="mb-16 md:mb-24" data-layout="{{ $layout }}" data-block="extras_product_tabs" data-extras-tabs>
        @include('theme::partials.section-heading', ['title' => $title])
        <div role="tablist" class="mb-6 hidden flex-wrap gap-2" data-extras-tablist>
            @foreach ($tabs as $tab)
                <button type="button" role="tab" class="min-h-11 rounded-[var(--radius-theme)] border border-border px-4 py-2 text-xs tracking-[0.14em] uppercase text-muted transition-colors hover:border-primary hover:text-primary aria-selected:border-primary aria-selected:bg-primary aria-selected:font-semibold aria-selected:text-surface" aria-selected="{{ $loop->first ? 'true' : 'false' }}" data-extras-tab="{{ $loop->index }}">{{ $tab['label'] }}</button>
            @endforeach
        </div>
        @foreach ($tabs as $tab)
            <div role="tabpanel" class="mb-6" data-extras-panel="{{ $loop->index }}">
                <h3 class="vani-panel-title mb-4 text-primary" data-extras-panel-title>{{ $tab['label'] }}</h3>
                @include('theme::partials.product-set', ['products' => $tab['products'], 'layout' => $layout, 'label' => $tab['label']])
            </div>
        @endforeach
    </section>
@endif
