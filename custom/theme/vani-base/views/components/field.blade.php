{{--
    Trường form dùng chung: nhãn, ô nhập (slot), gợi ý, lỗi validate.
      <x-theme::field for="email" label="Email">
          <x-theme::input id="email" name="email" type="email" :value="old('email')" required />
      </x-theme::field>
    for: id của ô nhập (nhãn trỏ vào; lỗi có id "{for}-error", gợi ý "{for}-hint").
    error: khoá lỗi (chuỗi hoặc mảng, nhận `photos.*`), mặc định = for — khác khi id khác tên trường
    (vd. id `province_code`, khoá `shipping_address.province_code`).
    hint: dòng gợi ý dưới ô. required: thêm dấu * sau nhãn. variant: default | checkout (nhãn chữ hoa nhỏ, ô checkout).
    Slot `aside`: nằm cùng hàng bên phải nhãn (vd. link "Quên mật khẩu?").
    <x-theme::input|select|textarea> trong slot tự nhận for / error / variant (@aware) để gắn aria-invalid, aria-describedby.
--}}
@props(['for' => null, 'label' => null, 'error' => null, 'hint' => null, 'required' => false, 'variant' => 'default'])
@php
    $message = null;
    foreach ((array) ($error ?? $for) as $key) {
        if ($message === null && $key !== null && isset($errors) && $errors->has($key)) {
            $message = $errors->first($key);
        }
    }
    $labelAttributes = new \Illuminate\View\ComponentAttributeBag(['for' => $for, 'class' => $variant === 'checkout' ? 'vani-field-label-checkout' : 'vani-field-label']);
    $idFor = fn (string $suffix): \Illuminate\View\ComponentAttributeBag => new \Illuminate\View\ComponentAttributeBag(['id' => $for ? $for.'-'.$suffix : null]);
@endphp
<div {{ $attributes }}>
    @if ($label !== null)
        @isset($aside)
            <div class="flex items-baseline justify-between gap-2">
                <label {{ $labelAttributes }}>{{ $label }}@if ($required) <span aria-hidden="true">*</span>@endif</label>
                {{ $aside }}
            </div>
        @else
            <label {{ $labelAttributes }}>{{ $label }}@if ($required) <span aria-hidden="true">*</span>@endif</label>
        @endisset
    @endif
    {{ $slot }}
    @if ($hint)<p {{ $idFor('hint')->class('vani-field-hint') }}>{{ $hint }}</p>@endif
    @if ($message !== null)<p {{ $idFor('error')->merge(['role' => 'alert'])->class('vani-field-error') }}>{{ $message }}</p>@endif
</div>
