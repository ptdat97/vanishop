{{--
    Ô đồng ý điều khoản và chính sách trước khi mở tài khoản, không tích sẵn; chỉ dùng khi cửa hàng yêu cầu:
      <x-theme::accept-terms :documents="$terms" />
    `documents` là các link khách cần đọc. Link mở tab mới để khách không mất thông tin đang nhập.
--}}
@props(['documents' => []])
<div data-vani-accept-terms>
    <x-theme::checkbox name="accept_terms" value="1" :checked="old('accept_terms')" required :aria-invalid="$errors->has('accept_terms') ? 'true' : null" :aria-describedby="$errors->has('accept_terms') ? 'accept-terms-error' : null">{{ __($documents === [] ? 'theme::account.accept_terms' : 'theme::account.accept_terms_links') }}</x-theme::checkbox>
    @if ($documents !== [])
        <ul class="ml-6 flex flex-wrap gap-x-4 text-sm">
            @foreach ($documents as $item)
                <li><a href="{{ $item['url'] }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center underline underline-offset-4 lg:min-h-8">{{ $item['label'] }}</a></li>
            @endforeach
        </ul>
    @endif
    <x-theme::error name="accept_terms" id="accept-terms-error" />
</div>
