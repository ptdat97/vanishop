<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('storefront::admin.builder.responsive_preview') }}</title>
    <style>:root{@foreach ($themeTokens ?? [] as $token => $value)--vani-{!! $token !!}:{!! $value !!};@endforeach}</style>
    @if (str_contains(($themeTokens['font-sans'] ?? 'Anivele').' '.($themeTokens['font-serif'] ?? ''), 'Anivele'))
        @fonts('anivele')
    @endif
    @vite('custom/theme/vani-base/css/app.css')
</head>
<body class="bg-background font-sans text-foreground antialiased">
    <main id="main-content" class="container space-y-6 py-6 md:py-10">
        @forelse ($blocks as $block)
            <div inert>{{ $block['html'] }}</div>
        @empty
            <p class="text-sm text-muted">{{ __('storefront::admin.builder.preview_empty') }}</p>
        @endforelse
    </main>
</body>
</html>
