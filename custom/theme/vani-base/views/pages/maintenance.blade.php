{{-- Trang bảo trì (503): độc lập với layout — không đọc phiên, giỏ hay menu (route có thể đang chạy không phiên). --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('storefront::messages.maintenance_title') }} — {{ config('app.name') }}</title>
    {{-- Token in thô (không escape): `&#039;` trong <style> làm hỏng font-family. Giá trị cửa hàng nhập đã lọc ở Themes::tokens() (chặn ;{}<>). --}}
    <style>:root{@foreach ($themeTokens ?? [] as $token => $value)--vani-{!! $token !!}:{!! $value !!};@endforeach}</style>
    @if (str_contains(($themeTokens['font-sans'] ?? 'Anivele').' '.($themeTokens['font-serif'] ?? ''), 'Anivele'))
        @fonts('anivele')
    @endif
    @vite(['custom/theme/vani-base/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-background px-4 font-sans text-foreground antialiased">
    <main class="max-w-lg text-center">
        <p class="font-serif text-2xl font-normal tracking-[0.04em] text-primary">{{ config('app.name') }}</p>
        <h1 class="vani-page-title mt-6">{{ __('storefront::messages.maintenance_title') }}</h1>
        <p class="mt-3 whitespace-pre-line text-muted">{{ $message }}</p>
    </main>
</body>
</html>
