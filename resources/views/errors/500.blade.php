{{-- Lỗi máy chủ (500): độc lập với layout — app có thể đang lỗi, không đọc phiên/giỏ/menu. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('theme::errors.server.title') }} — {{ config('app.name') }}</title>
    <style>:root{@foreach ($themeTokens ?? [] as $token => $value)--vani-{!! $token !!}:{!! $value !!};@endforeach}</style>
    @vite(['custom/theme/vani-base/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-surface font-sans text-slate-900 antialiased">
    <main class="w-full">
        <x-theme::error-state :code="500" :title="__('theme::errors.server.title')" :message="__('theme::errors.server.message')">
            <x-slot:icon><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6 10H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2"/><path d="M6 14H4a2 2 0 0 0-2 2v4a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-4a2 2 0 0 0-2-2h-2"/><path d="M6 6h.01"/><path d="M6 18h.01"/><path d="m13 6-4 6h6l-4 6"/></svg></x-slot:icon>
            <x-theme::button variant="primary" :href="url('/')">{{ __('theme::errors.back_home') }}</x-theme::button>
            <x-theme::button variant="secondary" :href="url()->current()">{{ __('theme::errors.reload') }}</x-theme::button>
        </x-theme::error-state>
    </main>
</body>
</html>
