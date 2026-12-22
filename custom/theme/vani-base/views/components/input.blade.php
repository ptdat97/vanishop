{{--
    Ô nhập dùng chung (`vani-input`, trong trường checkout `vani-checkout-input`). Trong <x-theme::field> tự gắn
    aria-invalid / aria-describedby theo lỗi của trường (for / error / hint / variant lấy từ trường bằng @aware — không
    truyền thẳng vào ô); dùng riêng thì khoá lỗi là id, không có id thì tên (`a[b]` → `a.b`).
    Thuộc tính khác (id, name, type, value, required, data-*…) đi thẳng vào thẻ. type mặc định "text".
--}}
@aware(['for' => null, 'error' => null, 'hint' => null, 'variant' => 'default'])
@props(['type' => 'text'])
@php
    // Lỗi của trường → aria-invalid; gợi ý / lỗi → aria-describedby ("{id}-hint", "{id}-error" do <x-theme::field> in ra).
    $controlId = $for ?? $attributes->get('id');
    $errorKeys = (array) ($error ?? $controlId ?? str_replace(['[]', '[', ']'], ['', '.', ''], (string) $attributes->get('name')));
    $invalid = collect($errorKeys)->contains(fn (?string $key): bool => $key !== null && $key !== '' && isset($errors) && $errors->has($key));
    $describedBy = implode(' ', array_filter([$hint && $controlId ? $controlId.'-hint' : null, $invalid && $controlId ? $controlId.'-error' : null]));
    $controlAttributes = array_filter(['aria-invalid' => $invalid ? 'true' : null, 'aria-describedby' => $describedBy ?: null]);
    $controlClass = $variant === 'checkout' ? 'vani-checkout-input mt-2' : 'vani-input mt-1';
@endphp
<input type="{{ $type }}" {{ $attributes->merge($controlAttributes)->class($controlClass) }}>
