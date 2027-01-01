<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        @fonts('inter')
        @fonts('anivele')
        @vite(['resources/js/admin.ts'])
        @inertiaHead
    </head>
    <body class="h-full bg-slate-100 text-slate-900 antialiased">
        @inertia
    </body>
</html>
