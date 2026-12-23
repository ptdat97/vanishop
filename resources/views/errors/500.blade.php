{{--
    Lỗi máy chủ: trang tĩnh, không dùng theme, Vite, phiên hay DB — app có thể đang lỗi lúc boot (vd. Redis chết). Mã lỗi là
    correlation id, tra được trong log. Bản dịch chưa nạp được thì dùng trang mặc định của Laravel.
--}}
@if (! Lang::has('shared::errors.page.title'))
    @include('errors::minimal', ['code' => 500])
@else
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('shared::errors.page.title') }} — {{ config('app.name') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #fcfcfa; color: #1a1a18; font: 16px/1.6 system-ui, sans-serif; text-align: center; }
        main { max-width: 30rem; padding: 2rem 1.25rem; }
        h1 { font-size: 1.6rem; font-weight: 500; line-height: 1.3; margin: 0 0 1rem; }
        p { margin: 0 0 1.5rem; color: #555; }
        a { display: inline-block; margin: 0 .25rem .5rem; padding: .7rem 1.4rem; border: 1px solid #1a1a18; color: #1a1a18; text-decoration: none; }
        a.primary { background: #1a1a18; color: #fff; }
        small { display: block; margin-top: 1rem; color: #666; word-break: break-all; }
    </style>
</head>
<body>
    <main>
        <h1>{{ __('shared::errors.page.title') }}</h1>
        <p>{{ __('shared::errors.page.message') }}</p>
        <a class="primary" href="{{ request()->isMethod('GET') ? url()->current() : url('/') }}">{{ __('shared::errors.page.retry') }}</a>
        <a href="{{ url('/') }}">{{ __('shared::errors.page.home') }}</a>
        @if ($reference = Context::get('correlation_id'))
            <small>{{ __('shared::errors.page.reference', ['id' => $reference]) }}</small>
        @endif
    </main>
</body>
</html>
@endif
