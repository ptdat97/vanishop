{{--
    Nội dung dialog bảng size (vani.size-chart).
    Được include trong `<x-theme::modal>` của `dialog.blade.php`.
    $chart: SizeCharts::present
--}}

<div class="max-h-[85vh] space-y-4 overflow-y-auto p-5 text-sm">
    @if ($chart['display_unit'])
        <div class="flex gap-2" role="group" aria-label="{{ __('vani-size-chart::storefront.unit') }}">
            <button type="button" class="min-h-11 rounded-[var(--radius-theme)] border border-primary px-3 py-1.5 text-xs tracking-[0.12em] uppercase font-medium text-primary" data-size-unit="base">{{ $chart['unit'] }}</button>
            <button type="button" class="min-h-11 rounded-[var(--radius-theme)] border border-border px-3 py-1.5 text-xs tracking-[0.12em] uppercase text-muted" data-size-unit="display">{{ $chart['display_unit'] }}</button>
        </div>
    @endif
    @foreach ($chart['blocks'] as $block)
        @if ($block['type'] === 'image')
            <img src="{{ $block['url'] }}" alt="{{ $block['alt'] }}" loading="lazy" class="w-full rounded-[var(--radius-theme)]">
        @elseif ($block['type'] === 'text')
            <div class="vani-prose space-y-2">{!! $block['html'] !!}</div>
        @else
            @foreach (['base' => $block['rows'], 'display' => $block['converted']] as $variant => $rows)
                @continue($rows === null)
                <div class="overflow-x-auto" data-size-table="{{ $variant }}" @if ($variant === 'display') hidden @endif>
                    <table class="w-full border-collapse text-center tabular-nums">
                        @foreach ($rows as $r => $row)
                            <tr @class(['bg-subtle font-medium' => $r === 0])>
                                @foreach ($row as $c => $cell)
                                    @if ($r === 0 || $c === 0)
                                        <th class="border border-border px-2.5 py-1.5" scope="{{ $r === 0 ? 'col' : 'row' }}">{{ $cell }}</th>
                                    @else
                                        <td class="border border-border px-2.5 py-1.5">{{ $cell }}</td>
                                    @endif
                                @endforeach
                            </tr>
                        @endforeach
                    </table>
                </div>
            @endforeach
        @endif
    @endforeach
    @if ($chart['advisor'])
        <section class="rounded-[var(--radius-theme)] border border-border bg-subtle p-4" data-size-advisor data-rules='@json($chart['advisor']['rules'])'>
            <h3 class="vani-panel-title mb-3 text-primary">{{ __('vani-size-chart::storefront.find_my_size') }}</h3>
            <div class="flex flex-wrap items-end gap-3">
                <label class="flex flex-col gap-1.5 text-xs tracking-[0.1em] uppercase text-muted">{{ __('vani-size-chart::storefront.height_cm') }}<input type="number" min="50" max="250" class="vani-input w-28 tabular-nums" data-advisor-height></label>
                <label class="flex flex-col gap-1.5 text-xs tracking-[0.1em] uppercase text-muted">{{ __('vani-size-chart::storefront.weight_kg') }}<input type="number" min="10" max="250" class="vani-input w-28 tabular-nums" data-advisor-weight></label>
                <button type="button" class="vani-button" data-advisor-run>{{ __('vani-size-chart::storefront.suggest') }}</button>
            </div>
            <p class="mt-2 font-medium text-primary" role="status" data-advisor-result></p>
            <button type="button" class="vani-text-link mt-1 text-xs" data-advisor-pick hidden>{{ __('vani-size-chart::storefront.choose_size') }}</button>
        </section>
    @endif
</div>