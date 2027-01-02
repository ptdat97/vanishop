{{--
    Thanh đáy cố định của tầng gốc: tài khoản (nhãn, link do js/session.js cập nhật theo phiên như ở header) và chọn ngôn ngữ
    khi cửa hàng bật hơn một. Từ ba ngôn ngữ trở lên in mã cho vừa màn hình hẹp.
--}}
@php($languages = $seo['switcher'] ?? [])
<div class="flex shrink-0 items-center justify-between gap-3 border-t border-border px-4 pt-2 pb-[calc(env(safe-area-inset-bottom)+0.5rem)]" data-cnav-footer>
    <a href="{{ $shell['account']['url'] }}" class="flex min-h-11 min-w-0 items-center gap-3 active:opacity-70"
        data-vani-account-login-open data-vani-drawer-open="vani-account-login" aria-haspopup="dialog" aria-controls="vani-account-login"
        data-vani-account aria-label="{{ $shell['account']['label'] }}">
        <i data-lucide="user-round" class="size-6 shrink-0 stroke-[1.5] text-primary" aria-hidden="true"></i>
        <span class="min-w-0">
            <span class="block truncate text-base leading-tight text-primary" data-vani-account-label>{{ $shell['account']['label'] }}</span>
            <span class="block truncate text-xs text-muted">{{ __('theme::layout.account_hint') }}</span>
        </span>
    </a>
    @if (count($languages) > 1)
        <nav aria-label="{{ __('theme::layout.language') }}" class="flex shrink-0 rounded-full bg-subtle p-1 text-sm" data-cnav-languages>
            @foreach ($languages as $option)
                <a href="{{ $option['url'] }}" hreflang="{{ $option['locale'] }}" lang="{{ $option['locale'] }}" title="{{ $option['label'] }}" @if ($option['current']) aria-current="true" @endif
                    class="inline-flex min-h-9 items-center rounded-full px-3 text-muted aria-[current=true]:bg-surface aria-[current=true]:font-semibold aria-[current=true]:text-primary aria-[current=true]:shadow-sm">{{ count($languages) > 2 ? mb_strtoupper($option['locale']) : $option['label'] }}</a>
            @endforeach
        </nav>
    @endif
</div>
