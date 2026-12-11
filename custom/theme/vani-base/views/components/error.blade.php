{{--
    Lỗi validate không gắn với một ô (lỗi nghiệp vụ `business`, nhóm lựa chọn, bảng…) — cùng kiểu lỗi của <x-theme::field>:
      <x-theme::error name="business" />
      <x-theme::error :name="['photos', 'photos.*']" class="w-full" />
    Không có lỗi thì không in gì. Slot (nếu có) in sau thông báo, vd. link khắc phục. Thuộc tính khác (id, data-*) vào thẻ <p>.
--}}
@props(['name'])
@php
    $message = null;
    foreach ((array) $name as $key) {
        if ($message === null && $errors->has($key)) {
            $message = $errors->first($key);
        }
    }
@endphp
@if ($message !== null)
    <p role="alert" {{ $attributes->class('vani-field-error') }}>{{ $message }}@if ($slot->isNotEmpty()) {{ $slot }}@endif</p>
@endif
