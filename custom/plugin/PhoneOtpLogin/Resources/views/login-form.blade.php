{{-- Slot vani.storefront.account.login: đăng nhập bằng mã OTP gửi tới số điện thoại (plugin vani.phone-otp-login).
    In hai lần trên trang đăng nhập (trang + ngăn đăng nhập) nên ô không có id: nhãn bọc ô. --}}
<section class="mt-8 border-t border-border pt-6" data-vani-phone-otp-login>
    <h2 class="vani-panel-title mb-3 text-muted">{{ __('vani-phone-otp-login::storefront.sign_in_with_code_hint') }}</h2>
    <form action="{{ vani_route('storefront.p.vani-phone-otp-login.request') }}" method="post" class="space-y-3">
        @csrf
        <label class="block"><span class="vani-field-label">{{ __('vani-phone-otp-login::storefront.phone_number') }}</span>
            <input name="phone" type="tel" autocomplete="tel" value="{{ old('phone', $phone) }}" required class="vani-input"></label>
        @error('phone', 'otp')<p role="alert" class="text-xs text-danger">{{ $message }}</p>@enderror
        <button type="submit" class="vani-button-secondary w-full">{{ $phone ? __('vani-phone-otp-login::storefront.resend_code') : __('vani-phone-otp-login::storefront.send_verification_code') }}</button>
    </form>
    @if ($phone)
        <form action="{{ vani_route('storefront.p.vani-phone-otp-login.verify') }}" method="post" class="mt-4 space-y-3">
            @csrf
            <label class="block"><span class="vani-field-label">{{ __('vani-phone-otp-login::storefront.code_sent_to', ['phone' => $phone]) }}</span>
                <input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required class="vani-input"></label>
            @error('code', 'otp')<p role="alert" class="text-xs text-danger">{{ $message }}</p>@enderror
            <button type="submit" class="vani-button-primary w-full">{{ __('vani-phone-otp-login::storefront.sign_in_with_code') }}</button>
        </form>
    @endif
</section>
