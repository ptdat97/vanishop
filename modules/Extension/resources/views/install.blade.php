{{-- Trang cài đặt: đứng riêng, không dùng theme, Vite hay phiên vì cửa hàng chưa có cấu hình. --}}
@php
    // Mỗi lượt ghi đè file log của nó: luôn xem được lỗi lượt gần nhất mà file không phình.
    $cron = [
        "cd {$root} && {$php} artisan schedule:run >storage/logs/cron-schedule.log 2>&1",
        "cd {$root} && {$php} artisan queue:work database --queue=notifications,fulfillment,default,catalog-sync,low --tries=3 --timeout=80 --stop-when-empty --max-time=55 >storage/logs/cron-queue.log 2>&1",
        "cd {$root} && {$php} artisan queue:work database --queue=bulk --tries=3 --timeout=620 --stop-when-empty --max-time=55 >storage/logs/cron-queue-bulk.log 2>&1",
    ];
    $text = [
        'running' => __('extension::install.running'),
        'retry' => __('extension::install.retry'),
        'noAnswer' => __('extension::install.no_answer'),
        'copied' => __('extension::install.copied'),
        'login' => __('extension::install.done_login'),
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('extension::install.title') }}</title>
    <style>
        :root { --ink: #181816; --muted: #63635c; --line: #d8d6ce; --paper: #fff; --ground: #f4f3ef; --bad: #a61b1b; --good: #586e2d; }
        * { box-sizing: border-box; }
        [hidden] { display: none !important; }
        body { margin: 0; background: var(--ground); color: var(--ink); font: 16px/1.55 ui-sans-serif, system-ui, sans-serif; }
        main { max-width: 42rem; margin: 0 auto; padding: 3rem 1.25rem 4rem; }
        h1 { margin: 0 0 .5rem; font-size: 1.75rem; line-height: 1.2; font-weight: 600; text-wrap: balance; }
        h2 { margin: 0 0 1rem; font-size: 1.0625rem; font-weight: 600; }
        p { margin: 0 0 1rem; }
        a { color: inherit; }
        .muted, small { color: var(--muted); }
        small { display: block; margin-top: .3rem; font-size: .875rem; }
        section { margin-top: 1.25rem; padding: 1.5rem; background: var(--paper); border: 1px solid var(--line); border-radius: .5rem; }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; }
        .wide { grid-column: 1 / -1; }
        label { display: block; font-size: .9375rem; font-weight: 500; }
        input { display: block; width: 100%; margin-top: .35rem; padding: .6rem .7rem; border: 1px solid #a9a79f; border-radius: .375rem; background: #fff; color: inherit; font: inherit; }
        :is(input, button, a):focus-visible { outline: 2px solid var(--ink); outline-offset: 2px; }
        button, .button { display: inline-block; padding: .7rem 1.4rem; border: 1px solid var(--ink); border-radius: .375rem; background: var(--ink); color: #fff; font: inherit; font-weight: 500; text-decoration: none; cursor: pointer; }
        .secondary { background: transparent; color: var(--ink); }
        button:disabled { opacity: .55; cursor: default; }
        .notice { margin-top: 1.25rem; padding: .9rem 1rem; border-left: 3px solid var(--muted); background: var(--paper); font-size: .9375rem; }
        .notice.bad { border-color: var(--bad); }
        .notice ul { margin: .5rem 0 0; padding-left: 1.2rem; overflow-wrap: anywhere; }
        .actions { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; margin-top: 1.5rem; }
        ol { margin: 0; padding-left: 1.3rem; }
        ol > li { margin-bottom: .75rem; }
        #steps li::marker { color: var(--muted); }
        #steps li { color: var(--muted); }
        #steps li[data-state=running] { color: var(--ink); font-weight: 500; }
        #steps li[data-state=running]::after { content: " …"; }
        #steps li[data-state=done]::after { content: " ✓"; color: var(--good); }
        #steps li[data-state=failed] { color: var(--bad); }
        code { display: block; overflow-wrap: anywhere; font: .8125rem/1.5 ui-monospace, monospace; }
        .command { display: flex; gap: .75rem; align-items: flex-start; margin-top: .5rem; padding: .6rem .75rem; background: var(--ground); border-radius: .375rem; }
        .command code { flex: 1; min-width: 0; }
        .command button { padding: .2rem .6rem; font-size: .8125rem; }
        @media (max-width: 32rem) { .grid { grid-template-columns: minmax(0, 1fr); } main { padding-top: 1.75rem; } section { padding: 1.1rem; } }
    </style>
</head>
<body>
<main>
    <div id="setup">
        <h1>{{ __('extension::install.title') }}</h1>
        <p class="muted">{{ __('extension::install.intro') }}</p>

        @if ($problems !== [])
            <div class="notice bad" role="alert">
                {{ __('extension::install.blocked') }}
                <ul>@foreach ($problems as $problem)<li>{{ $problem }}</li>@endforeach</ul>
            </div>
            <div class="actions"><a class="button" href="">{{ __('extension::install.recheck') }}</a></div>
        @else
            <div class="notice bad" id="insecure" hidden>{{ __('extension::install.insecure') }}</div>
            @if ($resuming)<div class="notice">{{ __('extension::install.resuming') }}</div>@endif
            @unless ($hasPlugins)<div class="notice">{{ __('extension::install.no_plugins') }}</div>@endunless
            @if ($cliProblem !== null)<div class="notice">{{ $cliProblem }}</div>@endif

            <form id="form">
                <section>
                    <h2>{{ __('extension::install.store') }}</h2>
                    <div class="grid">
                        <label class="wide">{{ __('extension::install.store_name') }}<input name="store_name" required maxlength="100" autocomplete="organization"></label>
                        <label class="wide">{{ __('extension::install.url') }}<input name="url" required value="{{ $url }}" autocomplete="url" spellcheck="false"></label>
                        <label class="wide">{{ __('extension::install.admin_path') }}<input name="admin_path" required maxlength="64" value="{{ $adminPath }}" autocomplete="off" autocapitalize="none" spellcheck="false"><small>{{ __('extension::install.admin_path_help') }}</small></label>
                    </div>
                </section>
                <section>
                    <h2>{{ __('extension::install.database') }}</h2>
                    <div class="grid">
                        <label class="wide">{{ __('extension::install.db_name') }}<input name="db_name" required maxlength="64" autocomplete="off" autocapitalize="none" spellcheck="false"></label>
                        <label>{{ __('extension::install.db_user') }}<input name="db_user" required maxlength="80" autocomplete="off" autocapitalize="none" spellcheck="false"></label>
                        <label>{{ __('extension::install.db_password') }}<input name="db_password" type="password" autocomplete="off"></label>
                        <label>{{ __('extension::install.db_host') }}<input name="db_host" required value="localhost" autocomplete="off" autocapitalize="none" spellcheck="false"><small>{{ __('extension::install.db_host_help') }}</small></label>
                        <label>{{ __('extension::install.db_port') }}<input name="db_port" required value="3306" inputmode="numeric" autocomplete="off"></label>
                    </div>
                </section>
                <section>
                    <h2>{{ __('extension::install.owner') }}</h2>
                    <div class="grid">
                        <label class="wide">{{ __('extension::install.owner_name') }}<input name="owner_name" required maxlength="100" autocomplete="name"></label>
                        <label>{{ __('extension::install.owner_email') }}<input name="owner_email" type="email" required maxlength="190" autocomplete="username"></label>
                        <label>{{ __('extension::install.owner_password') }}<input name="owner_password" type="password" required minlength="12" autocomplete="new-password"><small>{{ __('extension::install.owner_password_help') }}</small></label>
                    </div>
                </section>

                <section id="progress" aria-live="polite" hidden>
                    <ol id="steps">
                        <li data-step="configure">{{ __('extension::install.step_configure') }}</li>
                        <li data-step="database">{{ __('extension::install.step_database') }}</li>
                        <li data-step="finish">{{ __('extension::install.step_finish') }}</li>
                    </ol>
                    <p class="muted" id="keep-open">{{ __('extension::install.keep_open') }}</p>
                </section>
                <div class="notice bad" id="error" role="alert" hidden></div>
                <div class="actions"><button id="submit">{{ __('extension::install.submit') }}</button></div>
            </form>
        @endif
    </div>

    <div id="done" hidden>
        <h1 tabindex="-1">{{ __('extension::install.done_title') }}</h1>
        <p id="login"></p>
        <div class="command"><code id="admin-url"></code><button type="button" class="secondary" data-copy>{{ __('extension::install.copy') }}</button></div>
        <div class="actions">
            <a class="button" id="open-admin" href="">{{ __('extension::install.open_admin') }}</a>
            <a class="button secondary" id="open-store" href="">{{ __('extension::install.open_store') }}</a>
        </div>
        <div class="notice bad" id="storage-link" hidden>{{ __('extension::install.storage_link') }}</div>
        <section>
            <h2>{{ __('extension::install.next_title') }}</h2>
            <ol>
                <li>{{ __('extension::install.next_cron') }}
                    @foreach ($cron as $command)
                        <div class="command"><code>{{ $command }}</code><button type="button" class="secondary" data-copy>{{ __('extension::install.copy') }}</button></div>
                    @endforeach
                </li>
                <li>{{ __('extension::install.next_env') }}</li>
                <li>{{ __('extension::install.next_mail') }}</li>
            </ol>
        </section>
    </div>
</main>
@if ($script !== null)
    <script type="application/json" id="text">@json($text)</script>
    <script type="module" src="{{ $script }}"></script>
@endif
</body>
</html>
