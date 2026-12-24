{{-- Hoá đơn thương mại kèm kiện hàng quốc tế (ADR-061 §8) — khổ A4, in từ trình duyệt. --}}
@php($t = fn (string $key, array $values = []): string => __("ordering::texts.commercial_invoice.{$key}", $values))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $t('title') }} {{ $invoice['number'] }}</title>
    <style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 13px/1.45 system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; color: #0f172a; background: #f1f5f9; }
        .toolbar { display: flex; gap: 12px; align-items: center; justify-content: space-between; padding: 10px 16px; background: #fff; border-bottom: 1px solid #e2e8f0; }
        .toolbar button { margin-left: auto; padding: 6px 14px; border: 0; border-radius: 6px; background: #4f46e5; color: #fff; font: inherit; cursor: pointer; }
        .warning { color: #b91c1c; }
        .sheet { max-width: 210mm; margin: 16px auto; padding: 12mm; background: #fff; }
        h1 { margin: 0 0 10px; font-size: 20px; }
        h2 { margin: 0 0 4px; font-size: 11px; text-transform: uppercase; color: #475569; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 5px 6px; border: 1px solid #cbd5e1; text-align: left; vertical-align: top; }
        th { font-size: 11px; background: #f8fafc; }
        .num { text-align: right; white-space: nowrap; }
        .muted { color: #64748b; font-size: 11px; }
        .sign { margin-top: 28px; display: grid; grid-template-columns: 1fr 1fr; gap: 40px; }
        .sign div { border-top: 1px solid #0f172a; padding-top: 4px; }
        @media print { body { background: #fff; } .toolbar { display: none; } .sheet { margin: 0; max-width: none; padding: 0; } }
    </style>
</head>
<body>
    <div class="toolbar">
        @foreach ($toolbar['missing'] as $message)<span class="warning" data-missing>{{ $message }}</span>@endforeach
        <button type="button" data-print>{{ $toolbar['print'] }}</button>
    </div>
    <main class="sheet">
        <h1>{{ $t('title') }}</h1>
        <div class="grid">
            <div><h2>{{ $t('exporter') }}</h2>@foreach ($invoice['exporter'] as $line){{ $line }}<br>@endforeach</div>
            <div><h2>{{ $t('consignee') }}</h2>@foreach ($invoice['consignee'] as $line){{ $line }}<br>@endforeach</div>
            <div><h2>{{ $t('number') }}</h2>{{ $invoice['number'] }}<br>{{ $t('date') }}: {{ $invoice['date'] }}</div>
            <div><h2>{{ $t('terms') }}</h2>{{ $invoice['terms'] }}<br>{{ $t('currency') }}: {{ $invoice['currency'] }}</div>
        </div>
        <table>
            <thead><tr>
                <th>{{ $t('description') }}</th><th>{{ $t('hs_code') }}</th><th>{{ $t('origin') }}</th><th class="num">{{ $t('quantity') }}</th>
                <th class="num">{{ $t('net_weight') }}</th><th class="num">{{ $t('unit_value') }}</th><th class="num">{{ $t('amount') }}</th>
            </tr></thead>
            <tbody>
                @foreach ($invoice['lines'] as $line)
                    <tr>
                        <td>{{ $line['description'] }}<div class="muted">{{ $line['sku'] }}</div></td>
                        <td>{{ $line['hs_code'] }}</td><td>{{ $line['origin'] }}</td><td class="num">{{ $line['quantity'] }}</td>
                        <td class="num">{{ $line['weight'] }}</td><td class="num">{{ $line['unit'] }}</td>
                        <td class="num">{{ $line['total'] }}@if ($line['discount'])<div class="muted">{{ $t('discount', ['amount' => $line['discount']]) }}</div>@endif</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr><th colspan="4">{{ $t('goods_total') }}</th><th class="num">{{ $invoice['weight'] }}</th><th></th><th class="num">{{ $invoice['goods'] }}</th></tr>
                @if ($invoice['fees'])<tr><th colspan="6">{{ $t('fees') }}</th><th class="num">{{ $invoice['fees'] }}</th></tr>@endif
                <tr><th colspan="6">{{ $t('freight') }}</th><th class="num">{{ $invoice['freight'] }}</th></tr>
                <tr><th colspan="6">{{ $t('total') }}</th><th class="num">{{ $invoice['total'] }}</th></tr>
            </tfoot>
        </table>
        <p>{{ $t('reason') }}</p>
        <p>{{ $t('duties') }}</p>
        <p>{{ $t('declaration') }}</p>
        <div class="sign"><div>{{ $t('signature') }}</div><div>{{ $t('signed_date') }}</div></div>
    </main>
    @vite(['modules/Ordering/resources/js/print.js'])
</body>
</html>
