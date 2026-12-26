{{--
    Ô đồng ý điều khoản và chính sách trước khi mở tài khoản (khoản 4 Điều 11 Luật Thương mại điện tử 2025) — không tích sẵn:
      <x-theme::accept-terms :policies="$policies" />
    `policies` là menu vị trí `checkout` (link chính sách). Link mở tab mới để khách không mất thông tin đang nhập.
--}}
@props(['policies' => []])
@php
    $links = array_filter($policies, fn (array $item): bool => $item['url'] !== null);
@endphp
<div data-vani-accept-terms>
    <x-theme::checkbox name="accept_terms" value="1" :checked="old('accept_terms')" required :aria-invalid="$errors->has('accept_terms') ? 'true' : null" :aria-describedby="$errors->has('accept_terms') ? 'accept-terms-error' : null">{{ __($links === [] ? 'theme::account.accept_terms' : 'theme::account.accept_terms_links') }}</x-theme::checkbox>
    @if ($links !== [])
        <ul class="ml-6 flex flex-wrap gap-x-4 text-sm">
            @foreach ($links as $item)
                <li><a href="{{ $item['url'] }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center underline underline-offset-4 lg:min-h-8">{{ $item['label'] }}</a></li>
            @endforeach
        </ul>
    @endif
    <x-theme::error name="accept_terms" id="accept-terms-error" />
</div>
