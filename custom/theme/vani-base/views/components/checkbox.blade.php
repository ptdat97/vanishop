{{--
    Ô tích có nhãn bên phải: <x-theme::checkbox name="marketing_email" value="1" :checked="old('marketing_email')">Nhãn</x-theme::checkbox>
    Thuộc tính khác đi vào <input>; lớp khung nhãn đổi bằng `label-class`.
--}}
@props(['checked' => false, 'labelClass' => null])
<label @class(['flex items-start gap-2 text-sm', $labelClass])>
    <input type="checkbox" @checked($checked) {{ $attributes->class('mt-0.5') }}>
    <span>{{ $slot }}</span>
</label>
