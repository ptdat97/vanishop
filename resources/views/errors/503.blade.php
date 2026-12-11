{{-- Dịch vụ không khả dụng (503): độc lập với layout — app có thể đang lỗi/khởi động lại, không đọc phiên/giỏ/menu. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('theme::errors.maintenance.title') }} — {{ config('app.name') }}</title>
    <style>:root{@foreach ($themeTokens ?? [] as $token => $value)--vani-{!! $token !!}:{!! $value !!};@endforeach}</style>
    @vite(['custom/theme/vani-base/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-surface font-sans text-slate-900 antialiased">
    <main class="w-full">
        <x-theme::error-state :code="503" :title="__('theme::errors.maintenance.title')" :message="__('theme::errors.maintenance.message')">
            <x-slot:icon><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.106-3.105c.32-.322.863-.22.983.218a6 6 0 0 1-8.259 7.057l-7.91 7.91a1 1 0 0 1-2.999-3l7.91-7.91a6 6 0 0 1 7.057-8.259c.438.12.54.662.219.984z"/></svg></x-slot:icon>
            <x-theme::button variant="primary" :href="url('/')">{{ __('theme::errors.back_home') }}</x-theme::button>
            <x-theme::button variant="secondary" :href="url()->current()">{{ __('theme::errors.reload') }}</x-theme::button>
        </x-theme::error-state>
    </main>
</body>
</html>
